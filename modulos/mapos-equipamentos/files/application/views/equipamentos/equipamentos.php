<?php
defined('BASEPATH') or exit('No direct script access allowed');
$csrfName = $this->security->get_csrf_token_name();
$csrfHash = $this->security->get_csrf_hash();
$h = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
$dadosJson = json_encode(['equipamentos' => $equipamentos ?? [], 'config' => $config ?? [], 'usuario' => $usuario ?? []], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP);
?>
<link rel="stylesheet" href="<?= base_url('assets/css/pm_equipamentos.css?v=1016') ?>" />
<style nonce="<?= function_exists('segurancaNonceAtual') ? e(segurancaNonceAtual()) : '' ?>">
/* PAINEL Master — Módulo Equipamentos v1.0.1
 * CSS embutido nas views com nonce CSP + este arquivo externo idêntico
 * (assets/css/pm_equipamentos.css, ?v=1016). Tema claro/escuro via
 * variáveis --mapos-* da base, sempre com fallback; cores de ação e de
 * status são fixas e legíveis nos dois temas. Escopo: #pm-equipamentos-app
 * (o wrapper de toda view tem esse id). Responsivo PC + celular.
 */
#pm-equipamentos-app {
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
  --pm-verde:#16a34a; --pm-vermelho:#dc2626; --pm-laranja:#f59e0b; --pm-azul:#2563eb;
  --pm-azul-claro:#0284c7; --pm-violeta:#7c3aed; --pm-teal:#0d9488; --pm-rosa:#db2777;
  font-family:Rubik,-apple-system,system-ui,'Segoe UI',Helvetica,Arial,sans-serif;
  color:var(--pm-text); max-width:1400px; margin:0 auto; padding:8px 4px 40px; box-sizing:border-box;
}
html.dark #pm-equipamentos-app, body.dark #pm-equipamentos-app, body.dark-mode #pm-equipamentos-app {
  --pm-card:var(--mapos-surface,#150f23); --pm-subtle:var(--mapos-surface-subtle,#1b1430);
  --pm-border:var(--mapos-border,#362d59); --pm-text:var(--mapos-text,#ffffff);
  --pm-muted:var(--mapos-muted,rgba(255,255,255,.72)); --pm-input-bg:var(--mapos-field,#1f1633);
  --pm-input-border:var(--mapos-input,#756d8a);
  --pm-primary-tint:var(--mapos-primary-tint,#391f26); --pm-primary-strong:var(--mapos-primary-strong,#F37338);
}
#pm-equipamentos-app *, #pm-equipamentos-app *::before, #pm-equipamentos-app *::after { box-sizing:border-box; }

/* ---------- Cabeçalho / faixa ---------- */
#pm-equipamentos-app .pm-eq-header { display:flex; flex-wrap:wrap; gap:16px; justify-content:space-between; align-items:flex-end; margin:8px 0 18px; }
#pm-equipamentos-app .pm-eq-faixa { align-items:center; padding:18px 22px; border-radius:18px; color:#fff;
  background:linear-gradient(115deg,#0f766e 0%,#1d4ed8 55%,#6d28d9 110%);
  box-shadow:0 10px 28px rgba(20,60,140,.32); }
#pm-equipamentos-app .pm-eq-title { font-size:30px; font-weight:700; line-height:1.15; margin:0; }
#pm-equipamentos-app .pm-eq-sub { color:var(--pm-muted); font-size:15px; line-height:1.5; margin:6px 0 0; }
#pm-equipamentos-app .pm-eq-faixa .pm-eq-sub { color:rgba(255,255,255,.94); }
#pm-equipamentos-app .pm-eq-faixa .pm-eq-btn { border-color:rgba(255,255,255,.55); color:#fff; background:rgba(255,255,255,.12); }
#pm-equipamentos-app .pm-eq-faixa .pm-eq-btn:hover { background:rgba(255,255,255,.26); }

/* ---------- Abas/pills (padrão Pedidos) ---------- */
#pm-equipamentos-app .pm-eq-tabs { display:flex; flex-wrap:wrap; gap:8px; margin:0 0 20px; }
#pm-equipamentos-app .pm-eq-tab { padding:9px 16px; border:1px solid var(--pm-border); border-radius:9999px;
  color:var(--pm-muted); font-size:15px; font-weight:500; text-decoration:none; background:var(--pm-card); }
#pm-equipamentos-app .pm-eq-tab:hover { background:var(--pm-subtle); color:var(--pm-text); }
#pm-equipamentos-app .pm-eq-tab.active { background:var(--pm-primary-tint); color:var(--pm-text); font-weight:600;
  border-color:var(--mapos-border,#e5e7eb); box-shadow:inset 0 -3px 0 var(--pm-primary); }

/* ---------- Cards, botões, selos, alertas ---------- */
#pm-equipamentos-app .pm-eq-card { background:var(--pm-card); border:1px solid var(--pm-border); border-radius:18px;
  padding:22px; margin:0 0 20px; box-shadow:0 3px 14px rgba(31,22,51,.07); }
#pm-equipamentos-app .pm-eq-card h3 { font-size:20px; font-weight:700; margin:0 0 16px; display:flex; align-items:center; gap:10px; flex-wrap:wrap; }
#pm-equipamentos-app .pm-eq-card-azul { border-top:6px solid var(--pm-azul); }
#pm-equipamentos-app .pm-eq-card-verde { border-top:6px solid var(--pm-verde); }
#pm-equipamentos-app .pm-eq-card-laranja { border-top:6px solid var(--pm-laranja); }
#pm-equipamentos-app .pm-eq-card-violeta { border-top:6px solid var(--pm-violeta); }
#pm-equipamentos-app .pm-eq-card-teal { border-top:6px solid var(--pm-teal); }
#pm-equipamentos-app .pm-eq-card-rosa { border-top:6px solid var(--pm-rosa); }
#pm-equipamentos-app .pm-eq-actions { display:flex; flex-wrap:wrap; gap:10px; align-items:center; }
#pm-equipamentos-app .pm-eq-btn { display:inline-flex; align-items:center; justify-content:center; gap:8px; padding:12px 18px;
  border:1px solid var(--pm-input-border); border-radius:12px; background:transparent; color:var(--pm-text);
  font:inherit; font-size:14px; font-weight:600; letter-spacing:.2px; text-transform:uppercase;
  cursor:pointer; text-decoration:none; line-height:1.14; }
#pm-equipamentos-app .pm-eq-btn:hover { background:var(--pm-subtle); }
#pm-equipamentos-app .pm-eq-btn:disabled { opacity:.45; cursor:not-allowed; }
#pm-equipamentos-app .pm-eq-btn-primary { background:var(--pm-primary); border-color:var(--pm-primary); color:var(--pm-on-primary); font-weight:800; }
#pm-equipamentos-app .pm-eq-btn-primary:hover { background:var(--pm-primary-hover); }
#pm-equipamentos-app .pm-eq-btn-verde { background:linear-gradient(160deg,#22c55e,var(--pm-verde) 60%,#15803d); border-color:#15803d; color:#fff; font-weight:800; }
#pm-equipamentos-app .pm-eq-btn-azul { background:linear-gradient(160deg,#0ea5e9,var(--pm-azul-claro) 60%,#075985); border-color:#075985; color:#fff; font-weight:700; }
#pm-equipamentos-app .pm-eq-btn-violeta { background:linear-gradient(160deg,#8b5cf6,var(--pm-violeta) 60%,#5b21b6); border-color:#5b21b6; color:#fff; font-weight:700; }
#pm-equipamentos-app .pm-eq-btn-laranja { background:linear-gradient(160deg,#fbbf24,var(--pm-laranja) 60%,#b45309); border-color:#b45309; color:#451a03; font-weight:700; }
#pm-equipamentos-app .pm-eq-btn-teal { background:linear-gradient(160deg,#14b8a6,var(--pm-teal) 60%,#0f766e); border-color:#0f766e; color:#fff; font-weight:700; }
#pm-equipamentos-app .pm-eq-btn-vermelho { background:linear-gradient(160deg,#ef4444,var(--pm-vermelho) 60%,#991b1b); border-color:#991b1b; color:#fff; font-weight:700; }
#pm-equipamentos-app .pm-eq-btn-verde:hover, #pm-equipamentos-app .pm-eq-btn-azul:hover,
#pm-equipamentos-app .pm-eq-btn-violeta:hover, #pm-equipamentos-app .pm-eq-btn-teal:hover,
#pm-equipamentos-app .pm-eq-btn-vermelho:hover { filter:brightness(1.08); }
#pm-equipamentos-app .pm-eq-btn-sm { padding:8px 13px; font-size:13px; }
#pm-equipamentos-app .pm-eq-badge { display:inline-flex; align-items:center; font-size:11px; font-weight:700; letter-spacing:.25px;
  text-transform:uppercase; border-radius:9999px; padding:3px 10px; vertical-align:middle;
  background:var(--pm-neutral-soft); color:var(--pm-neutral-ink); }
#pm-equipamentos-app .pm-eq-badge-em_estoque { background:var(--pm-success-soft); color:var(--pm-success-ink); }
#pm-equipamentos-app .pm-eq-badge-reservado { background:var(--pm-warning-soft); color:var(--pm-warning-ink); }
#pm-equipamentos-app .pm-eq-badge-em_manutencao { background:var(--pm-info-soft); color:var(--pm-info-ink); }
#pm-equipamentos-app .pm-eq-badge-aguardando_retirada { background:#fde68a; color:#92400e; }
#pm-equipamentos-app .pm-eq-badge-vendido { background:#ddd6fe; color:#5b21b6; }
#pm-equipamentos-app .pm-eq-badge-entregue { background:var(--pm-neutral-soft); color:var(--pm-neutral-ink); }
#pm-equipamentos-app .pm-eq-badge-inativo { background:var(--pm-danger-soft); color:var(--pm-danger-ink); }
#pm-equipamentos-app .pm-eq-muted { color:var(--pm-muted); font-size:14px; line-height:1.5; }
#pm-equipamentos-app .pm-eq-alert { border-radius:12px; padding:14px 16px; margin:0 0 16px; font-size:15px; font-weight:600; }
#pm-equipamentos-app .pm-eq-alert-ok { background:var(--pm-success-soft); color:var(--pm-success-ink); }
#pm-equipamentos-app .pm-eq-alert-warn { background:var(--pm-warning-soft); color:var(--pm-warning-ink); }
#pm-equipamentos-app .pm-eq-alert-err { background:var(--pm-danger-soft); color:var(--pm-danger-ink); }
#pm-equipamentos-app .pm-info-rodape { margin-top:18px; text-align:right; font-size:11px; opacity:.55; }

/* ---------- Formulários e filtros ---------- */
#pm-equipamentos-app label { display:block; font-size:15px; font-weight:500; margin:0 0 6px; }
#pm-equipamentos-app input, #pm-equipamentos-app select, #pm-equipamentos-app textarea { width:100%; padding:11px 13px;
  border:1px solid var(--pm-input-border); border-radius:10px; background:var(--pm-input-bg); color:var(--pm-text);
  font:inherit; font-size:16px; min-width:0; }
