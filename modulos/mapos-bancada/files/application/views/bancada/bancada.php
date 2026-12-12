<?php
defined('BASEPATH') or exit('No direct script access allowed');
$csrfName = $this->security->get_csrf_token_name();
$csrfHash = $this->security->get_csrf_hash();
$h = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
$os = $osDetalhe ?? null;
$presets = [
    'Defeito constatado: ',
    'Causa provável: ',
    'Solução aplicada: ',
    'Peças trocadas: ',
    'Testes realizados: ',
    'Garantia do serviço: ',
    'Observações ao cliente: ',
];
?>
<link rel="stylesheet" href="<?= base_url('assets/css/pm_bancada.css?v=1022') ?>" />
<style nonce="<?= function_exists('segurancaNonceAtual') ? e(segurancaNonceAtual()) : '' ?>">
/* PAINEL Master — Módulo Bancada do Técnico v1.0.1
 * Visual no padrão do MapOS (design system v5): título grande, cards
 * hairline ~16px, primário laranja #F37338 com texto #1f1633, Rubik.
 * CSS embutido na view com nonce CSP + arquivo externo idêntico.
 */
#pm-bancada {
  /* Tokens reaproveitados do tema da base (assets/dist/layout.css):
     --mapos-* ja acompanham tema claro/escuro e a cor escolhida pelo
     usuario; fallback = valores do design system v5. */
  --pm-primary:var(--mapos-primary,#F37338); --pm-primary-hover:var(--mapos-primary-hover,#f47e48);
  --pm-primary-pressed:var(--mapos-primary-pressed,#DB6230); --pm-on-primary:var(--mapos-on-primary,#1f1633);
  --pm-primary-tint:var(--mapos-primary-tint,#feeee7); --pm-primary-strong:var(--mapos-primary-strong,#B34D1D);
  --pm-card:var(--mapos-surface,#ffffff); --pm-subtle:var(--mapos-surface-subtle,#f6f5f9);
  --pm-border:var(--mapos-border,#e5e7eb); --pm-text:var(--mapos-text,#1f1633);
  --pm-muted:var(--mapos-muted,#5b5470); --pm-input-bg:var(--mapos-field,#ffffff);
  --pm-input-border:var(--mapos-input,#8a849c); --pm-ring:var(--mapos-ring,#3B82F6);
  --pm-danger-ink:var(--mapos-danger-ink,#b31818); --pm-danger-soft:var(--mapos-danger-soft,#f8d2d2);
  --pm-success-ink:var(--mapos-success-ink,#136234); --pm-success-soft:var(--mapos-success-soft,#c9ecd5);
  --pm-warning-ink:var(--mapos-warning-ink,#8a5207); --pm-warning-soft:var(--mapos-warning-soft,#f6e3bf);
  --pm-info-ink:var(--mapos-info-ink,#0a5a86); --pm-info-soft:var(--mapos-info-soft,#cde4f6);
  --pm-neutral-ink:var(--mapos-neutral-ink,#4b4560); --pm-neutral-soft:var(--mapos-neutral-soft,#e4ddec);
  font-family:Rubik,-apple-system,system-ui,'Segoe UI',Helvetica,Arial,sans-serif;
  color:var(--pm-text); max-width:1152px; margin:0 auto; padding:8px 4px 40px; box-sizing:border-box;
}
html.dark #pm-bancada, body.dark #pm-bancada, body.dark-mode #pm-bancada, #pm-bancada.pm-theme-dark {
  --pm-card:var(--mapos-surface,#150f23); --pm-subtle:var(--mapos-surface-subtle,#1b1430);
  --pm-border:var(--mapos-border,#362d59); --pm-text:var(--mapos-text,#ffffff);
  --pm-muted:var(--mapos-muted,rgba(255,255,255,.72)); --pm-input-bg:var(--mapos-field,#1f1633);
  --pm-input-border:var(--mapos-input,#756d8a);
  --pm-primary-tint:var(--mapos-primary-tint,#391f26); --pm-primary-strong:var(--mapos-primary-strong,#F37338);
}
#pm-bancada *, #pm-bancada *::before, #pm-bancada *::after { box-sizing:border-box; }
#pm-bancada .pm-ban-header { display:flex; flex-wrap:wrap; gap:16px; justify-content:space-between; align-items:flex-end; margin:8px 0 20px; }
#pm-bancada .pm-ban-title { font-size:30px; font-weight:500; line-height:1.2; margin:0; letter-spacing:0; }
#pm-bancada .pm-ban-sub { color:var(--pm-muted); font-size:15px; line-height:1.5; margin:6px 0 0; }
#pm-bancada .pm-ban-card { background:var(--pm-card); border:1px solid var(--pm-border); border-radius:16px; padding:24px; margin:0 0 20px; }
#pm-bancada .pm-ban-card h3 { font-size:20px; font-weight:600; line-height:1.25; margin:0 0 16px; }
#pm-bancada .pm-ban-actions { display:flex; flex-wrap:wrap; gap:10px; align-items:center; }
#pm-bancada .pm-ban-btn { display:inline-flex; align-items:center; gap:6px; padding:12px 16px; border:1px solid var(--pm-input-border);
  border-radius:8px; background:transparent; color:var(--pm-text); font:inherit; font-size:14px; font-weight:500;
  letter-spacing:.2px; text-transform:uppercase; cursor:pointer; text-decoration:none; line-height:1.14; }
#pm-bancada .pm-ban-btn:hover { background:var(--pm-subtle); }
#pm-bancada .pm-ban-btn:disabled { opacity:.45; cursor:not-allowed; }
#pm-bancada .pm-ban-btn-primary, #pm-bancada .pm-ban-btn-success { background:var(--pm-primary); border-color:var(--pm-primary); color:var(--pm-on-primary); font-weight:700; }
#pm-bancada .pm-ban-btn-primary:hover, #pm-bancada .pm-ban-btn-success:hover { background:var(--pm-primary-hover); }
#pm-bancada .pm-ban-btn-primary:active, #pm-bancada .pm-ban-btn-success:active { background:var(--pm-primary-pressed); }
#pm-bancada .pm-ban-btn-danger { background:transparent; border-color:var(--pm-danger-ink); color:var(--pm-danger-ink); }
#pm-bancada .pm-ban-btn-danger:hover { background:var(--pm-danger-soft); }
#pm-bancada .pm-ban-btn-outline { padding:8px 12px; font-size:13px; }
#pm-bancada .pm-ban-badge { display:inline-flex; align-items:center; font-size:11px; font-weight:600; letter-spacing:.25px;
  text-transform:uppercase; border-radius:9999px; padding:3px 10px; vertical-align:middle;
  background:var(--pm-neutral-soft); color:var(--pm-neutral-ink); }
#pm-bancada .pm-ban-badge-status { background:var(--pm-info-soft); color:var(--pm-info-ink); }
#pm-bancada .pm-ban-badge-ok { background:var(--pm-success-soft); color:var(--pm-success-ink); }
#pm-bancada .pm-ban-muted { color:var(--pm-muted); font-size:14px; line-height:1.5; }
#pm-bancada .pm-ban-alert { border-radius:12px; padding:14px 16px; margin:0 0 16px; font-size:15px; }
#pm-bancada .pm-ban-alert-ok { background:var(--pm-success-soft); color:var(--pm-success-ink); }
#pm-bancada .pm-ban-alert-err { background:var(--pm-danger-soft); color:var(--pm-danger-ink); }
#pm-bancada label { display:block; font-size:15px; font-weight:500; margin:0 0 6px; }
#pm-bancada input, #pm-bancada select, #pm-bancada textarea { width:100%; padding:10px 12px; border:1px solid var(--pm-input-border);
  border-radius:8px; background:var(--pm-input-bg); color:var(--pm-text); font:inherit; font-size:16px; min-width:0; }
#pm-bancada input:focus, #pm-bancada select:focus, #pm-bancada textarea:focus { outline:3px solid var(--pm-ring); outline-offset:0; border-color:var(--pm-ring); }
#pm-bancada input::placeholder, #pm-bancada textarea::placeholder { color:var(--pm-muted); }
#pm-bancada .pm-info-rodape { margin-top:18px; text-align:right; font-size:11px; opacity:.55; }

#pm-bancada .pm-ban-search { display:flex; gap:10px; align-items:center; }
#pm-bancada .pm-ban-search input { flex:1; }
#pm-bancada .pm-ban-os { display:flex; flex-wrap:wrap; gap:12px; justify-content:space-between; align-items:center;
  padding:14px 4px; border-bottom:1px solid var(--pm-border); color:inherit; text-decoration:none; font-size:16px; }
#pm-bancada .pm-ban-os:last-child { border-bottom:0; }
#pm-bancada a.pm-ban-os:hover { background:var(--pm-subtle); }
#pm-bancada .pm-ban-form { display:grid; gap:16px; }
#pm-bancada .pm-ban-row { display:flex; flex-wrap:wrap; gap:10px; align-items:center; }
#pm-bancada .pm-ban-check { display:flex; gap:10px; align-items:center; font-weight:500; }
#pm-bancada .pm-ban-check input { width:20px; height:20px; accent-color:var(--pm-primary); }
#pm-bancada .pm-ban-presets { display:flex; flex-wrap:wrap; gap:8px; }
#pm-bancada .pm-ban-preset { padding:8px 14px; border:1px solid var(--pm-border); border-radius:9999px;
  background:var(--pm-card); color:var(--pm-text); font:inherit; font-size:14px; font-weight:500; cursor:pointer; }
#pm-bancada .pm-ban-preset:hover { background:var(--pm-primary-tint); }
#pm-bancada .pm-ban-note { background:var(--pm-subtle); border:1px solid var(--pm-border); border-radius:12px; padding:14px 16px; }
#pm-bancada .pm-ban-cam-controls { display:flex; flex-wrap:wrap; gap:10px; align-items:center; margin:12px 0; }
#pm-bancada .pm-ban-cam-controls select { width:auto; flex:1 1 200px; }
#pm-bancada .pm-ban-stage { background:var(--mapos-sidebar-bg,#17102b); border:1px solid var(--pm-border); border-radius:16px; overflow:hidden;
  aspect-ratio:16/9; display:flex; align-items:center; justify-content:center; }
#pm-bancada .pm-ban-stage:fullscreen { aspect-ratio:auto; }
#pm-bancada .pm-ban-stage video, #pm-bancada .pm-ban-stage canvas { width:100%; height:100%; object-fit:contain; }
#pm-bancada .pm-ban-upload { display:grid; gap:12px; }
@media (max-width:640px) {
  #pm-bancada { padding:4px 0 32px; }
  #pm-bancada .pm-ban-title { font-size:24px; }
  #pm-bancada .pm-ban-card { padding:16px; border-radius:14px; }
  #pm-bancada .pm-ban-search { flex-direction:column; align-items:stretch; }
  #pm-bancada .pm-ban-cam-controls .pm-ban-btn { flex:1 1 auto; justify-content:center; }
}

/* Correções de exibição (Edgar): nada sai do card — quebra de palavra,
   min-width:0 em grade/flex, tabela rola dentro do card, botões
   alinhados e foco visível p/ teclado. */
#pm-bancada { overflow-x:clip; }
#pm-bancada *, #pm-bancada *::before, #pm-bancada *::after { min-width:0; }
#pm-bancada h1, #pm-bancada h2, #pm-bancada h3, #pm-bancada h4, #pm-bancada p, #pm-bancada li, #pm-bancada td, #pm-bancada th,
#pm-bancada label, #pm-bancada a, #pm-bancada span, #pm-bancada strong, #pm-bancada div { overflow-wrap:anywhere; }
#pm-bancada img, #pm-bancada video, #pm-bancada canvas, #pm-bancada svg { max-width:100%; }
#pm-bancada table { max-width:100%; }
#pm-bancada [class*="table-wrap"], #pm-bancada [class*="tabela-wrap"] { overflow-x:auto; -webkit-overflow-scrolling:touch; max-width:100%; }
#pm-bancada input, #pm-bancada select, #pm-bancada textarea { max-width:100%; }
#pm-bancada button, #pm-bancada a[class*="btn"] { max-width:100%; white-space:normal; text-align:center; }
#pm-bancada :focus-visible { outline:3px solid var(--pm-ring,var(--mapos-ring,#3B82F6)); outline-offset:2px; }

/* Bancada rápida e prática (Edgar): campos e botões grandes, texto
   nunca sai do card, foco visível. Ctrl+Enter envia laudo/anotação. */
#pm-bancada .pm-ban-card, #pm-bancada .pm-ban-note, #pm-bancada .pm-ban-os { overflow-wrap:anywhere; }
#pm-bancada .pm-ban-os > span { min-width:0; overflow-wrap:anywhere; }
#pm-bancada .pm-ban-btn { min-height:48px; padding:13px 20px; font-size:15px; }
#pm-bancada .pm-ban-preset { min-height:44px; padding:10px 16px; font-size:15px; }
#pm-bancada input, #pm-bancada select { min-height:50px; font-size:17px; padding:12px 14px; }
#pm-bancada textarea { font-size:17px; line-height:1.55; padding:14px; min-height:110px; }
#pm-bancada .pm-ban-search input { font-size:19px; font-weight:600; }
#pm-bancada .pm-ban-actions .pm-ban-btn { flex:1 1 160px; }
@media (max-width:640px) { #pm-bancada .pm-ban-actions .pm-ban-btn { flex:1 1 100%; } }

/* Anexos da OS: miniaturas + lightbox (v1.0.14; mesmo CSS do partial). */
#pm-bancada .pm-ban-anexos { display:grid; grid-template-columns:repeat(auto-fill,minmax(min(104px,100%),1fr)); gap:10px;
  max-height:320px; overflow-y:auto; padding:2px; }
#pm-bancada .pm-ban-anexo { display:grid; gap:6px; padding:8px; border:1px solid var(--pm-border); border-radius:12px;
  background:var(--pm-subtle); color:var(--pm-text); font:inherit; cursor:pointer; text-align:center; min-height:44px; }
#pm-bancada .pm-ban-anexo:hover { border-color:var(--mapos-border,#e5e7eb); background:var(--pm-primary-tint); }
#pm-bancada .pm-ban-anexo-thumb { display:flex; align-items:center; justify-content:center; height:72px; border-radius:8px;
  overflow:hidden; background:var(--pm-card); color:var(--pm-muted); font-size:15px; font-weight:700;
  letter-spacing:.5px; text-transform:uppercase; }
#pm-bancada .pm-ban-anexo-thumb img { width:100%; height:100%; object-fit:cover; display:block; }
#pm-bancada .pm-ban-anexo-nome { font-size:12px; line-height:1.35; color:var(--pm-muted); overflow-wrap:anywhere;
  display:-webkit-box; -webkit-line-clamp:2; -webkit-box-orient:vertical; overflow:hidden; }
#pm-bancada .pm-ban-anexo-play { font-size:26px; color:var(--pm-primary-strong); }
#pm-bancada dialog.pm-ban-lightbox { border:1px solid var(--pm-border); border-radius:16px; padding:16px;
  background:var(--pm-card); color:var(--pm-text); max-width:min(920px,94vw); max-height:92dvh; }
#pm-bancada dialog.pm-ban-lightbox::backdrop { background:rgba(0,0,0,.62); }
#pm-bancada .pm-ban-lightbox-media { display:flex; align-items:center; justify-content:center; }
#pm-bancada .pm-ban-lightbox-media img, #pm-bancada .pm-ban-lightbox-media video {
  max-width:100%; max-height:calc(92dvh - 150px); border-radius:10px; }
#pm-bancada .pm-ban-lightbox-nome { font-weight:600; margin:12px 0 4px; overflow-wrap:anywhere; }
#pm-bancada .pm-ban-lightbox-acoes { display:flex; flex-wrap:wrap; gap:10px; margin-top:12px; }
#pm-bancada .pm-ban-lightbox-acoes .pm-ban-btn { flex:1 1 140px; }
#pm-bancada .pm-ban-alert-warn { background:var(--pm-warning-soft); color:var(--pm-warning-ink); }

/* Tela cheia standalone (antes CSS proprio divergente na view; agora
 * escopado em .pm-full no CSS inteiro do modulo). */
/* Bancada tela cheia — regras escopadas em .pm-full (wrapper da tela
   cheia) dentro do CSS inteiro do modulo; tema da base
   via variáveis --mapos-* (layout.css) com fallback do design system v5.
   <html> leva temaAtributosHtml() da base (dark/data-tema/preferência
   do usuário) — sem isso o standalone abria sempre no tema padrão. */
html:has(> body > #pm-bancada.pm-full), body:has(> #pm-bancada.pm-full) { margin:0; padding:0; min-height:100%; }
body:has(> #pm-bancada.pm-full) { background:var(--mapos-bg,#f6f5f9); }
#pm-bancada.pm-full {
  --pm-primary:var(--mapos-primary,#F37338); --pm-primary-hover:var(--mapos-primary-hover,#f47e48);
  --pm-primary-pressed:var(--mapos-primary-pressed,#DB6230);
  --pm-on-primary:var(--mapos-on-primary,#1f1633); --pm-primary-tint:var(--mapos-primary-tint,#feeee7);
  --pm-primary-strong:var(--mapos-primary-strong,#B34D1D);
  --pm-card:var(--mapos-surface,#ffffff); --pm-subtle:var(--mapos-surface-subtle,#f6f5f9);
  --pm-border:var(--mapos-border,#e5e7eb); --pm-text:var(--mapos-text,#1f1633);
  --pm-muted:var(--mapos-muted,#5b5470); --pm-input-bg:var(--mapos-field,#ffffff);
  --pm-input-border:var(--mapos-input,#8a849c); --pm-ring:var(--mapos-ring,#3B82F6);
  --pm-danger-ink:var(--mapos-danger-ink,#b31818); --pm-danger-soft:var(--mapos-danger-soft,#f8d2d2);
  --pm-success-ink:var(--mapos-success-ink,#136234); --pm-success-soft:var(--mapos-success-soft,#c9ecd5);
  --pm-warning-ink:var(--mapos-warning-ink,#8a5207); --pm-warning-soft:var(--mapos-warning-soft,#f6e3bf);
  --pm-info-ink:var(--mapos-info-ink,#0a5a86); --pm-info-soft:var(--mapos-info-soft,#cde4f6);
  --pm-progress-ink:var(--mapos-progress-ink,#5b21b6);
  --pm-dark-bg:var(--mapos-sidebar-bg,#17102b); --pm-dark-text:var(--mapos-sidebar-text,#ffffff);
  --pm-dark-muted:var(--mapos-sidebar-muted,rgba(255,255,255,.72));
  --pm-dark-border:var(--mapos-sidebar-border,rgba(255,255,255,.18));
  --pm-dark-hover:var(--mapos-sidebar-hover,rgba(255,255,255,.10));
  font-family:Rubik,-apple-system,system-ui,'Segoe UI',Helvetica,Arial,sans-serif;
  color:var(--pm-text); box-sizing:border-box; padding:0 0 16px; max-width:none; margin:0;
}
html.dark body:has(> #pm-bancada.pm-full) { background:var(--mapos-bg,#100a1e); }
html.dark #pm-bancada.pm-full {
  --pm-card:var(--mapos-surface,#150f23); --pm-subtle:var(--mapos-surface-subtle,#1b1430);
  --pm-border:var(--mapos-border,#362d59); --pm-text:var(--mapos-text,#ffffff);
  --pm-muted:var(--mapos-muted,rgba(255,255,255,.72)); --pm-input-bg:var(--mapos-field,#1f1633);
  --pm-input-border:var(--mapos-input,#756d8a); --pm-primary-tint:var(--mapos-primary-tint,#391f26);
  --pm-primary-strong:var(--mapos-primary-strong,#F37338);
}
#pm-bancada.pm-full *, #pm-bancada.pm-full *::before, #pm-bancada.pm-full *::after { box-sizing:border-box; }
/* Topo escuro: título + controles da câmera */
#pm-bancada.pm-full .pm-full-top { display:flex; flex-wrap:wrap; gap:10px; align-items:center;
  background:var(--pm-card); color:var(--pm-text);
  padding:14px 18px; margin:0 0 16px; border-bottom:1px solid var(--pm-border); }
#pm-bancada.pm-full .pm-full-top h1 { font-size:24px; font-weight:600; margin:0; margin-right:auto; letter-spacing:.2px; }
#pm-bancada.pm-full .pm-full-top select { width:auto; flex:0 1 260px; background:var(--pm-input-bg);
  color:var(--pm-text); border:1px solid var(--pm-input-border); }
#pm-bancada.pm-full .pm-top-zoom { display:flex; align-items:center; gap:8px; color:var(--pm-muted);
  font-size:13px; font-weight:500; text-transform:uppercase; letter-spacing:.4px; margin:0; }
#pm-bancada.pm-full .pm-top-zoom input[type="range"] { width:130px; accent-color:var(--pm-primary); padding:0; border:0; background:transparent; }
#pm-bancada.pm-full .pm-full-top .pm-ban-btn { border-color:var(--pm-input-border); color:var(--pm-text); }
#pm-bancada.pm-full .pm-full-top .pm-ban-btn:hover { background:var(--pm-subtle); }
#pm-bancada.pm-full .pm-full-top .pm-ban-btn-primary { background:var(--pm-primary); border-color:var(--pm-primary); color:var(--pm-on-primary); }
#pm-bancada.pm-full .pm-full-top .pm-ban-btn-primary:hover { background:var(--pm-primary-hover); }
#pm-bancada.pm-full .pm-full-top .pm-ban-btn[aria-pressed="true"] { background:var(--pm-primary-tint); color:var(--pm-primary-strong); }
#pm-bancada.pm-full .pm-full-body { padding:0 16px; }
#pm-bancada.pm-full .pm-full-grid { display:grid; grid-template-columns:minmax(0,1fr) 380px; gap:16px; align-items:start; }
#pm-bancada.pm-full .pm-full-side { display:grid; gap:16px; max-height:calc(100vh - 110px); overflow-y:auto; padding-right:2px; }
#pm-bancada.pm-full .pm-ban-card { background:var(--pm-card); border:1px solid var(--pm-border); border-radius:16px; padding:20px; margin:0; }
#pm-bancada.pm-full .pm-ban-card h3 { font-size:14px; font-weight:700; letter-spacing:1.2px;
  text-transform:uppercase; margin:0 0 14px; }
#pm-bancada.pm-full .pm-card-os h3 { color:var(--pm-primary-strong); }
#pm-bancada.pm-full .pm-card-controle h3 { color:var(--pm-success-ink); }
#pm-bancada.pm-full .pm-card-laudo h3 { color:var(--pm-progress-ink); }
#pm-bancada.pm-full .pm-card-anotacoes h3 { color:var(--pm-warning-ink); }
#pm-bancada.pm-full .pm-card-anexos h3 { color:var(--pm-info-ink); }
#pm-bancada.pm-full .pm-ban-btn { display:inline-flex; align-items:center; justify-content:center; gap:6px; padding:12px 16px; border:1px solid var(--pm-input-border);
  border-radius:8px; background:transparent; color:var(--pm-text); font:inherit; font-size:14px; font-weight:500;
  letter-spacing:.2px; text-transform:uppercase; cursor:pointer; text-decoration:none; line-height:1.14; }
#pm-bancada.pm-full .pm-ban-btn:hover { background:var(--pm-subtle); }
#pm-bancada.pm-full .pm-ban-btn:disabled { opacity:.45; cursor:not-allowed; }
#pm-bancada.pm-full .pm-ban-btn-primary { background:var(--pm-primary); border-color:var(--pm-primary); color:var(--pm-on-primary); font-weight:700; }
#pm-bancada.pm-full .pm-ban-btn-primary:hover { background:var(--pm-primary-hover); }
#pm-bancada.pm-full .pm-ban-btn-danger { border-color:var(--pm-danger-ink); color:var(--pm-danger-ink); }
#pm-bancada.pm-full .pm-ban-btn[aria-pressed="true"] { background:var(--pm-primary-tint); }
#pm-bancada.pm-full .pm-ban-btn-iniciar { background:var(--pm-success-soft); border-color:var(--pm-success-ink); color:var(--pm-success-ink); font-weight:700; }
#pm-bancada.pm-full .pm-ban-btn-iniciar:hover { filter:brightness(.96); }
#pm-bancada.pm-full .pm-ban-btn-finalizar { background:var(--pm-primary-pressed); border-color:var(--pm-primary-pressed); color:var(--pm-on-primary); font-weight:700; }
#pm-bancada.pm-full .pm-ban-btn-finalizar:hover { background:var(--pm-primary); }
#pm-bancada.pm-full .pm-ban-badge { display:inline-flex; font-size:11px; font-weight:600; letter-spacing:.25px; text-transform:uppercase;
  border-radius:9999px; padding:3px 10px; background:var(--pm-info-soft); color:var(--pm-info-ink); vertical-align:middle; }
#pm-bancada.pm-full .pm-ban-muted { color:var(--pm-muted); font-size:14px; line-height:1.5; }
#pm-bancada.pm-full .pm-ban-alert { border-radius:12px; padding:14px 16px; margin:0 0 16px; font-size:15px; }
#pm-bancada.pm-full .pm-ban-alert-ok { background:var(--pm-success-soft); color:var(--pm-success-ink); }
#pm-bancada.pm-full .pm-ban-alert-warn { background:var(--pm-warning-soft); color:var(--pm-warning-ink); }
#pm-bancada.pm-full .pm-ban-alert-err { background:var(--pm-danger-soft); color:var(--pm-danger-ink); }
#pm-bancada.pm-full label { display:block; font-size:15px; font-weight:500; margin:0 0 6px; }
#pm-bancada.pm-full input, #pm-bancada.pm-full select, #pm-bancada.pm-full textarea { width:100%; padding:10px 12px; border:1px solid var(--pm-input-border);
  border-radius:8px; background:var(--pm-input-bg); color:var(--pm-text); font:inherit; font-size:16px; min-width:0; }
#pm-bancada.pm-full input:focus, #pm-bancada.pm-full select:focus, #pm-bancada.pm-full textarea:focus { outline:3px solid var(--pm-ring); border-color:var(--pm-ring); }
#pm-bancada.pm-full .pm-ban-search { display:flex; gap:10px; align-items:center; }
#pm-bancada.pm-full .pm-ban-search input { flex:1; }
#pm-bancada.pm-full .pm-ban-os { display:flex; flex-wrap:wrap; gap:12px; justify-content:space-between; align-items:center;
  padding:12px 4px; border-bottom:1px solid var(--pm-border); color:inherit; text-decoration:none; font-size:16px; }
#pm-bancada.pm-full .pm-ban-os:last-child { border-bottom:0; }
#pm-bancada.pm-full .pm-ban-form { display:grid; gap:14px; }
#pm-bancada.pm-full .pm-ban-presets { display:flex; flex-wrap:wrap; gap:8px; margin:0 0 12px; }
#pm-bancada.pm-full .pm-ban-preset { padding:8px 14px; border:1px solid var(--pm-border); border-radius:9999px;
  background:var(--pm-card); color:var(--pm-text); font:inherit; font-size:14px; font-weight:500; cursor:pointer; text-transform:none; letter-spacing:0; }
#pm-bancada.pm-full .pm-ban-note { background:var(--pm-subtle); border:1px solid var(--pm-border); border-radius:12px; padding:12px 14px; margin:0 0 10px; }
#pm-bancada.pm-full .pm-ban-cam-controls { display:flex; flex-wrap:wrap; gap:10px; align-items:center; margin:12px 0 0; }
#pm-bancada.pm-full .pm-ban-stage { position:relative; background:var(--pm-subtle); border:1px solid var(--pm-border); border-radius:16px; overflow:hidden;
  aspect-ratio:16/9; min-height:320px; display:flex; align-items:center; justify-content:center; }
#pm-bancada.pm-full .pm-ban-stage:fullscreen { aspect-ratio:auto; }
#pm-bancada.pm-full .pm-ban-stage video, #pm-bancada.pm-full .pm-ban-stage canvas { width:100%; height:100%; object-fit:contain; background:var(--mapos-sidebar-bg,#17102b); }
#pm-bancada.pm-full .pm-ban-empty { text-align:center; color:var(--pm-muted); padding:32px 20px; max-width:520px; }
#pm-bancada.pm-full .pm-ban-empty strong { display:block; color:var(--pm-text); font-size:20px; font-weight:600; margin:0 0 10px; }
#pm-bancada.pm-full .pm-ban-empty p { margin:0; font-size:15px; line-height:1.6; }
#pm-bancada.pm-full .pm-ban-crono { font-size:52px; font-weight:600; font-variant-numeric:tabular-nums; text-align:center; margin:4px 0 16px; letter-spacing:1px; }
#pm-bancada.pm-full .pm-ban-actions { display:flex; flex-wrap:wrap; gap:10px; }
#pm-bancada.pm-full .pm-ban-actions .pm-ban-btn { flex:1 1 auto; }
#pm-bancada.pm-full .pm-info-rodape { margin-top:14px; padding:0 16px; text-align:right; font-size:11px; opacity:.55; }
@media (max-width:900px) {
  #pm-bancada.pm-full .pm-full-grid { grid-template-columns:1fr; }
  #pm-bancada.pm-full .pm-full-side { max-height:none; overflow:visible; }
  #pm-bancada.pm-full .pm-ban-card { padding:16px; border-radius:14px; }
  #pm-bancada.pm-full .pm-full-top h1 { flex:1 1 100%; margin-right:0; }
  #pm-bancada.pm-full .pm-full-top select { flex:1 1 100%; }
  #pm-bancada.pm-full .pm-full-top .pm-ban-btn { flex:1 1 auto; }
  #pm-bancada.pm-full .pm-top-zoom { flex:1 1 100%; }
  #pm-bancada.pm-full .pm-top-zoom input[type="range"] { flex:1; width:auto; }
  #pm-bancada.pm-full .pm-ban-stage { min-height:220px; }
  #pm-bancada.pm-full .pm-ban-crono { font-size:42px; }
  #pm-bancada.pm-full .pm-ban-cam-controls .pm-ban-btn { flex:1 1 auto; }
}

/* Correções de exibição (Edgar): nada sai do card — quebra de palavra,
   min-width:0 em grade/flex, tabela rola dentro do card, botões
   alinhados e foco visível p/ teclado. */
#pm-bancada.pm-full { overflow-x:clip; }
#pm-bancada.pm-full *, #pm-bancada.pm-full *::before, #pm-bancada.pm-full *::after { min-width:0; }
#pm-bancada.pm-full h1, #pm-bancada.pm-full h2, #pm-bancada.pm-full h3, #pm-bancada.pm-full h4, #pm-bancada.pm-full p, #pm-bancada.pm-full li, #pm-bancada.pm-full td, #pm-bancada.pm-full th,
#pm-bancada.pm-full label, #pm-bancada.pm-full a, #pm-bancada.pm-full span, #pm-bancada.pm-full strong, #pm-bancada.pm-full div { overflow-wrap:anywhere; }
#pm-bancada.pm-full img, #pm-bancada.pm-full video, #pm-bancada.pm-full canvas, #pm-bancada.pm-full svg { max-width:100%; }
#pm-bancada.pm-full table { max-width:100%; }
#pm-bancada.pm-full [class*="table-wrap"], #pm-bancada.pm-full [class*="tabela-wrap"] { overflow-x:auto; -webkit-overflow-scrolling:touch; max-width:100%; }
#pm-bancada.pm-full input, #pm-bancada.pm-full select, #pm-bancada.pm-full textarea { max-width:100%; }
#pm-bancada.pm-full button, #pm-bancada.pm-full a[class*="btn"] { max-width:100%; white-space:normal; text-align:center; }
#pm-bancada.pm-full :focus-visible { outline:3px solid var(--pm-ring,var(--mapos-ring,#3B82F6)); outline-offset:2px; }

/* Bancada rápida e prática (Edgar): campos e botões grandes, texto
   nunca sai do card, foco visível. Ctrl+Enter envia laudo/anotação. */
#pm-bancada.pm-full .pm-ban-card, #pm-bancada.pm-full .pm-ban-note, #pm-bancada.pm-full .pm-ban-os { overflow-wrap:anywhere; }
#pm-bancada.pm-full .pm-ban-os > span { min-width:0; overflow-wrap:anywhere; }
#pm-bancada.pm-full .pm-ban-btn { min-height:48px; padding:13px 20px; font-size:15px; }
#pm-bancada.pm-full .pm-ban-preset { min-height:44px; padding:10px 16px; font-size:15px; }
#pm-bancada.pm-full input, #pm-bancada.pm-full select { min-height:50px; font-size:17px; padding:12px 14px; }
#pm-bancada.pm-full textarea { font-size:17px; line-height:1.55; padding:14px; min-height:110px; }
#pm-bancada.pm-full .pm-ban-search input { font-size:19px; font-weight:600; }
#pm-bancada.pm-full .pm-ban-actions .pm-ban-btn { flex:1 1 160px; }
@media (max-width:640px) { #pm-bancada.pm-full .pm-ban-actions .pm-ban-btn { flex:1 1 100%; } }

/* Relatorios (antes so embutido; agora no CSS inteiro do modulo). */
#pm-bancada-relatorios{font-family:Rubik,-apple-system,system-ui,sans-serif;color:var(--mapos-text,#1f1633);max-width:1200px;margin:0 auto;padding:8px 4px 40px;box-sizing:border-box}
#pm-bancada-relatorios *{box-sizing:border-box}
#pm-bancada-relatorios .pm-rel-card{background:var(--mapos-surface,#fff);border:1px solid var(--mapos-border,#e5e7eb);border-radius:18px;padding:22px;margin:0 0 20px;overflow-x:auto}
#pm-bancada-relatorios h2{font-size:28px;margin:8px 0} #pm-bancada-relatorios h3{font-size:19px;margin:0 0 14px}
#pm-bancada-relatorios table{border-collapse:collapse;width:100%;min-width:420px}
#pm-bancada-relatorios th,#pm-bancada-relatorios td{text-align:left;padding:9px 10px;border-bottom:1px solid var(--mapos-border,#e5e7eb);font-size:15px}
#pm-bancada-relatorios .pm-rel-muted{color:var(--mapos-muted,#5b5470)}
#pm-bancada-relatorios .pm-rel-btn{display:inline-flex;padding:11px 16px;border:1px solid var(--mapos-input,#8a849c);border-radius:12px;color:var(--mapos-text,#1f1633);text-decoration:none;font-weight:600;background:var(--mapos-surface,#fff)}
#pm-bancada-relatorios .pm-rel-form{display:flex;flex-wrap:wrap;gap:12px;align-items:end;margin:0 0 20px}
#pm-bancada-relatorios input{padding:11px;border:1px solid var(--mapos-input,#8a849c);border-radius:10px;background:var(--mapos-field,#fff);color:var(--mapos-text,#1f1633);font:inherit}
#pm-bancada-relatorios .pm-rel-alerta{background:var(--mapos-danger-soft,#f8d2d2);color:var(--mapos-danger-ink,#b31818);border-radius:12px;padding:14px;margin:0 0 16px;font-weight:600}
#pm-bancada-relatorios .pm-info-rodape{margin-top:18px;text-align:right;font-size:11px;opacity:.55}
@media(max-width:640px){#pm-bancada-relatorios .pm-rel-card{padding:14px}}

/* Correções de exibição (Edgar): nada sai do card — quebra de palavra,
   min-width:0 em grade/flex, tabela rola dentro do card, botões
   alinhados e foco visível p/ teclado. */
#pm-bancada-relatorios { overflow-x:clip; }
#pm-bancada-relatorios *, #pm-bancada-relatorios *::before, #pm-bancada-relatorios *::after { min-width:0; }
#pm-bancada-relatorios h1, #pm-bancada-relatorios h2, #pm-bancada-relatorios h3, #pm-bancada-relatorios h4, #pm-bancada-relatorios p, #pm-bancada-relatorios li, #pm-bancada-relatorios td, #pm-bancada-relatorios th,
#pm-bancada-relatorios label, #pm-bancada-relatorios a, #pm-bancada-relatorios span, #pm-bancada-relatorios strong, #pm-bancada-relatorios div { overflow-wrap:anywhere; }
#pm-bancada-relatorios img, #pm-bancada-relatorios video, #pm-bancada-relatorios canvas, #pm-bancada-relatorios svg { max-width:100%; }
#pm-bancada-relatorios table { max-width:100%; }
#pm-bancada-relatorios [class*="table-wrap"], #pm-bancada-relatorios [class*="tabela-wrap"] { overflow-x:auto; -webkit-overflow-scrolling:touch; max-width:100%; }
#pm-bancada-relatorios input, #pm-bancada-relatorios select, #pm-bancada-relatorios textarea { max-width:100%; }
#pm-bancada-relatorios button, #pm-bancada-relatorios a[class*="btn"] { max-width:100%; white-space:normal; text-align:center; }
#pm-bancada-relatorios :focus-visible { outline:3px solid var(--pm-ring,var(--mapos-ring,#3B82F6)); outline-offset:2px; }

/* ===== Auditoria definitiva de layout (item 77 do guia) =====
 * 1) Nenhum atributo style inline em view/HTML de JS (CSP bloqueia).
 * 2) CSS embutido com nonce IDENTICO a este arquivo externo.
 * 3) Bordas de cards/secoes/fieldset na cor primaria do tema
 *    (var(--mapos-primary), a cor dos botoes do tema), moldura 2px;
 *    divisorias internas discretas mantidas.
 * 4) Reforco anti-reset da base: o layout.css do MapOS v6 tem reset
 *    agressivo em @layer shell com !important (margin/padding/border
 *    zerados, campo transparente sem largura/raio, label/titulo com
 *    font:inherit). Declaracao !important SEM camada perde para a
 *    camada shell; por isso o reforco entra na MESMA @layer shell,
 *    escopado no wrapper do modulo e depois do reset (especificidade
 *    de id vence o :where do reset). So propriedades criticas de
 *    layout/formulario levam !important. */
@layer shell {
#pm-bancada, #pm-bancada *, #pm-bancada *::before, #pm-bancada *::after { box-sizing:border-box !important; }
#pm-bancada { min-width:0 !important; overflow-x:clip !important; }
#pm-bancada-relatorios { --pm-primary:var(--mapos-primary,#F37338); --pm-primary-hover:var(--mapos-primary-hover,#f47e48);
  --pm-on-primary:var(--mapos-on-primary,#1f1633); --pm-card:var(--mapos-surface,#ffffff);
  --pm-subtle:var(--mapos-surface-subtle,#f6f5f9); --pm-border:var(--mapos-border,#e5e7eb);
  --pm-text:var(--mapos-text,#1f1633); --pm-muted:var(--mapos-muted,#5b5470);
  --pm-input-bg:var(--mapos-field,#ffffff); --pm-input-border:var(--mapos-input,#8a849c);
  --pm-ring:var(--mapos-ring,#3B82F6); --pm-danger-ink:var(--mapos-danger-ink,#b31818);
  --pm-danger-soft:var(--mapos-danger-soft,#f8d2d2); --pm-success-ink:var(--mapos-success-ink,#136234);
  --pm-success-soft:var(--mapos-success-soft,#c9ecd5); min-width:0 !important; overflow-x:clip !important; }
html.dark #pm-bancada-relatorios, body.dark #pm-bancada-relatorios, body.dark-mode #pm-bancada-relatorios {
  --pm-card:var(--mapos-surface,#150f23); --pm-subtle:var(--mapos-surface-subtle,#1b1430);
  --pm-border:var(--mapos-border,#362d59); --pm-text:var(--mapos-text,#ffffff);
  --pm-muted:var(--mapos-muted,rgba(255,255,255,.72)); --pm-input-bg:var(--mapos-field,#1f1633);
  --pm-input-border:var(--mapos-input,#756d8a); }
#pm-bancada-relatorios, #pm-bancada-relatorios *, #pm-bancada-relatorios *::before, #pm-bancada-relatorios *::after { box-sizing:border-box !important; }
#pm-bancada label { display:block !important; margin:0 0 6px !important;
  font-size:15px !important; font-weight:500 !important; line-height:1.4 !important; }
#pm-bancada input:not([type="checkbox"]):not([type="radio"]):not([type="hidden"]):not([type="range"]),
#pm-bancada select, #pm-bancada textarea { display:block !important; width:100% !important; min-width:0 !important;
  max-width:100% !important; margin:0 !important; padding:12px 14px !important;
  border:1.5px solid var(--pm-input-border) !important; border-radius:10px !important;
  background:var(--pm-input-bg) !important; color:var(--pm-text) !important;
  font:inherit !important; font-size:16px !important; line-height:1.4 !important;
  appearance:auto !important; -webkit-appearance:auto !important; }
#pm-bancada textarea { min-height:76px !important; }
#pm-bancada input[type="checkbox"], #pm-bancada input[type="radio"] { display:inline-block !important;
  width:20px !important; height:20px !important; min-width:20px !important; margin:0 !important;
  padding:0 !important; accent-color:var(--mapos-primary,#F37338) !important;
  appearance:auto !important; -webkit-appearance:auto !important; flex:0 0 auto !important; }
#pm-bancada-relatorios label { display:block !important; margin:0 0 6px !important;
  font-size:15px !important; font-weight:500 !important; line-height:1.4 !important; }
#pm-bancada-relatorios input:not([type="checkbox"]):not([type="radio"]):not([type="hidden"]):not([type="range"]),
#pm-bancada-relatorios select, #pm-bancada-relatorios textarea { display:block !important; width:100% !important; min-width:0 !important;
  max-width:100% !important; margin:0 !important; padding:12px 14px !important;
  border:1.5px solid var(--pm-input-border) !important; border-radius:10px !important;
  background:var(--pm-input-bg) !important; color:var(--pm-text) !important;
  font:inherit !important; font-size:16px !important; line-height:1.4 !important;
  appearance:auto !important; -webkit-appearance:auto !important; }
#pm-bancada-relatorios textarea { min-height:76px !important; }
#pm-bancada-relatorios input[type="checkbox"], #pm-bancada-relatorios input[type="radio"] { display:inline-block !important;
  width:20px !important; height:20px !important; min-width:20px !important; margin:0 !important;
  padding:0 !important; accent-color:var(--mapos-primary,#F37338) !important;
  appearance:auto !important; -webkit-appearance:auto !important; flex:0 0 auto !important; }
#pm-bancada .pm-ban-btn, #pm-bancada-relatorios .pm-rel-btn { display:inline-flex !important; align-items:center !important;
  justify-content:center !important; gap:7px !important; width:auto !important; max-width:100% !important;
  margin:0 !important; padding:13px 20px !important; min-height:44px !important;
  border:1.5px solid var(--pm-input-border) !important; border-radius:10px !important;
  background:var(--pm-card) !important; color:var(--pm-text) !important;
  font:inherit !important; font-size:14px !important; font-weight:600 !important; line-height:1.2 !important;
  text-decoration:none !important; text-align:center !important; cursor:pointer !important;
  appearance:none !important; -webkit-appearance:none !important; }
#pm-bancada .pm-ban-btn-primary { background:var(--mapos-primary,#F37338) !important; border-color:var(--mapos-primary,#F37338) !important; color:var(--pm-on-primary) !important; font-weight:700 !important; }
#pm-bancada .pm-ban-btn-success { background:var(--mapos-primary,#F37338) !important; border-color:var(--mapos-primary,#F37338) !important; color:var(--pm-on-primary) !important; font-weight:700 !important; }
#pm-bancada .pm-ban-btn-danger { background:transparent !important; border-color:var(--pm-danger-ink) !important; color:var(--pm-danger-ink) !important; }
#pm-bancada .pm-ban-header { display:flex !important; flex-wrap:wrap !important; gap:16px !important;
  justify-content:space-between !important; align-items:flex-end !important; margin:8px 0 18px !important; }
#pm-bancada .pm-ban-title { display:block !important; margin:0 !important; font-size:30px !important;
  font-weight:700 !important; line-height:1.15 !important; }
#pm-bancada .pm-ban-sub { display:block !important; margin:6px 0 0 !important; font-size:15px !important;
  line-height:1.5 !important; color:var(--pm-muted) !important; }
#pm-bancada .pm-ban-muted { font-size:14px !important; line-height:1.5 !important; color:var(--pm-muted) !important; }
#pm-bancada .pm-ban-badge { display:inline-flex !important; align-items:center !important;
  padding:3px 10px !important; margin:0 !important; border-radius:9999px !important;
  font-size:11px !important; font-weight:700 !important; line-height:1.4 !important; }
#pm-bancada .pm-ban-alert { display:block !important; padding:14px 16px !important; margin:0 0 16px !important;
  border:1px solid var(--mapos-border,#e5e7eb) !important; border-radius:12px !important;
  font-size:15px !important; line-height:1.5 !important; }
#pm-bancada .pm-ban-alert-ok { background:var(--pm-success-soft) !important; color:var(--pm-success-ink) !important; }
#pm-bancada .pm-ban-alert-warn { background:var(--pm-warning-soft,#f6e3bf) !important; color:var(--pm-warning-ink,#8a5207) !important; }
#pm-bancada .pm-ban-alert-err { background:var(--pm-danger-soft) !important; color:var(--pm-danger-ink) !important; }
#pm-bancada .pm-info-rodape { display:block !important; margin:18px 0 0 !important; padding:0 !important;
  text-align:right !important; font-size:11px !important; }
/* Botao de ajuda: reserva propria (o pm_ajuda.css do Core pode nao carregar). */
#pm-bancada .pm-ajuda-btn { display:inline-flex !important; align-items:center !important; justify-content:center !important;
  width:34px !important; height:34px !important; min-height:34px !important; margin:0 0 0 8px !important;
  padding:0 !important; border:1px solid var(--mapos-border,#e5e7eb) !important; border-radius:999px !important;
  background:var(--pm-card) !important; color:var(--pm-text) !important; font:inherit !important;
  font-weight:700 !important; cursor:pointer !important; vertical-align:middle !important; }
/* Cards/secoes: moldura na cor primaria do tema (botoes do tema). */
#pm-bancada .pm-ban-card { display:block !important; margin:0 0 20px !important; padding:22px !important;
  border:1px solid var(--mapos-border,#e5e7eb) !important; border-radius:16px !important;
  background:var(--pm-card) !important; color:var(--pm-text) !important; min-width:0 !important; }
#pm-bancada .pm-ban-card h3 { display:flex !important; flex-wrap:wrap !important; align-items:center !important; gap:10px !important; margin:0 0 16px !important; font-size:20px !important; font-weight:700 !important; line-height:1.25 !important; }
#pm-bancada .pm-ban-note, #pm-bancada .pm-ban-anexo, #pm-bancada .pm-ban-lightbox { border:1px solid var(--mapos-border,#e5e7eb) !important;
  border-radius:14px !important; background:var(--pm-card) !important; min-width:0 !important; }
#pm-bancada fieldset { display:block !important; margin:0 !important; padding:16px !important;
  border:1px solid var(--mapos-border,#e5e7eb) !important; border-radius:14px !important;
  background:var(--pm-card) !important; min-width:0 !important; }
#pm-bancada legend { display:block !important; margin:0 !important; padding:0 8px !important;
  font-size:16px !important; font-weight:700 !important; line-height:1.4 !important; color:var(--pm-text) !important; }
#pm-bancada .pm-ban-form, #pm-bancada .pm-ban-upload, #pm-bancada .pm-ban-anexos { display:grid !important; gap:14px !important; min-width:0 !important; }
#pm-bancada .pm-ban-actions, #pm-bancada .pm-ban-row, #pm-bancada .pm-ban-presets, #pm-bancada .pm-ban-cam-controls, #pm-bancada .pm-ban-lightbox-acoes { display:flex !important; flex-wrap:wrap !important; gap:10px !important; align-items:center !important; min-width:0 !important; }
#pm-bancada label.pm-ban-check, #pm-bancada label.pm-ban-radio, #pm-bancada label.pm-ban-radio-card,
#pm-bancada label.pm-ban-venda-card, #pm-bancada label.pm-ban-selecionar { display:flex !important; gap:10px !important;
  align-items:center !important; margin:0 !important; }
#pm-bancada table { width:100% !important; border-collapse:collapse !important; }
#pm-bancada th, #pm-bancada td { padding:10px 8px !important; margin:0 !important;
  border-bottom:1px solid var(--pm-border) !important; text-align:left !important;
  font-size:15px !important; line-height:1.45 !important; vertical-align:top !important; }
#pm-bancada img, #pm-bancada video, #pm-bancada canvas, #pm-bancada svg { max-width:100% !important; }
#pm-bancada-relatorios h2 { display:block !important; margin:8px 0 !important; font-size:28px !important; font-weight:700 !important; line-height:1.2 !important; }
#pm-bancada-relatorios .pm-rel-card { display:block !important; margin:0 0 20px !important; padding:22px !important;
  border:1px solid var(--mapos-border,#e5e7eb) !important; border-radius:16px !important;
  background:var(--pm-card) !important; color:var(--pm-text) !important; overflow-x:auto !important; }
#pm-bancada-relatorios .pm-rel-card h3 { display:block !important; margin:0 0 14px !important; font-size:19px !important; font-weight:700 !important; line-height:1.3 !important; }
#pm-bancada-relatorios .pm-rel-form { display:flex !important; flex-wrap:wrap !important; gap:12px !important;
  align-items:flex-end !important; margin:0 0 20px !important; padding:0 !important; }
#pm-bancada-relatorios .pm-rel-muted { font-size:14px !important; line-height:1.5 !important; color:var(--pm-muted) !important; }
#pm-bancada-relatorios .pm-rel-alerta { display:block !important; padding:14px 16px !important; margin:0 0 16px !important;
  border:1px solid var(--mapos-border,#e5e7eb) !important; border-radius:12px !important;
  background:var(--pm-danger-soft) !important; color:var(--pm-danger-ink) !important;
  font-size:15px !important; font-weight:600 !important; }
#pm-bancada-relatorios table { width:100% !important; border-collapse:collapse !important; }
#pm-bancada-relatorios th, #pm-bancada-relatorios td { padding:9px 10px !important; margin:0 !important;
  border-bottom:1px solid var(--pm-border) !important; text-align:left !important;
  font-size:15px !important; line-height:1.45 !important; }
#pm-bancada-relatorios .pm-info-rodape { display:block !important; margin:18px 0 0 !important;
  text-align:right !important; font-size:11px !important; }
#pm-bancada.pm-ban-wrap { display:block !important; }
#pm-bancada .pm-ban-os { display:flex !important; flex-wrap:wrap !important; gap:12px !important;
  justify-content:space-between !important; align-items:center !important; margin:0 !important;
  padding:14px 6px !important; border-bottom:1px solid var(--pm-border) !important;
  color:var(--pm-text) !important; text-decoration:none !important; font-size:16px !important; line-height:1.45 !important; }
#pm-bancada .pm-ban-os-link { cursor:pointer !important; }
#pm-bancada .pm-ban-search { display:flex !important; gap:10px !important; align-items:center !important; margin:0 !important; }
#pm-bancada .pm-ban-search input { flex:1 1 auto !important; width:auto !important; font-size:19px !important; font-weight:600 !important; }
#pm-bancada .pm-ban-preset { display:inline-flex !important; align-items:center !important; justify-content:center !important;
  margin:0 !important; padding:10px 16px !important; min-height:44px !important;
  border:1px solid var(--mapos-border,#e5e7eb) !important; border-radius:9999px !important;
  background:var(--pm-card) !important; color:var(--pm-text) !important; font:inherit !important;
  font-size:15px !important; font-weight:500 !important; cursor:pointer !important;
  appearance:none !important; -webkit-appearance:none !important; }
#pm-bancada .pm-ban-note { display:block !important; margin:0 0 10px !important; padding:14px 16px !important;
  background:var(--pm-subtle) !important; }
#pm-bancada .pm-ban-stage { display:flex !important; align-items:center !important; justify-content:center !important;
  position:relative !important; margin:0 !important; padding:0 !important; overflow:hidden !important;
  border:1px solid var(--mapos-border,#e5e7eb) !important; border-radius:16px !important;
  background:var(--mapos-sidebar-bg,#17102b) !important; aspect-ratio:16/9 !important; min-height:320px !important; }
#pm-bancada .pm-ban-stage video, #pm-bancada .pm-ban-stage canvas { width:100% !important; height:100% !important; object-fit:contain !important; }
#pm-bancada .pm-ban-anexo { display:grid !important; gap:6px !important; margin:0 !important; padding:8px !important;
  min-height:44px !important; background:var(--pm-subtle) !important; color:var(--pm-text) !important;
  font:inherit !important; cursor:pointer !important; text-align:center !important;
  appearance:none !important; -webkit-appearance:none !important; }
#pm-bancada .pm-ban-anexo-thumb { display:flex !important; align-items:center !important; justify-content:center !important;
  height:72px !important; margin:0 !important; padding:0 !important; border-radius:8px !important; overflow:hidden !important;
  background:var(--pm-card) !important; color:var(--pm-muted) !important; font-size:15px !important; font-weight:700 !important; }
#pm-bancada .pm-ban-anexo-nome { display:block !important; margin:0 !important; padding:0 !important;
  font-size:12px !important; line-height:1.35 !important; color:var(--pm-muted) !important; }
#pm-bancada dialog.pm-ban-lightbox { margin:auto !important; padding:16px !important;
  max-width:min(920px,94vw) !important; max-height:92dvh !important;
  background:var(--pm-card) !important; color:var(--pm-text) !important; }
#pm-bancada .pm-ban-lightbox-nome { display:block !important; margin:12px 0 4px !important; font-weight:600 !important; }
#pm-bancada .pm-ban-btn-outline { padding:8px 12px !important; font-size:13px !important; min-height:40px !important; }
#pm-bancada .pm-ban-cam-controls select { width:auto !important; flex:1 1 200px !important; }
/* Tela cheia: reforco escopado (nao vaza para a tela normal). */
#pm-bancada.pm-full { max-width:none !important; margin:0 !important; padding:0 0 16px !important; }
#pm-bancada.pm-full .pm-full-top { display:flex !important; flex-wrap:wrap !important; gap:10px !important;
  align-items:center !important; margin:0 0 16px !important; padding:14px 18px !important;
  border-bottom:1px solid var(--mapos-border,#e5e7eb) !important;
  background:var(--pm-card) !important; color:var(--pm-text) !important; }
#pm-bancada.pm-full .pm-full-top h1 { display:block !important; margin:0 auto 0 0 !important;
  font-size:24px !important; font-weight:600 !important; line-height:1.2 !important; }
#pm-bancada.pm-full .pm-full-top select { width:auto !important; flex:0 1 260px !important; }
#pm-bancada.pm-full label.pm-top-zoom { display:flex !important; align-items:center !important; gap:8px !important;
  margin:0 !important; font-size:13px !important; text-transform:uppercase !important; }
#pm-bancada.pm-full .pm-top-zoom input[type="range"] { width:130px !important; min-width:80px !important;
  margin:0 !important; padding:0 !important; border:0 !important; background:transparent !important;
  accent-color:var(--mapos-primary,#F37338) !important; }
#pm-bancada.pm-full .pm-full-body { display:block !important; margin:0 !important; padding:0 16px !important; }
#pm-bancada.pm-full .pm-full-grid { display:grid !important; grid-template-columns:minmax(0,1fr) 380px !important;
  gap:16px !important; align-items:start !important; }
#pm-bancada.pm-full .pm-full-side { display:grid !important; gap:16px !important;
  max-height:calc(100vh - 110px) !important; overflow-y:auto !important; padding-right:2px !important; }
#pm-bancada.pm-full .pm-ban-card { margin:0 !important; padding:20px !important; }
#pm-bancada.pm-full .pm-ban-card h3 { font-size:14px !important; letter-spacing:1.2px !important; text-transform:uppercase !important; }
#pm-bancada.pm-full .pm-ban-crono { display:block !important; margin:4px 0 16px !important; padding:0 !important;
  font-size:52px !important; font-weight:600 !important; line-height:1.1 !important; text-align:center !important; }
#pm-bancada.pm-full .pm-ban-empty { display:block !important; margin:0 !important; padding:32px 20px !important; text-align:center !important; }
#pm-bancada.pm-full .pm-ban-empty strong { display:block !important; margin:0 0 10px !important;
  font-size:20px !important; font-weight:600 !important; line-height:1.3 !important; }
#pm-bancada.pm-full .pm-ban-btn-iniciar { background:var(--pm-success-soft) !important;
  border-color:var(--pm-success-ink) !important; color:var(--pm-success-ink) !important; font-weight:700 !important; }
#pm-bancada.pm-full .pm-ban-btn-finalizar { background:var(--pm-primary-pressed) !important;
  border-color:var(--pm-primary-pressed) !important; color:var(--pm-on-primary) !important; font-weight:700 !important; }