#pm-equipamentos-app input:focus, #pm-equipamentos-app select:focus, #pm-equipamentos-app textarea:focus {
  outline:3px solid var(--pm-ring); outline-offset:0; border-color:var(--pm-ring); }
#pm-equipamentos-app input::placeholder, #pm-equipamentos-app textarea::placeholder { color:var(--pm-muted); }
#pm-equipamentos-app .pm-eq-grid { display:grid; grid-template-columns:repeat(auto-fit,minmax(min(220px,100%),1fr)); gap:16px; }
#pm-equipamentos-app .pm-eq-form { display:grid; gap:16px; }
#pm-equipamentos-app .pm-eq-check { display:flex; gap:10px; align-items:center; font-weight:500; }
#pm-equipamentos-app .pm-eq-check input { width:20px; height:20px; accent-color:var(--pm-primary); flex:0 0 auto; }
#pm-equipamentos-app fieldset { border:1px solid var(--pm-border); border-left:6px solid var(--pm-teal); border-radius:12px; padding:16px; margin:0; min-width:0; }
#pm-equipamentos-app fieldset:nth-of-type(2) { border-left-color:var(--pm-laranja); }
#pm-equipamentos-app fieldset:nth-of-type(3) { border-left-color:var(--pm-violeta); }
#pm-equipamentos-app legend { font-weight:700; padding:0 6px; }
#pm-equipamentos-app .pm-eq-filtros { display:grid; grid-template-columns:2fr 1fr 1fr 1fr auto; gap:12px; align-items:end; }
#pm-equipamentos-app .pm-eq-resultados { border:1px solid var(--pm-border); border-radius:12px; margin-top:8px; overflow:hidden; background:var(--pm-card); }
#pm-equipamentos-app .pm-eq-resultado { display:block; width:100%; text-align:left; padding:12px 14px; border:0;
  border-bottom:1px solid var(--pm-border); background:transparent; color:var(--pm-text); font:inherit; cursor:pointer; }
#pm-equipamentos-app .pm-eq-resultado:last-child { border-bottom:0; }
#pm-equipamentos-app .pm-eq-resultado:hover, #pm-equipamentos-app .pm-eq-resultado.pm-eq-selecionado { background:var(--pm-primary-tint); }
#pm-equipamentos-app .pm-eq-resultado small { display:block; color:var(--pm-muted); margin-top:2px; }

/* ---------- Lista de equipamentos (cards) ---------- */
#pm-equipamentos-app .pm-eq-lista { display:grid; grid-template-columns:repeat(auto-fill,minmax(min(300px,100%),1fr)); gap:16px; }
#pm-equipamentos-app .pm-eq-item { background:var(--pm-card); border:1px solid var(--pm-border); border-radius:16px;
  padding:18px; box-shadow:0 3px 14px rgba(31,22,51,.07); display:flex; flex-direction:column; gap:8px; }
#pm-equipamentos-app .pm-eq-item h4 { margin:0; font-size:18px; line-height:1.3; }
#pm-equipamentos-app .pm-eq-item h4 a { color:var(--pm-text); text-decoration:none; }
#pm-equipamentos-app .pm-eq-item h4 a:hover { color:var(--pm-primary-strong); text-decoration:underline; }
#pm-equipamentos-app .pm-eq-meta { color:var(--pm-muted); font-size:14px; line-height:1.55; }
#pm-equipamentos-app .pm-eq-meta strong { color:var(--pm-text); }
#pm-equipamentos-app .pm-eq-preco { font-size:20px; font-weight:800; color:var(--pm-success-ink); }
#pm-equipamentos-app .pm-eq-item .pm-eq-actions { margin-top:auto; padding-top:8px; }
#pm-equipamentos-app .pm-eq-vazio { text-align:center; padding:36px 16px; color:var(--pm-muted); font-size:16px; }

/* ---------- Detalhe, vínculos, histórico ---------- */
#pm-equipamentos-app .pm-eq-dados { display:grid; grid-template-columns:repeat(auto-fit,minmax(min(200px,100%),1fr)); gap:14px 22px; }
#pm-equipamentos-app .pm-eq-dado small { display:block; color:var(--pm-muted); font-size:12px; font-weight:700;
  text-transform:uppercase; letter-spacing:.4px; margin-bottom:3px; }
#pm-equipamentos-app .pm-eq-dado span { font-size:16px; font-weight:600; overflow-wrap:anywhere; }
#pm-equipamentos-app .pm-eq-acoes-grandes { display:grid; grid-template-columns:repeat(auto-fit,minmax(min(210px,100%),1fr)); gap:12px; }
#pm-equipamentos-app .pm-eq-acoes-grandes .pm-eq-btn { padding:16px 14px; font-size:15px; }
#pm-equipamentos-app .pm-eq-timeline { list-style:none; margin:0; padding:0 0 0 22px; position:relative; }
#pm-equipamentos-app .pm-eq-timeline::before { content:''; position:absolute; left:6px; top:6px; bottom:6px; width:2px; background:var(--pm-border); }
#pm-equipamentos-app .pm-eq-timeline li { position:relative; padding:0 0 18px; }
#pm-equipamentos-app .pm-eq-timeline li::before { content:''; position:absolute; left:-21px; top:5px; width:12px; height:12px;
  border-radius:50%; background:var(--pm-primary); border:2px solid var(--pm-card); }
#pm-equipamentos-app .pm-eq-timeline time { display:block; color:var(--pm-muted); font-size:13px; }
#pm-equipamentos-app .pm-eq-timeline strong { font-size:16px; }

/* ---------- Tabelas / relatórios ---------- */
#pm-equipamentos-app .pm-eq-table-wrap { overflow-x:auto; -webkit-overflow-scrolling:touch; }
#pm-equipamentos-app .pm-eq-table { width:100%; border-collapse:collapse; font-size:15px; min-width:480px; }
#pm-equipamentos-app .pm-eq-table th, #pm-equipamentos-app .pm-eq-table td { text-align:left; padding:10px 8px;
  border-bottom:1px solid var(--pm-border); vertical-align:top; }
#pm-equipamentos-app .pm-eq-table th { font-weight:600; color:var(--pm-muted); }
#pm-equipamentos-app .pm-eq-table .pm-eq-num { text-align:right; font-variant-numeric:tabular-nums; }
#pm-equipamentos-app .pm-eq-kpis { display:grid; grid-template-columns:repeat(auto-fit,minmax(min(180px,100%),1fr)); gap:16px; margin:0 0 20px; }
#pm-equipamentos-app .pm-eq-kpi { background:var(--pm-card); border:1px solid var(--pm-border); border-top:6px solid var(--pm-azul);
  border-radius:16px; padding:18px; }