@media (max-width:900px) {
  #pm-bancada.pm-full .pm-full-grid { grid-template-columns:1fr !important; }
  #pm-bancada.pm-full .pm-full-side { max-height:none !important; overflow:visible !important; }
  #pm-bancada.pm-full .pm-full-top h1, #pm-bancada.pm-full .pm-full-top select,
  #pm-bancada.pm-full label.pm-top-zoom { flex:1 1 100% !important; }
  #pm-bancada.pm-full .pm-ban-stage { min-height:220px !important; }
  #pm-bancada.pm-full .pm-ban-crono { font-size:42px !important; }
}
#pm-bancada input:not([type="checkbox"]):not([type="radio"]):not([type="hidden"]):not([type="range"]), #pm-bancada select { min-height:50px !important; font-size:17px !important; }
#pm-bancada textarea { min-height:110px !important; font-size:17px !important; line-height:1.55 !important; padding:14px !important; }

@media (max-width:720px) {
  #pm-bancada .pm-ban-title { font-size:24px !important; }
  #pm-bancada .pm-ban-card, #pm-bancada-relatorios .pm-rel-card { padding:16px !important; border-radius:14px !important; }
  #pm-bancada .pm-ban-tabs { flex-wrap:nowrap !important; overflow-x:auto !important; padding-bottom:4px !important; }
  #pm-bancada .pm-ban-tab { white-space:nowrap !important; flex:0 0 auto !important; }
  #pm-bancada .pm-ban-actions .pm-ban-btn { flex:1 1 auto !important; }
}
#pm-bancada [hidden], #pm-bancada-relatorios [hidden] { display:none !important; }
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
  #pm-bancada { max-width:100% !important; overflow-x:clip !important; }
  #pm-bancada table { max-width:100% !important; }
  #pm-bancada td, #pm-bancada th { overflow-wrap:anywhere !important; }
  @media (max-width:640px) {
    #pm-bancada table { font-size:13px !important; }
    #pm-bancada td, #pm-bancada th { padding:6px 6px !important; }
    #pm-bancada h2 { font-size:22px !important; }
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
<script defer src="<?= site_url('bancada/asset_js') ?>"></script>
<script defer src="<?= base_url('assets/js/pm_bancada.js?v=1022') ?>"></script>
<div class="pm-ban-wrap" id="pm-bancada" data-pm-tutorial-tela="bancada" data-pm-tutorial-url="<?= site_url('tutorial') ?>"
     data-csrf-name="<?= $h($csrfName) ?>" data-csrf-hash="<?= $h($csrfHash) ?>"
     data-os-id="<?= $os ? (int)$os['id'] : 0 ?>"
     data-url-chunk="<?= site_url('bancada/gravar_chunk') ?>"
     data-url-finalizar="<?= site_url('bancada/finalizar_anexo') ?>"
     data-url-cronometro="<?= site_url('bancada/ajax_cronometro') ?>"
     data-url-laudo="<?= site_url('bancada/salvar_laudo') ?>"
     data-url-laudo-historico="<?= site_url('bancada/ajax_laudo_historico/' . ($os ? (int)$os['id'] : 0)) ?>"
     data-url-produtos="<?= site_url('bancada/ajax_produtos') ?>"
     data-crono-segundos="<?= (int)($bancadaTempoTotal ?? 0) ?>"
     data-crono-aberta="<?= !empty($bancadaSessaoAberta) && empty($bancadaSessaoAberta['pausado_em']) ? '1' : '0' ?>"
     data-crono-pausada="<?= !empty($bancadaSessaoAberta) && !empty($bancadaSessaoAberta['pausado_em']) ? '1' : '0' ?>">
  <div class="pm-ban-header">
    <div>
      <h2 class="pm-ban-title">Bancada do Técnico <?php if (!empty($pmAjuda) && (!empty($pmAjuda['objetivo']) || !empty($pmAjuda['secoes']))): ?><button type="button" class="pm-ajuda-btn" data-pm-ajuda data-pm-ajuda-json="<?= htmlspecialchars(json_encode($pmAjuda, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), ENT_QUOTES, 'UTF-8') ?>" title="Ajuda — como funciona Bancada do Técnico" aria-label="Ajuda — como funciona Bancada do Técnico">?</button><?php endif; ?></h2>
      <p class="pm-ban-sub">Olá, <?= $h($usuario['usuario_nome'] ?? '') ?>.</p>
    </div>
    <div class="pm-ban-actions">
      <?php if (empty($relatoriosCentralizadosOcultar)): ?><a class="pm-ban-btn" href="<?= site_url('bancada/relatorios') ?>">Relatórios</a><?php endif; ?>
      <a class="pm-ban-btn pm-ban-btn-primary" href="<?= site_url('bancada/tela_cheia' . ($os ? '/' . (int)$os['id'] : '')) ?>">⛶ Bancada em tela cheia</a>
      <?php if ($os): ?><a class="pm-ban-btn" href="<?= site_url('bancada') ?>">← Minhas OS</a><?php endif; ?>
    </div>
  </div>

  <?php if (!empty($erroPainel)): ?><div class="pm-ban-alert pm-ban-alert-err"><?= $h($erroPainel) ?></div><?php endif; ?>
  <?php if (!empty($avisoBancada)): ?><div class="pm-ban-alert pm-ban-alert-warn"><?= $h($avisoBancada) ?></div><?php endif; ?>
  <?php if ($this->session->flashdata('success')): ?><div class="pm-ban-alert pm-ban-alert-ok"><?= $h($this->session->flashdata('success')) ?></div><?php endif; ?>
  <?php if ($this->session->flashdata('error')): ?><div class="pm-ban-alert pm-ban-alert-err"><?= $h($this->session->flashdata('error')) ?></div><?php endif; ?>

  <?php if (!$os): ?>
    <form method="get" action="<?= site_url('bancada') ?>" class="pm-ban-card pm-ban-search" data-pm-tour="ban-busca">
      <input type="search" name="busca" value="<?= $h($busca ?? '') ?>" placeholder="Importar OS: número, cliente ou produto…" autofocus />
      <button class="pm-ban-btn pm-ban-btn-primary" type="submit">Buscar</button>
    </form>

    <?php if (!empty($resultados)): ?>
      <section class="pm-ban-card">
        <h3>Resultados da busca</h3>
        <?php foreach ($resultados as $o): ?>
          <div class="pm-ban-os">
            <div><strong>OS #<?= (int)$o['id'] ?></strong> — <?= $h($o['cliente']['nome'] ?? '') ?>
              <span class="pm-ban-badge"><?= $h($o['status']['nome'] ?? $o['status'] ?? '') ?></span>
              <div class="pm-ban-muted"><?= $h($o['descricao_produto'] ?? '') ?> · técnico: <?= $h($o['tecnico']['nome'] ?? '—') ?></div>
            </div>
            <form method="post" action="<?= site_url('bancada/importar_os') ?>">
              <input type="hidden" name="<?= $csrfName ?>" value="<?= $csrfHash ?>" />
              <input type="hidden" name="os_id" value="<?= (int)$o['id'] ?>" />
              <button class="pm-ban-btn pm-ban-btn-primary" type="submit">Importar p/ minha bancada</button>
            </form>
          </div>
        <?php endforeach; ?>
      </section>
    <?php endif; ?>

    <form method="get" action="<?= site_url('bancada') ?>" class="pm-ban-card pm-ban-row" aria-label="Filtrar minha fila" data-pm-tour="ban-fila">
      <label>Prioridade
        <select name="prioridade">
          <option value="">Todas</option>
          <?php foreach (['urgente' => 'Urgente', 'alta' => 'Alta', 'normal' => 'Normal', 'baixa' => 'Baixa'] as $pk => $pl): ?>
            <option value="<?= $pk ?>" <?= (($filtrosFila['prioridade'] ?? '') === $pk) ? 'selected' : '' ?>><?= $pl ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <label class="pm-ban-check"><input type="checkbox" name="atrasadas" value="1" <?= !empty($filtrosFila['atrasadas']) ? 'checked' : '' ?> /> Só atrasadas</label>
      <button class="pm-ban-btn" type="submit">Filtrar fila</button>
    </form>
    <section class="pm-ban-card" data-pm-tour="ban-os">
      <h3>Minha fila</h3>
      <?php if (empty($minhas)): ?>
        <p class="pm-ban-muted">Nenhuma OS aberta para você.</p>
      <?php else: foreach ($minhas as $o): ?>
        <a class="pm-ban-os pm-ban-os-link" href="<?= site_url('bancada/os/' . (int)$o['id']) ?>">
          <div><strong>OS #<?= (int)$o['id'] ?></strong> — <?= $h($o['cliente']['nome'] ?? '') ?>
            <span class="pm-ban-badge"><?= $h($o['status']['nome'] ?? $o['status'] ?? '') ?></span>
            <?php if (!empty($o['importada'])): ?><span class="pm-ban-badge">importada</span><?php endif; ?>
            <?php if (!empty($o['bancada']['prioridade']) && $o['bancada']['prioridade'] !== 'normal'): ?><span class="pm-ban-badge"><?= $h($o['bancada']['prioridade']) ?></span><?php endif; ?>
            <?php if (!empty($o['bancada']['atrasada'])): ?><span class="pm-ban-badge">atrasada</span><?php endif; ?>
            <?php if (!empty($o['bancada']['sessao_aberta'])): ?><span class="pm-ban-badge">em atendimento</span><?php endif; ?>
            <div class="pm-ban-muted"><?= $h($o['descricao_produto'] ?? '') ?><?= !empty($o['bancada']['prazo']) ? ' · prazo ' . $h(date('d/m/Y', strtotime((string)$o['bancada']['prazo']))) : '' ?><?= !empty($o['bancada']['responsavel']) ? ' · resp.: ' . $h($o['bancada']['responsavel']) : '' ?></div>
          </div>
          <span aria-hidden="true">›</span>
        </a>
      <?php endforeach; endif; ?>
    </section>

  <?php else: ?>
    <section class="pm-ban-card">
      <h3>OS #<?= (int)$os['id'] ?> — <?= $h($os['cliente']['nome'] ?? '') ?>
        <span class="pm-ban-badge"><?= $h($os['status']['nome'] ?? $os['status'] ?? '') ?></span></h3>
      <p class="pm-ban-muted"><?= $h($os['descricao_produto'] ?? '') ?></p>
      <?php if (!empty($os['defeito'])): ?><p><strong>Defeito relatado:</strong> <?= $h($os['defeito']) ?></p><?php endif; ?>
    </section>

    <section class="pm-ban-card">
      <h3>Tempo de bancada</h3>
      <div class="pm-ban-crono" id="pm-ban-crono">00:00:00</div>
      <div class="pm-ban-row">
        <button type="button" class="pm-ban-btn pm-ban-btn-primary" id="pm-ban-crono-start">Iniciar serviço</button>
        <button type="button" class="pm-ban-btn" id="pm-ban-crono-pause" disabled>Pausar</button>
        <span class="pm-ban-muted" id="pm-ban-crono-status"></span>
      </div>
      <?php if (!empty($bancadaSessoes)): ?>
        <p class="pm-ban-muted">Sessões: <?php foreach ($bancadaSessoes as $sess): ?>
          <?= $h($sess['tecnico_nome'] ?? '') ?> <?= $h($sess['iniciado_em']) ?> → <?= $h($sess['finalizado_em'] ?? 'aberta') ?> (<?= (int)round(((int)$sess['duracao_segundos']) / 60) ?> min);
        <?php endforeach; ?></p>
      <?php endif; ?>
      <form method="post" action="<?= site_url('bancada/fila_os') ?>" class="pm-ban-row">
        <input type="hidden" name="<?= $csrfName ?>" value="<?= $csrfHash ?>" />
        <input type="hidden" name="os_id" value="<?= (int)$os['id'] ?>" />
        <label>Prioridade
          <select name="prioridade">
            <?php foreach (['urgente' => 'Urgente', 'alta' => 'Alta', 'normal' => 'Normal', 'baixa' => 'Baixa'] as $pk => $pl): ?>
              <option value="<?= $pk ?>" <?= (($bancadaFila['prioridade'] ?? 'normal') === $pk) ? 'selected' : '' ?>><?= $pl ?></option>
            <?php endforeach; ?>
          </select>
        </label>
        <label>Prazo <input type="date" name="prazo" value="<?= $h($bancadaFila['prazo'] ?? '') ?>" /></label>
        <button class="pm-ban-btn" type="submit">Salvar fila</button>
      </form>
      <form method="post" action="<?= site_url('bancada/transferir_os') ?>" class="pm-ban-row">
        <input type="hidden" name="<?= $csrfName ?>" value="<?= $csrfHash ?>" />
        <input type="hidden" name="os_id" value="<?= (int)$os['id'] ?>" />
        <label>Transferir p/ técnico (id) <input type="number" min="1" name="tecnico_id" placeholder="Id do técnico" /></label>
        <button class="pm-ban-btn" name="acao" value="transferir" type="submit">Transferir</button>
        <button class="pm-ban-btn" name="acao" value="devolver" type="submit">Devolver (sair da minha bancada)</button>
      </form>
      <details>
        <summary>Finalizar serviço (checklist de saída)</summary>
        <form method="post" action="<?= site_url('bancada/finalizar_servico') ?>" class="pm-ban-form">
          <input type="hidden" name="<?= $csrfName ?>" value="<?= $csrfHash ?>" />
          <input type="hidden" name="os_id" value="<?= (int)$os['id'] ?>" />
          <?php foreach (['Laudo preenchido', 'Fotos/anexos conferidos', 'Acessórios devolvidos', 'Equipamento testado', 'Cliente avisado'] as $iCheck => $itemCheck): ?>
            <label class="pm-ban-check">
              <input type="hidden" name="checklist_item[]" value="<?= $h($itemCheck) ?>" />
              <input type="checkbox" name="checklist_ok[<?= $iCheck ?>]" value="1" /> <?= $h($itemCheck) ?>
            </label>
          <?php endforeach; ?>
          <label class="pm-ban-check"><input type="checkbox" name="confirmar_pendentes" value="1" /> Finalizar mesmo com item pendente</label>
          <button class="pm-ban-btn pm-ban-btn-primary" type="submit">Finalizar serviço e mudar status da OS</button>
        </form>
      </details>
    </section>

    <section class="pm-ban-card" id="pm-ban-camera-card">
      <h3>Câmera da bancada</h3>
      <div class="pm-ban-cam-controls">
        <select id="pm-ban-camera-select" aria-label="Selecionar câmera"></select>
        <button type="button" class="pm-ban-btn" id="pm-ban-cam-start">Ligar câmera</button>
        <button type="button" class="pm-ban-btn" id="pm-ban-cam-full">⛶ Câmera em tela cheia</button>
      </div>
      <div class="pm-ban-stage" id="pm-ban-stage">
        <video id="pm-ban-video" autoplay playsinline muted></video>
        <canvas id="pm-ban-canvas" hidden></canvas>
      </div>
      <div class="pm-ban-cam-controls">
        <label>Zoom <input type="range" id="pm-ban-zoom" min="1" max="5" step="0.1" value="1" /></label>
        <button type="button" class="pm-ban-btn" id="pm-ban-freeze" disabled>Congelar</button>
        <button type="button" class="pm-ban-btn pm-ban-btn-primary" id="pm-ban-photo" disabled>Foto</button>
        <button type="button" class="pm-ban-btn pm-ban-btn-danger" id="pm-ban-rec" disabled>● Gravar vídeo</button>
        <span id="pm-ban-rec-time" class="pm-ban-muted"></span>
      </div>
      <div class="pm-ban-cam-controls" id="pm-ban-draw-controls" hidden>
        <span>Marcar na foto:</span>
        <input type="color" id="pm-ban-draw-color" value="#ff3b30" aria-label="Cor da marcação" />
        <button type="button" class="pm-ban-btn" id="pm-ban-draw-clear">Limpar marcações</button>
        <button type="button" class="pm-ban-btn pm-ban-btn-primary" id="pm-ban-photo-send">Enviar foto p/ OS</button>
        <button type="button" class="pm-ban-btn" id="pm-ban-photo-cancel">Descartar</button>
      </div>
      <p class="pm-ban-muted" id="pm-ban-cam-status"></p>
      <label class="pm-ban-upload">Ou anexar arquivo do dispositivo
        <input type="file" id="pm-ban-file" accept="image/*,video/*" />
      </label>
    </section>

    <section class="pm-ban-card">
      <h3>Laudo técnico</h3>
      <div class="pm-ban-presets">
        <?php foreach ($presets as $preset): ?>
          <button type="button" class="pm-ban-btn pm-ban-btn-outline pm-ban-preset" data-text="<?= $h($preset) ?>"><?= $h(trim($preset, ': ')) ?></button>
        <?php endforeach; ?>
      </div>
      <form method="post" action="<?= site_url('bancada/salvar_laudo') ?>" class="pm-ban-form">
        <input type="hidden" name="<?= $csrfName ?>" value="<?= $csrfHash ?>" />
        <input type="hidden" name="os_id" value="<?= (int)$os['id'] ?>" />
        <textarea name="laudo" id="pm-ban-laudo" rows="7" autofocus placeholder="Laudo…"><?= $h($os['laudo_tecnico'] ?? '') ?></textarea>
        <div class="pm-ban-row">
          <button class="pm-ban-btn pm-ban-btn-primary" type="submit">Salvar laudo na OS</button>
          <span class="pm-ban-muted" id="pm-ban-laudo-status"></span>
          <a class="pm-ban-btn" href="<?= site_url('bancada/imprimir_laudo/' . (int)$os['id']) ?>" target="_blank" rel="noopener">Imprimir / PDF</a>
          <button type="button" class="pm-ban-btn" id="pm-ban-laudo-historico-btn">Versões do laudo</button>
        </div>
        <div id="pm-ban-laudo-historico" class="pm-ban-muted"></div>
      </form>
    </section>

    <section class="pm-ban-card">
      <h3>Anotações</h3>
      <?php foreach (($os['anotacoes'] ?? []) as $an): ?>
        <div class="pm-ban-note"><span class="pm-ban-muted"><?= $h($an['data_hora'] ?? $an['criado_em'] ?? '') ?></span> <?= $h($an['texto'] ?? $an['anotacao'] ?? '') ?></div>
      <?php endforeach; ?>
      <form method="post" action="<?= site_url('bancada/anotar') ?>" class="pm-ban-form">
        <input type="hidden" name="<?= $csrfName ?>" value="<?= $csrfHash ?>" />
        <input type="hidden" name="os_id" value="<?= (int)$os['id'] ?>" />
        <textarea name="texto" rows="2" placeholder="Nova anotação… (Ctrl+Enter envia)" required></textarea>
        <button class="pm-ban-btn" type="submit">Anotar</button>
      </form>
    </section>

    <section class="pm-ban-card">
      <h3>Anexos da OS<?= !empty($os['anexos']) ? ' (' . count($os['anexos']) . ')' : '' ?></h3>
      <?php $this->load->view('bancada/bancada_anexos', ['os' => $os]); ?>
    </section>

    <section class="pm-ban-card">
      <h3>Fazer pedido para esta OS</h3>
      <form method="post" action="<?= site_url('bancada/fazer_pedido') ?>" class="pm-ban-form">
        <input type="hidden" name="<?= $csrfName ?>" value="<?= $csrfHash ?>" />
        <input type="hidden" name="os_id" value="<?= (int)$os['id'] ?>" />
        <input type="hidden" name="clientes_id" value="<?= (int)($os['cliente']['id'] ?? 0) ?>" />
        <label>Tipo <select name="tipo">
          <option value="cliente">Pedido de cliente</option>
          <option value="estoque">Estoque da loja</option>
          <option value="troca_cliente">Troca de cliente</option>
        </select></label>
        <label>Buscar produto <input type="search" id="pm-ban-pedido-busca" placeholder="Nome do produto…" autocomplete="off" /></label>
        <div id="pm-ban-pedido-resultados" class="pm-ban-row"></div>
        <div id="pm-ban-pedido-itens">
          <div class="pm-ban-pedido-item">
            <input type="hidden" name="item_produto_id[]" value="" />
            <label>Descrição <input name="item_descricao[]" required /></label>
            <div class="pm-ban-row">
              <label>Qtd <input name="item_quantidade[]" type="number" step="0.01" min="0.01" value="1" /></label>
              <label>Custo <input name="item_custo[]" type="number" step="0.01" min="0" value="0" /></label>
              <label>Preço <input name="item_preco[]" type="number" step="0.01" min="0" value="0" /></label>
            </div>
          </div>
        </div>
        <button type="button" class="pm-ban-btn" id="pm-ban-pedido-add">+ Outro item</button>
        <label>Prazo <input type="date" name="prazo_entrega" /></label>
        <label>Observações <textarea name="observacoes" rows="2"></textarea></label>
        <label class="pm-ban-check"><input type="checkbox" name="aprovar_agora" value="1" /> Aprovar agora</label>
        <button class="pm-ban-btn pm-ban-btn-primary" type="submit">Criar pedido</button>
      </form>
    </section>
  <?php endif; ?>
</div>

<?php if (!empty($pmInfo)): ?>
<div class="pm-info-rodape">
  <?= !empty($pmInfo['conectado']) ? 'Integração extra via Painel Master' : 'Sem conexão com o Painel · Integração extra via Painel Master' ?>
  · Painel v<?= $h($pmInfo['painel_versao'] ?? '—') ?> · <?= 'Bancada' ?> v<?= $h($pmInfo['modulo_versao']) ?>
  · © <?= date('Y') ?> Edgar Meireles · <a href="https://github.com/ICCodeLib/-Map-OS---Painel-Extra" target="_blank" rel="noopener">GitHub</a>
</div>
<?php endif; ?>