#pm-equipamentos-app .pm-eq-kpi strong { display:block; font-size:32px; line-height:1.1; }
#pm-equipamentos-app .pm-eq-kpi span { color:var(--pm-muted); font-size:14px; font-weight:600; }

/* ---------- Modal ---------- */
#pm-equipamentos-app .pm-eq-modal-overlay { position:fixed; inset:0; background:rgba(15,10,30,.62); z-index:1050;
  display:flex; align-items:flex-start; justify-content:center; overflow-y:auto; padding:24px 12px; }
#pm-equipamentos-app .pm-eq-modal { background:var(--pm-card); color:var(--pm-text); border-radius:18px; padding:24px;
  width:100%; max-width:760px; box-shadow:0 18px 50px rgba(0,0,0,.35); }
#pm-equipamentos-app .pm-eq-modal h3 { margin:0 0 16px; font-size:22px; }

/* ---------- Celular ---------- */
@media (max-width: 820px) {
  #pm-equipamentos-app { padding:4px 0 32px; }
  #pm-equipamentos-app .pm-eq-title { font-size:24px; }
  #pm-equipamentos-app .pm-eq-faixa { padding:16px; }
  #pm-equipamentos-app .pm-eq-card { padding:16px; border-radius:14px; }
  #pm-equipamentos-app .pm-eq-tabs { flex-wrap:nowrap; overflow-x:auto; padding-bottom:4px; }
  #pm-equipamentos-app .pm-eq-tab { white-space:nowrap; }
  #pm-equipamentos-app .pm-eq-filtros { grid-template-columns:1fr 1fr; }
  #pm-equipamentos-app .pm-eq-filtros .pm-eq-busca-wrap { grid-column:1 / -1; }
  #pm-equipamentos-app .pm-eq-lista { grid-template-columns:1fr; }
  #pm-equipamentos-app .pm-eq-acoes-grandes { grid-template-columns:1fr 1fr; }
  #pm-equipamentos-app .pm-eq-actions .pm-eq-btn { flex:1 1 auto; }
  #pm-equipamentos-app .pm-eq-modal { padding:18px 14px; }
}
@media (max-width: 480px) {
  #pm-equipamentos-app .pm-eq-filtros { grid-template-columns:1fr; }
  #pm-equipamentos-app .pm-eq-acoes-grandes { grid-template-columns:1fr; }
}

/* ---------- Aba Equipamentos dentro da OS (v1.0.3) ---------- */
#pm-equipamentos-app .pm-eq-item-destaque { border-color:var(--mapos-border,#e5e7eb); background:var(--pm-primary-tint);
  box-shadow:inset 0 0 0 1px var(--pm-primary), 0 3px 14px rgba(31,22,51,.10); }
#pm-equipamentos-app .pm-eq-badge-os { background:var(--pm-primary); color:var(--pm-on-primary); }
#pm-equipamentos-app .pm-eq-badge-outro { background:var(--pm-warning-soft); color:var(--pm-warning-ink); }
#pm-equipamentos-app .pm-eq-badge-empresa { background:var(--pm-info-soft); color:var(--pm-info-ink); }
#pm-equipamentos-app .pm-eq-defeito { background:var(--pm-subtle); border:1px solid var(--pm-border);
  border-radius:10px; padding:10px 12px; font-size:14px; line-height:1.5; }


/* Correções de exibição (Edgar): nada sai do card — quebra de palavra,
   min-width:0 em grade/flex, tabela rola dentro do card, botões
   alinhados e foco visível p/ teclado. */
#pm-equipamentos-app { overflow-x:clip; }
#pm-equipamentos-app *, #pm-equipamentos-app *::before, #pm-equipamentos-app *::after { min-width:0; }
#pm-equipamentos-app h1, #pm-equipamentos-app h2, #pm-equipamentos-app h3, #pm-equipamentos-app h4, #pm-equipamentos-app p, #pm-equipamentos-app li, #pm-equipamentos-app td, #pm-equipamentos-app th,
#pm-equipamentos-app label, #pm-equipamentos-app a, #pm-equipamentos-app span, #pm-equipamentos-app strong, #pm-equipamentos-app div { overflow-wrap:anywhere; }
#pm-equipamentos-app img, #pm-equipamentos-app video, #pm-equipamentos-app canvas, #pm-equipamentos-app svg { max-width:100%; }
#pm-equipamentos-app table { max-width:100%; }
#pm-equipamentos-app [class*="table-wrap"], #pm-equipamentos-app [class*="tabela-wrap"] { overflow-x:auto; -webkit-overflow-scrolling:touch; max-width:100%; }
#pm-equipamentos-app input, #pm-equipamentos-app select, #pm-equipamentos-app textarea { max-width:100%; }
#pm-equipamentos-app button, #pm-equipamentos-app a[class*="btn"] { max-width:100%; white-space:normal; text-align:center; }
#pm-equipamentos-app :focus-visible { outline:3px solid var(--pm-ring,var(--mapos-ring,#3B82F6)); outline-offset:2px; }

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
#pm-equipamentos-app, #pm-equipamentos-app *, #pm-equipamentos-app *::before, #pm-equipamentos-app *::after { box-sizing:border-box !important; }
#pm-equipamentos-app { min-width:0 !important; overflow-x:clip !important; }
#pm-equipamentos-app label { display:block !important; margin:0 0 6px !important;
  font-size:15px !important; font-weight:500 !important; line-height:1.4 !important; }
#pm-equipamentos-app input:not([type="checkbox"]):not([type="radio"]):not([type="hidden"]):not([type="range"]),
#pm-equipamentos-app select, #pm-equipamentos-app textarea { display:block !important; width:100% !important; min-width:0 !important;
  max-width:100% !important; margin:0 !important; padding:11px 13px !important;
  border:1.5px solid var(--pm-input-border) !important; border-radius:10px !important;
  background:var(--pm-input-bg) !important; color:var(--pm-text) !important;
  font:inherit !important; font-size:16px !important; line-height:1.4 !important;
  appearance:auto !important; -webkit-appearance:auto !important; }
#pm-equipamentos-app textarea { min-height:76px !important; }
#pm-equipamentos-app input[type="checkbox"], #pm-equipamentos-app input[type="radio"] { display:inline-block !important;
  width:20px !important; height:20px !important; min-width:20px !important; margin:0 !important;
  padding:0 !important; accent-color:var(--mapos-primary,#F37338) !important;
  appearance:auto !important; -webkit-appearance:auto !important; flex:0 0 auto !important; }
#pm-equipamentos-app .pm-eq-btn { display:inline-flex !important; align-items:center !important;
  justify-content:center !important; gap:7px !important; width:auto !important; max-width:100% !important;
  margin:0 !important; padding:12px 18px !important; min-height:44px !important;
  border:1.5px solid var(--pm-input-border) !important; border-radius:12px !important;
  background:var(--pm-card) !important; color:var(--pm-text) !important;
  font:inherit !important; font-size:14px !important; font-weight:600 !important; line-height:1.2 !important;
  text-decoration:none !important; text-align:center !important; cursor:pointer !important;
  appearance:none !important; -webkit-appearance:none !important; }
#pm-equipamentos-app .pm-eq-btn-primary { background:var(--mapos-primary,#F37338) !important; border-color:var(--mapos-primary,#F37338) !important; color:var(--pm-on-primary) !important; font-weight:800 !important; }
#pm-equipamentos-app .pm-eq-btn-verde { background:linear-gradient(160deg,#22c55e,#16a34a 60%,#15803d) !important; border-color:#15803d !important; color:#fff !important; font-weight:800 !important; }
#pm-equipamentos-app .pm-eq-btn-azul { background:linear-gradient(160deg,#0ea5e9,#0284c7 60%,#075985) !important; border-color:#075985 !important; color:#fff !important; font-weight:700 !important; }
#pm-equipamentos-app .pm-eq-btn-violeta { background:linear-gradient(160deg,#8b5cf6,#7c3aed 60%,#5b21b6) !important; border-color:#5b21b6 !important; color:#fff !important; font-weight:700 !important; }
#pm-equipamentos-app .pm-eq-btn-laranja { background:linear-gradient(160deg,#fbbf24,#f59e0b 60%,#b45309) !important; border-color:#b45309 !important; color:#451a03 !important; font-weight:700 !important; }
#pm-equipamentos-app .pm-eq-btn-teal { background:linear-gradient(160deg,#14b8a6,#0d9488 60%,#0f766e) !important; border-color:#0f766e !important; color:#fff !important; font-weight:700 !important; }
#pm-equipamentos-app .pm-eq-btn-vermelho { background:linear-gradient(160deg,#ef4444,#dc2626 60%,#991b1b) !important; border-color:#991b1b !important; color:#fff !important; font-weight:700 !important; }
#pm-equipamentos-app .pm-eq-faixa .pm-eq-btn { border-color:rgba(255,255,255,.65) !important;
  background:rgba(255,255,255,.14) !important; color:#fff !important; }
#pm-equipamentos-app .pm-eq-faixa { display:flex !important; flex-wrap:wrap !important; gap:16px !important;
  align-items:center !important; justify-content:space-between !important;
  padding:18px 22px !important; margin:8px 0 18px !important;
  border:1px solid var(--mapos-border,#e5e7eb) !important; border-radius:18px !important;
  background:linear-gradient(115deg,#0f766e 0%,#1d4ed8 55%,#6d28d9 110%) !important; color:#fff !important; }
#pm-equipamentos-app .pm-eq-faixa .pm-eq-title { color:#fff !important; }
#pm-equipamentos-app .pm-eq-faixa .pm-eq-sub { color:rgba(255,255,255,.94) !important; }
#pm-equipamentos-app .pm-eq-header { display:flex !important; flex-wrap:wrap !important; gap:16px !important;
  justify-content:space-between !important; align-items:flex-end !important; margin:8px 0 18px !important; }
#pm-equipamentos-app .pm-eq-title { display:block !important; margin:0 !important; font-size:30px !important;
  font-weight:700 !important; line-height:1.15 !important; }
#pm-equipamentos-app .pm-eq-sub { display:block !important; margin:6px 0 0 !important; font-size:15px !important;
  line-height:1.5 !important; color:var(--pm-muted) !important; }
#pm-equipamentos-app .pm-eq-muted { font-size:14px !important; line-height:1.5 !important; color:var(--pm-muted) !important; }
#pm-equipamentos-app .pm-eq-badge { display:inline-flex !important; align-items:center !important;
  padding:3px 10px !important; margin:0 !important; border-radius:9999px !important;
  font-size:11px !important; font-weight:700 !important; line-height:1.4 !important; }
#pm-equipamentos-app .pm-eq-alert { display:block !important; padding:14px 16px !important; margin:0 0 16px !important;
  border:1px solid var(--mapos-border,#e5e7eb) !important; border-radius:12px !important;
  font-size:15px !important; line-height:1.5 !important; }
#pm-equipamentos-app .pm-eq-alert-ok { background:var(--pm-success-soft) !important; color:var(--pm-success-ink) !important; }
#pm-equipamentos-app .pm-eq-alert-warn { background:var(--pm-warning-soft,#f6e3bf) !important; color:var(--pm-warning-ink,#8a5207) !important; }
#pm-equipamentos-app .pm-eq-alert-err { background:var(--pm-danger-soft) !important; color:var(--pm-danger-ink) !important; }
#pm-equipamentos-app .pm-info-rodape { display:block !important; margin:18px 0 0 !important; padding:0 !important;
  text-align:right !important; font-size:11px !important; }
/* Botao de ajuda: reserva propria (o pm_ajuda.css do Core pode nao carregar). */
#pm-equipamentos-app .pm-ajuda-btn { display:inline-flex !important; align-items:center !important; justify-content:center !important;
  width:34px !important; height:34px !important; min-height:34px !important; margin:0 0 0 8px !important;
  padding:0 !important; border:1px solid var(--mapos-border,#e5e7eb) !important; border-radius:999px !important;
  background:var(--pm-card) !important; color:var(--pm-text) !important; font:inherit !important;
  font-weight:700 !important; cursor:pointer !important; vertical-align:middle !important; }
#pm-equipamentos-app .pm-eq-tabs { display:flex !important; flex-wrap:wrap !important; gap:8px !important;
  margin:0 0 20px !important; padding:0 !important; }
#pm-equipamentos-app .pm-eq-tab { display:inline-flex !important; align-items:center !important; margin:0 !important;
  padding:9px 16px !important; min-height:42px !important;
  border:1.5px solid var(--pm-input-border) !important; border-radius:9999px !important;
  background:var(--pm-card) !important; color:var(--pm-muted) !important;
  font-size:15px !important; font-weight:500 !important; line-height:1.3 !important; text-decoration:none !important; }
#pm-equipamentos-app .pm-eq-tab.active { background:var(--pm-primary-tint) !important; color:var(--pm-text) !important;
  font-weight:700 !important; border-color:var(--mapos-border,#e5e7eb) !important;
  box-shadow:inset 0 -3px 0 var(--mapos-primary,#F37338) !important; }
/* Cards/secoes: moldura na cor primaria do tema (botoes do tema). */
#pm-equipamentos-app .pm-eq-card { display:block !important; margin:0 0 20px !important; padding:22px !important;
  border:1px solid var(--mapos-border,#e5e7eb) !important; border-radius:16px !important;
  background:var(--pm-card) !important; color:var(--pm-text) !important; min-width:0 !important; }
#pm-equipamentos-app .pm-eq-card h3 { display:flex !important; flex-wrap:wrap !important; align-items:center !important; gap:10px !important; margin:0 0 16px !important; font-size:20px !important; font-weight:700 !important; line-height:1.25 !important; }
#pm-equipamentos-app .pm-eq-item, #pm-equipamentos-app .pm-eq-kpi, #pm-equipamentos-app .pm-eq-resultados, #pm-equipamentos-app .pm-eq-defeito, #pm-equipamentos-app .pm-eq-modal { border:1px solid var(--mapos-border,#e5e7eb) !important;
  border-radius:14px !important; background:var(--pm-card) !important; min-width:0 !important; }
#pm-equipamentos-app fieldset { display:block !important; margin:0 !important; padding:16px !important;
  border:1px solid var(--mapos-border,#e5e7eb) !important; border-radius:14px !important;
  background:var(--pm-card) !important; min-width:0 !important; }
#pm-equipamentos-app legend { display:block !important; margin:0 !important; padding:0 8px !important;
  font-size:16px !important; font-weight:700 !important; line-height:1.4 !important; color:var(--pm-text) !important; }
#pm-equipamentos-app .pm-eq-grid, #pm-equipamentos-app .pm-eq-form, #pm-equipamentos-app .pm-eq-filtros, #pm-equipamentos-app .pm-eq-lista, #pm-equipamentos-app .pm-eq-dados, #pm-equipamentos-app .pm-eq-acoes-grandes, #pm-equipamentos-app .pm-eq-kpis { display:grid !important; gap:14px !important; min-width:0 !important; }
#pm-equipamentos-app .pm-eq-actions { display:flex !important; flex-wrap:wrap !important; gap:10px !important; align-items:center !important; min-width:0 !important; }
#pm-equipamentos-app label.pm-eq-check, #pm-equipamentos-app label.pm-eq-radio, #pm-equipamentos-app label.pm-eq-radio-card,
#pm-equipamentos-app label.pm-eq-venda-card, #pm-equipamentos-app label.pm-eq-selecionar { display:flex !important; gap:10px !important;
  align-items:center !important; margin:0 !important; }
#pm-equipamentos-app table { width:100% !important; border-collapse:collapse !important; }
#pm-equipamentos-app th, #pm-equipamentos-app td { padding:10px 8px !important; margin:0 !important;
  border-bottom:1px solid var(--pm-border) !important; text-align:left !important;
  font-size:15px !important; line-height:1.45 !important; vertical-align:top !important; }
#pm-equipamentos-app img, #pm-equipamentos-app video, #pm-equipamentos-app canvas, #pm-equipamentos-app svg { max-width:100% !important; }
#pm-equipamentos-app .pm-eq-actions-margem-topo { margin-top:16px !important; }
#pm-equipamentos-app .pm-eq-actions-margem-topo-lg { margin-top:18px !important; }
#pm-equipamentos-app .pm-eq-actions-margem-baixo { margin-bottom:16px !important; }
#pm-equipamentos-app .pm-eq-muted-sem-margem-topo { margin-top:0 !important; }
#pm-equipamentos-app label.pm-eq-check-fim { align-self:end !important; padding-bottom:12px !important; }
#pm-equipamentos-app .pm-eq-ponto { display:inline-block !important; width:9px !important; height:9px !important;
  border-radius:50% !important; vertical-align:middle !important; margin:0 6px 0 0 !important; padding:0 !important;
  background:#16a34a !important; }
#pm-equipamentos-app .pm-eq-ponto[data-cor="amarelo"] { background:#eab308 !important; }
#pm-equipamentos-app .pm-eq-ponto[data-cor="vermelho"] { background:#dc2626 !important; }
#pm-equipamentos-app .pm-eq-item { display:flex !important; flex-direction:column !important; gap:8px !important;
  margin:0 !important; padding:18px !important; }
#pm-equipamentos-app .pm-eq-item h4 { display:block !important; margin:0 !important; font-size:18px !important; font-weight:700 !important; line-height:1.3 !important; }
#pm-equipamentos-app .pm-eq-kpi { display:block !important; margin:0 !important; padding:18px !important; }
#pm-equipamentos-app .pm-eq-kpi strong { display:block !important; margin:0 !important; font-size:32px !important; font-weight:800 !important; line-height:1.1 !important; }
#pm-equipamentos-app .pm-eq-resultados { display:block !important; margin:8px 0 0 !important; padding:0 !important; overflow:hidden !important; }
#pm-equipamentos-app .pm-eq-resultado { display:block !important; width:100% !important; margin:0 !important;
  padding:12px 14px !important; border:0 !important; border-bottom:1px solid var(--pm-border) !important;
  border-radius:0 !important; background:transparent !important; color:var(--pm-text) !important;
  font:inherit !important; font-size:15px !important; line-height:1.45 !important; text-align:left !important;
  cursor:pointer !important; appearance:none !important; -webkit-appearance:none !important; }
#pm-equipamentos-app .pm-eq-resultado small { display:block !important; margin:2px 0 0 !important; color:var(--pm-muted) !important; font-size:13px !important; }
#pm-equipamentos-app .pm-eq-dado small { display:block !important; margin:0 0 3px !important; color:var(--pm-muted) !important;
  font-size:12px !important; font-weight:700 !important; text-transform:uppercase !important; }
#pm-equipamentos-app .pm-eq-dado span { display:block !important; font-size:16px !important; font-weight:600 !important; line-height:1.45 !important; }
#pm-equipamentos-app .pm-eq-vazio { display:block !important; margin:0 !important; padding:36px 16px !important;
  text-align:center !important; color:var(--pm-muted) !important; font-size:16px !important; }
#pm-equipamentos-app .pm-eq-defeito { display:block !important; margin:0 !important; padding:10px 12px !important;
  background:var(--pm-subtle) !important; font-size:14px !important; line-height:1.5 !important; }
#pm-equipamentos-app .pm-eq-modal-overlay { position:fixed !important; inset:0 !important; z-index:1050 !important;
  display:flex !important; align-items:flex-start !important; justify-content:center !important;
  margin:0 !important; padding:24px 12px !important; overflow-y:auto !important; background:rgba(15,10,30,.62) !important; }
#pm-equipamentos-app .pm-eq-modal { width:100% !important; max-width:760px !important; margin:0 !important; }
#pm-equipamentos-app .pm-eq-btn-sm { padding:8px 13px !important; font-size:13px !important; min-height:40px !important; }
#pm-equipamentos-app .pm-eq-timeline { display:block !important; margin:0 !important; padding:0 0 0 22px !important; list-style:none !important; }
#pm-equipamentos-app .pm-eq-timeline li { display:block !important; margin:0 !important; padding:0 0 18px !important; }
@media (max-width:820px) {
  #pm-equipamentos-app .pm-eq-filtros { grid-template-columns:1fr 1fr !important; }
  #pm-equipamentos-app .pm-eq-lista { grid-template-columns:1fr !important; }
  #pm-equipamentos-app .pm-eq-faixa { padding:16px !important; }
}
@media (max-width:480px) {
  #pm-equipamentos-app .pm-eq-filtros { grid-template-columns:1fr !important; }
}
@media (max-width:720px) {
  #pm-equipamentos-app .pm-eq-title { font-size:24px !important; }
  #pm-equipamentos-app .pm-eq-card { padding:16px !important; border-radius:14px !important; }
  #pm-equipamentos-app .pm-eq-tabs { flex-wrap:nowrap !important; overflow-x:auto !important; padding-bottom:4px !important; }
  #pm-equipamentos-app .pm-eq-tab { white-space:nowrap !important; flex:0 0 auto !important; }
  #pm-equipamentos-app .pm-eq-actions .pm-eq-btn { flex:1 1 auto !important; }
}
#pm-equipamentos-app [hidden] { display:none !important; }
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
  #pm-equipamentos-app { max-width:100% !important; overflow-x:clip !important; }
  #pm-equipamentos-app table { max-width:100% !important; }
  #pm-equipamentos-app td, #pm-equipamentos-app th { overflow-wrap:anywhere !important; }
  @media (max-width:640px) {
    #pm-equipamentos-app table { font-size:13px !important; }
    #pm-equipamentos-app td, #pm-equipamentos-app th { padding:6px 6px !important; }
    #pm-equipamentos-app h2 { font-size:22px !important; }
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
<script defer src="<?= site_url('equipamentos/asset_js') ?>"></script>
<script defer src="<?= base_url('assets/js/pm_equipamentos.js?v=1016') ?>"></script>
<div id="pm-equipamentos-app" data-pagina="lista" data-pm-tutorial-tela="equipamentos" data-pm-tutorial-url="<?= site_url('tutorial') ?>"
     data-csrf-name="<?= $h($csrfName) ?>" data-csrf-hash="<?= $h($csrfHash) ?>"
     data-url-listar="<?= site_url('equipamentos/ajax_listar') ?>"
     data-url-detalhe="<?= site_url('equipamentos/detalhe') ?>"
     data-url-detalhe-ajax="<?= site_url('equipamentos/ajax_detalhe') ?>"
     data-url-criar="<?= site_url('equipamentos/ajax_criar') ?>"
     data-url-atualizar="<?= site_url('equipamentos/ajax_atualizar') ?>"
     data-url-associar-os="<?= site_url('equipamentos/ajax_associar_os') ?>"
     data-url-criar-os="<?= site_url('equipamentos/ajax_criar_os') ?>"
     data-url-criar-venda="<?= site_url('equipamentos/ajax_criar_venda') ?>"
     data-url-associar-venda="<?= site_url('equipamentos/ajax_associar_venda') ?>"
     data-url-clientes="<?= site_url('equipamentos/ajax_clientes') ?>"
     data-url-os="<?= site_url('equipamentos/ajax_os') ?>"
     data-url-vendas="<?= site_url('equipamentos/ajax_vendas') ?>"
     data-url-relatorios="<?= site_url('equipamentos/ajax_relatorios') ?>"
     data-url-config="<?= site_url('equipamentos/ajax_config') ?>"
     data-url-foto-adicionar="<?= site_url('equipamentos/ajax_foto_adicionar') ?>"
     data-url-foto-excluir="<?= site_url('equipamentos/ajax_foto_excluir') ?>"
     data-url-checklist="<?= site_url('equipamentos/ajax_checklist_salvar') ?>"
     data-url-inativar="<?= site_url('equipamentos/ajax_inativar') ?>"
     data-url-duplicar="<?= site_url('equipamentos/ajax_duplicar') ?>"
     data-url-excluir="<?= site_url('equipamentos/ajax_excluir') ?>"
     data-url-exportar="<?= site_url('equipamentos/ajax_exportar') ?>"
     data-url-etiqueta="<?= site_url('etiquetas/imprimir') ?>">
  <script type="application/json" id="pm-equipamentos-dados" nonce="<?= function_exists('segurancaNonceAtual') ? e(segurancaNonceAtual()) : '' ?>"><?= $dadosJson ?></script>

  <div class="pm-eq-header pm-eq-faixa">
    <div>
      <h2 class="pm-eq-title">Equipamentos <?php if (!empty($pmAjuda) && (!empty($pmAjuda['objetivo']) || !empty($pmAjuda['secoes']))): ?><button type="button" class="pm-ajuda-btn" data-pm-ajuda data-pm-ajuda-json="<?= htmlspecialchars(json_encode($pmAjuda, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), ENT_QUOTES, 'UTF-8') ?>" title="Ajuda — como funciona Equipamentos" aria-label="Ajuda — como funciona Equipamentos">?</button><?php endif; ?></h2>
    </div>
    <div class="pm-eq-actions">
      <a class="pm-eq-btn" href="<?= site_url('equipamentos') ?>">Equipamentos</a>
      <?php if (empty($relatoriosCentralizadosOcultar)): ?><a class="pm-eq-btn" href="<?= site_url('equipamentos/relatorios') ?>">Relatórios</a><?php endif; ?>
    </div>
  </div>

  <nav class="pm-eq-tabs" aria-label="Equipamentos">
      <a class="pm-eq-tab active" href="<?= site_url('equipamentos') ?>">Equipamentos</a>
      <?php if (empty($relatoriosCentralizadosOcultar)): ?><a class="pm-eq-tab" href="<?= site_url('equipamentos/relatorios') ?>">Relatórios</a><?php endif; ?>
      <a class="pm-eq-tab" href="<?= site_url('equipamentos/admin') ?>">Administração</a>
  </nav>

  <?php if (!empty($erroPainel)): ?><div class="pm-eq-alert pm-eq-alert-err"><?= $h($erroPainel) ?></div><?php endif; ?>
  <div class="pm-eq-alert" id="pm-eq-feedback" hidden></div>

  <section class="pm-eq-card pm-eq-card-azul">
    <h3>Buscar e filtrar</h3>
    <div class="pm-eq-filtros">
      <div class="pm-eq-busca-wrap">
        <label for="pm-eq-busca">Busca (nome, marca, modelo, IMEI, série, cliente…)</label>
        <input id="pm-eq-busca" data-pm-tour="eqp-busca" type="search" autocomplete="off" placeholder="Digite para buscar…" />
      </div>
      <div>
        <label for="pm-eq-filtro-status">Status</label>
        <select id="pm-eq-filtro-status"><option value="">Todos os status</option></select>
      </div>
      <div>
        <label for="pm-eq-filtro-proprietario">Proprietário</label>
        <select id="pm-eq-filtro-proprietario">
          <option value="">Empresa e clientes</option>
          <option value="empresa">Empresa (estoque)</option>
          <option value="cliente">Cliente</option>
        </select>
      </div>
      <div>
        <label for="pm-eq-filtro-tipo">Tipo</label>
        <select id="pm-eq-filtro-tipo"><option value="">Todos os tipos</option></select>
      </div>
      <button type="button" class="pm-eq-btn pm-eq-btn-azul" id="pm-eq-btn-buscar">Buscar</button>
    </div>
    <div class="pm-eq-actions pm-eq-actions-margem-topo">
      <button type="button" class="pm-eq-btn pm-eq-btn-verde" id="pm-eq-btn-novo" data-pm-tour="eqp-novo">+ Novo equipamento</button>
      <button type="button" class="pm-eq-btn" id="pm-eq-btn-exportar-csv">Exportar CSV</button>
      <button type="button" class="pm-eq-btn" id="pm-eq-btn-exportar-xls">Exportar XLS</button>
      <span class="pm-eq-muted" id="pm-eq-lista-info"></span>
    </div>
  </section>

  <div class="pm-eq-lista" id="pm-eq-lista" data-pm-tour="eqp-lista">
    <div class="pm-eq-vazio">Carregando equipamentos…</div>
  </div>

  <!-- Modal genérico (novo/editar equipamento, criar/associar OS e venda) -->
  <div class="pm-eq-modal-overlay" id="pm-eq-modal" hidden>
    <div class="pm-eq-modal" role="dialog" aria-modal="true" aria-labelledby="pm-eq-modal-titulo">
      <h3 id="pm-eq-modal-titulo">—</h3>
      <div class="pm-eq-alert pm-eq-alert-err" id="pm-eq-modal-erro" hidden></div>
      <div id="pm-eq-modal-corpo"></div>
    </div>
  </div>

  <?php if (!empty($pmInfo)): ?>
  <div class="pm-info-rodape">
    <?= !empty($pmInfo['conectado']) ? 'Integração extra via Painel Master' : 'Sem conexão com o Painel · Integração extra via Painel Master' ?>
    · Painel v<?= $h($pmInfo['painel_versao'] ?? '—') ?> · Equipamentos v<?= $h($pmInfo['modulo_versao']) ?>
  · © <?= date('Y') ?> Edgar Meireles · <a href="https://github.com/ICCodeLib/-Map-OS---Painel-Extra" target="_blank" rel="noopener">GitHub</a>
  </div>
  <?php endif; ?>
</div>
