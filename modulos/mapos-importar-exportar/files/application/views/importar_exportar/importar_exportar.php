<?php
defined('BASEPATH') or exit('No direct script access allowed');
$csrfName = $this->security->get_csrf_token_name();
$csrfHash = $this->security->get_csrf_hash();
$h = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
$pagina = ($pagina ?? 'exportar') === 'importar' ? 'importar' : 'exportar';
$dadosJson = json_encode(['config' => $config ?? [], 'historico' => $historico ?? [], 'usuario' => $usuario ?? [], 'pagina' => $pagina], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP);
?>
<link rel="stylesheet" href="<?= base_url('assets/css/pm_importar_exportar.css?v=118') ?>" />
<style nonce="<?= function_exists('segurancaNonceAtual') ? e(segurancaNonceAtual()) : '' ?>">
/* PAINEL Master — Módulo Importar / Exportar v1.0.1
 * CSS embutido nas views com nonce CSP + este arquivo externo idêntico
 * (assets/css/pm_importar_exportar.css, ?v=118). Tema claro/escuro via
 * variáveis --mapos-* da base, sempre com fallback; cores de ação e de
 * status são fixas e legíveis nos dois temas. Escopo:
 * #pm-importar-exportar-app (o wrapper de toda view tem esse id).
 * Responsivo PC + celular.
 */
#pm-importar-exportar-app {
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
html.dark #pm-importar-exportar-app, body.dark #pm-importar-exportar-app, body.dark-mode #pm-importar-exportar-app {
  --pm-card:var(--mapos-surface,#150f23); --pm-subtle:var(--mapos-surface-subtle,#1b1430);
  --pm-border:var(--mapos-border,#362d59); --pm-text:var(--mapos-text,#ffffff);
  --pm-muted:var(--mapos-muted,rgba(255,255,255,.72)); --pm-input-bg:var(--mapos-field,#1f1633);
  --pm-input-border:var(--mapos-input,#756d8a);
  --pm-primary-tint:var(--mapos-primary-tint,#391f26); --pm-primary-strong:var(--mapos-primary-strong,#F37338);
}
#pm-importar-exportar-app *, #pm-importar-exportar-app *::before, #pm-importar-exportar-app *::after { box-sizing:border-box; }

/* ---------- Cabeçalho / faixa ---------- */
#pm-importar-exportar-app .pm-ie-header { display:flex; flex-wrap:wrap; gap:16px; justify-content:space-between; align-items:flex-end; margin:8px 0 18px; }
#pm-importar-exportar-app .pm-ie-faixa { align-items:center; padding:18px 22px; border-radius:18px; color:#fff;
  background:linear-gradient(115deg,#0f766e 0%,#1d4ed8 55%,#6d28d9 110%);
  box-shadow:0 10px 28px rgba(20,60,140,.32); }
#pm-importar-exportar-app .pm-ie-title { font-size:30px; font-weight:700; line-height:1.15; margin:0; }
#pm-importar-exportar-app .pm-ie-sub { color:var(--pm-muted); font-size:15px; line-height:1.5; margin:6px 0 0; }
#pm-importar-exportar-app .pm-ie-faixa .pm-ie-sub { color:rgba(255,255,255,.94); }
#pm-importar-exportar-app .pm-ie-faixa .pm-ie-btn { border-color:rgba(255,255,255,.55); color:#fff; background:rgba(255,255,255,.12); }
#pm-importar-exportar-app .pm-ie-faixa .pm-ie-btn:hover { background:rgba(255,255,255,.26); }

/* ---------- Abas/pills ---------- */
#pm-importar-exportar-app .pm-ie-tabs { display:flex; flex-wrap:wrap; gap:8px; margin:0 0 20px; }
#pm-importar-exportar-app .pm-ie-tab { padding:9px 16px; border:1px solid var(--pm-border); border-radius:9999px;
  color:var(--pm-muted); font-size:15px; font-weight:500; text-decoration:none; background:var(--pm-card); }
#pm-importar-exportar-app .pm-ie-tab:hover { background:var(--pm-subtle); color:var(--pm-text); }
#pm-importar-exportar-app .pm-ie-tab.active { background:var(--pm-primary-tint); color:var(--pm-text); font-weight:600;
  border-color:var(--mapos-border,#e5e7eb); box-shadow:inset 0 -3px 0 var(--pm-primary); }

/* ---------- Cards, botões, selos, alertas ---------- */
#pm-importar-exportar-app .pm-ie-card { background:var(--pm-card); border:1px solid var(--pm-border); border-radius:18px;
  padding:22px; margin:0 0 20px; box-shadow:0 3px 14px rgba(31,22,51,.07); }
#pm-importar-exportar-app .pm-ie-card h3 { font-size:20px; font-weight:700; margin:0 0 16px; display:flex; align-items:center; gap:10px; flex-wrap:wrap; }
#pm-importar-exportar-app .pm-ie-card-azul { border-top:6px solid var(--pm-azul); }
#pm-importar-exportar-app .pm-ie-card-verde { border-top:6px solid var(--pm-verde); }
#pm-importar-exportar-app .pm-ie-card-laranja { border-top:6px solid var(--pm-laranja); }
#pm-importar-exportar-app .pm-ie-card-violeta { border-top:6px solid var(--pm-violeta); }
#pm-importar-exportar-app .pm-ie-card-teal { border-top:6px solid var(--pm-teal); }
#pm-importar-exportar-app .pm-ie-card-rosa { border-top:6px solid var(--pm-rosa); }
#pm-importar-exportar-app .pm-ie-actions { display:flex; flex-wrap:wrap; gap:10px; align-items:center; }
#pm-importar-exportar-app .pm-ie-btn { display:inline-flex; align-items:center; justify-content:center; gap:8px; padding:12px 18px;
  border:1px solid var(--pm-input-border); border-radius:12px; background:transparent; color:var(--pm-text);
  font:inherit; font-size:14px; font-weight:600; letter-spacing:.2px; text-transform:uppercase;
  cursor:pointer; text-decoration:none; line-height:1.14; }
#pm-importar-exportar-app .pm-ie-btn:hover { background:var(--pm-subtle); }
#pm-importar-exportar-app .pm-ie-btn:disabled { opacity:.45; cursor:not-allowed; }
#pm-importar-exportar-app .pm-ie-btn-primary { background:var(--pm-primary); border-color:var(--pm-primary); color:var(--pm-on-primary); font-weight:800; }
#pm-importar-exportar-app .pm-ie-btn-primary:hover { background:var(--pm-primary-hover); }
#pm-importar-exportar-app .pm-ie-btn-verde { background:linear-gradient(160deg,#22c55e,var(--pm-verde) 60%,#15803d); border-color:#15803d; color:#fff; font-weight:800; }
#pm-importar-exportar-app .pm-ie-btn-azul { background:linear-gradient(160deg,#0ea5e9,var(--pm-azul-claro) 60%,#075985); border-color:#075985; color:#fff; font-weight:700; }
#pm-importar-exportar-app .pm-ie-btn-violeta { background:linear-gradient(160deg,#8b5cf6,var(--pm-violeta) 60%,#5b21b6); border-color:#5b21b6; color:#fff; font-weight:700; }
#pm-importar-exportar-app .pm-ie-btn-verde:hover, #pm-importar-exportar-app .pm-ie-btn-azul:hover,
#pm-importar-exportar-app .pm-ie-btn-violeta:hover { filter:brightness(1.08); }
#pm-importar-exportar-app .pm-ie-btn-sm { padding:8px 13px; font-size:13px; }
#pm-importar-exportar-app .pm-ie-badge { display:inline-flex; align-items:center; font-size:11px; font-weight:700; letter-spacing:.25px;
  text-transform:uppercase; border-radius:9999px; padding:3px 10px; vertical-align:middle;
  background:var(--pm-neutral-soft); color:var(--pm-neutral-ink); }
#pm-importar-exportar-app .pm-ie-badge-os { background:var(--pm-info-soft); color:var(--pm-info-ink); }
#pm-importar-exportar-app .pm-ie-badge-venda { background:#ddd6fe; color:#5b21b6; }
#pm-importar-exportar-app .pm-ie-badge-exportacao { background:var(--pm-info-soft); color:var(--pm-info-ink); }
#pm-importar-exportar-app .pm-ie-badge-importacao { background:var(--pm-success-soft); color:var(--pm-success-ink); }
#pm-importar-exportar-app .pm-ie-badge-recusado { background:var(--pm-danger-soft); color:var(--pm-danger-ink); }
#pm-importar-exportar-app .pm-ie-muted { color:var(--pm-muted); font-size:14px; line-height:1.5; }
#pm-importar-exportar-app .pm-ie-alert { border-radius:12px; padding:14px 16px; margin:0 0 16px; font-size:15px; font-weight:600; white-space:pre-wrap; }
#pm-importar-exportar-app .pm-ie-alert-ok { background:var(--pm-success-soft); color:var(--pm-success-ink); }
#pm-importar-exportar-app .pm-ie-alert-warn { background:var(--pm-warning-soft); color:var(--pm-warning-ink); }
#pm-importar-exportar-app .pm-ie-alert-err { background:var(--pm-danger-soft); color:var(--pm-danger-ink); }
#pm-importar-exportar-app .pm-info-rodape { margin-top:18px; text-align:right; font-size:11px; opacity:.55; }

/* ---------- Formulários ---------- */
#pm-importar-exportar-app label { display:block; font-size:15px; font-weight:500; margin:0 0 6px; }
#pm-importar-exportar-app input, #pm-importar-exportar-app select, #pm-importar-exportar-app textarea { width:100%; padding:11px 13px;
  border:1px solid var(--pm-input-border); border-radius:10px; background:var(--pm-input-bg); color:var(--pm-text);
  font:inherit; font-size:16px; min-width:0; }
#pm-importar-exportar-app input:focus, #pm-importar-exportar-app select:focus, #pm-importar-exportar-app textarea:focus {
  outline:3px solid var(--pm-ring); outline-offset:0; border-color:var(--pm-ring); }
#pm-importar-exportar-app input::placeholder { color:var(--pm-muted); }
#pm-importar-exportar-app .pm-ie-grid { display:grid; grid-template-columns:repeat(auto-fit,minmax(min(220px,100%),1fr)); gap:16px; }
#pm-importar-exportar-app .pm-ie-filtros { display:grid; grid-template-columns:180px 1fr auto; gap:14px; align-items:end; }
#pm-importar-exportar-app .pm-ie-check { display:flex; gap:10px; align-items:center; font-weight:500; }
#pm-importar-exportar-app .pm-ie-check input { width:20px; height:20px; accent-color:var(--pm-primary); flex:0 0 auto; }

/* ---------- Lista de registros / histórico ---------- */
#pm-importar-exportar-app .pm-ie-lista { display:grid; gap:12px; }
#pm-importar-exportar-app .pm-ie-item { display:flex; flex-wrap:wrap; gap:12px; justify-content:space-between; align-items:center;
  background:var(--pm-card); border:1px solid var(--pm-border); border-radius:14px; padding:16px 18px; }
#pm-importar-exportar-app .pm-ie-item-titulo { font-size:17px; font-weight:700; margin:0 0 4px; }
#pm-importar-exportar-app .pm-ie-vazio { background:var(--pm-subtle); border:1px dashed var(--pm-border);
  border-radius:14px; padding:26px; text-align:center; color:var(--pm-muted); font-size:15px; }

/* ---------- Importar: arquivo + prévia de/para ---------- */
#pm-importar-exportar-app .pm-ie-arquivo { border:2px dashed var(--pm-input-border); border-radius:14px;
  padding:22px; background:var(--pm-subtle); text-align:center; }
#pm-importar-exportar-app .pm-ie-arquivo input[type="file"] { border:0; background:transparent; padding:8px 0; }
#pm-importar-exportar-app .pm-ie-depara { display:grid; gap:12px; margin:14px 0; }
#pm-importar-exportar-app .pm-ie-depara-item { border:1px solid var(--pm-border); border-radius:14px;
  padding:16px 18px; background:var(--pm-card); }
#pm-importar-exportar-app .pm-ie-depara-item h4 { margin:0 0 6px; font-size:16px; font-weight:700; }
#pm-importar-exportar-app .pm-ie-depara-opcoes { display:grid; gap:8px; margin-top:10px; }
#pm-importar-exportar-app .pm-ie-radio { display:flex; gap:10px; align-items:flex-start; font-weight:500;
  border:1px solid var(--pm-border); border-radius:10px; padding:10px 12px; cursor:pointer; margin:0; }
#pm-importar-exportar-app .pm-ie-radio input { width:20px; height:20px; accent-color:var(--pm-primary); flex:0 0 auto; margin-top:1px; }
#pm-importar-exportar-app .pm-ie-radio:has(input:checked) { border-color:var(--mapos-border,#e5e7eb); background:var(--pm-primary-tint); }
#pm-importar-exportar-app .pm-ie-historico { white-space:pre-wrap; word-break:break-word; background:var(--pm-subtle);
  border:1px solid var(--pm-border); border-radius:12px; padding:16px; font-size:13.5px; line-height:1.55;
  max-height:420px; overflow:auto; font-family:ui-monospace,SFMono-Regular,Menlo,Consolas,monospace; }
#pm-importar-exportar-app details.pm-ie-detalhes summary { cursor:pointer; font-weight:600; padding:8px 0; }

/* ---------- Relatórios ---------- */
#pm-importar-exportar-app .pm-ie-kpis { display:grid; grid-template-columns:repeat(auto-fit,minmax(min(180px,100%),1fr)); gap:14px; margin:0 0 20px; }
#pm-importar-exportar-app .pm-ie-kpi { background:var(--pm-card); border:1px solid var(--pm-border);
  border-radius:16px; padding:18px; }
#pm-importar-exportar-app .pm-ie-kpi-valor { font-size:28px; font-weight:800; line-height:1.1; }
#pm-importar-exportar-app .pm-ie-kpi-rotulo { color:var(--pm-muted); font-size:13px; text-transform:uppercase;
  letter-spacing:.4px; font-weight:700; margin-top:6px; }
#pm-importar-exportar-app .pm-ie-tabela-wrap { overflow-x:auto; }
#pm-importar-exportar-app table.pm-ie-tabela { width:100%; border-collapse:collapse; font-size:14.5px; }
#pm-importar-exportar-app table.pm-ie-tabela th, #pm-importar-exportar-app table.pm-ie-tabela td {
  text-align:left; padding:10px 12px; border-bottom:1px solid var(--pm-border); vertical-align:top; }
#pm-importar-exportar-app table.pm-ie-tabela th { color:var(--pm-muted); font-size:12.5px;
  text-transform:uppercase; letter-spacing:.4px; }


/* ---------- v1.1.0: seleção múltipla, apagar pós-exportação, idêntico ---------- */
#pm-importar-exportar-app .pm-ie-badge-pedido { background:var(--pm-warning-soft); color:var(--pm-warning-ink); }
#pm-importar-exportar-app .pm-ie-badge-exportado_e_excluido { background:var(--pm-danger-soft); color:var(--pm-danger-ink); }
#pm-importar-exportar-app .pm-ie-badge-identico { background:var(--pm-success-soft); color:var(--pm-success-ink); }
#pm-importar-exportar-app .pm-ie-item-selecionado { border-color:var(--mapos-border,#e5e7eb); background:var(--pm-primary-tint); }
#pm-importar-exportar-app .pm-ie-selecionar { display:flex; gap:10px; align-items:flex-start; cursor:pointer; }
#pm-importar-exportar-app .pm-ie-selecionar input { width:22px; height:22px; accent-color:var(--pm-primary); flex:0 0 auto; margin-top:2px; }
#pm-importar-exportar-app .pm-ie-lote-resumo { border:1px solid var(--pm-border); border-radius:14px;
  padding:16px 18px; background:var(--pm-subtle); margin-top:16px; display:grid; gap:10px; }
#pm-importar-exportar-app .pm-ie-btn-perigo { background:linear-gradient(160deg,#ef4444,var(--pm-vermelho) 60%,#991b1b);
  border-color:#991b1b; color:#fff; font-weight:800; }
#pm-importar-exportar-app .pm-ie-btn-perigo:hover { filter:brightness(1.08); }
#pm-importar-exportar-app .pm-ie-apagar { border:2px solid var(--pm-vermelho); border-radius:14px;
  padding:18px; margin-top:16px; background:var(--pm-danger-soft); display:grid; gap:12px; }
#pm-importar-exportar-app .pm-ie-modal-fundo { position:fixed; inset:0; z-index:9999;
  background:rgba(15,10,30,.62); display:flex; align-items:center; justify-content:center; padding:16px; }
#pm-importar-exportar-app .pm-ie-modal { background:var(--pm-card); color:var(--pm-text);
  border-radius:18px; padding:24px; max-width:560px; width:100%; max-height:90dvh; overflow:auto;
  box-shadow:0 24px 60px rgba(0,0,0,.4); display:grid; gap:14px; }
#pm-importar-exportar-app .pm-ie-modal h3 { margin:0; font-size:20px; }
#pm-importar-exportar-app .pm-ie-objeto { border:1px solid var(--pm-border); border-radius:14px;
  padding:14px 16px; background:var(--pm-card); display:grid; gap:6px; }

/* ---------- Celular ---------- */
@media (max-width: 720px) {
  #pm-importar-exportar-app { padding:4px 2px 32px; }
  #pm-importar-exportar-app .pm-ie-title { font-size:24px; }
  #pm-importar-exportar-app .pm-ie-card { padding:16px; border-radius:14px; }
  #pm-importar-exportar-app .pm-ie-filtros { grid-template-columns:1fr; }
  #pm-importar-exportar-app .pm-ie-actions .pm-ie-btn { flex:1 1 auto; }
  #pm-importar-exportar-app .pm-ie-item { align-items:flex-start; flex-direction:column; }
  #pm-importar-exportar-app .pm-ie-item .pm-ie-btn { width:100%; }
}

/* Correções de exibição (Edgar): nada sai do card — quebra de palavra,
   min-width:0 em grade/flex, tabela rola dentro do card, botões
   alinhados e foco visível p/ teclado. */
#pm-importar-exportar-app { overflow-x:clip; }
#pm-importar-exportar-app *, #pm-importar-exportar-app *::before, #pm-importar-exportar-app *::after { min-width:0; }
#pm-importar-exportar-app h1, #pm-importar-exportar-app h2, #pm-importar-exportar-app h3, #pm-importar-exportar-app h4, #pm-importar-exportar-app p, #pm-importar-exportar-app li, #pm-importar-exportar-app td, #pm-importar-exportar-app th,
#pm-importar-exportar-app label, #pm-importar-exportar-app a, #pm-importar-exportar-app span, #pm-importar-exportar-app strong, #pm-importar-exportar-app div { overflow-wrap:anywhere; }
#pm-importar-exportar-app img, #pm-importar-exportar-app video, #pm-importar-exportar-app canvas, #pm-importar-exportar-app svg { max-width:100%; }
#pm-importar-exportar-app table { max-width:100%; }
#pm-importar-exportar-app [class*="table-wrap"], #pm-importar-exportar-app [class*="tabela-wrap"] { overflow-x:auto; -webkit-overflow-scrolling:touch; max-width:100%; }
#pm-importar-exportar-app input, #pm-importar-exportar-app select, #pm-importar-exportar-app textarea { max-width:100%; }
#pm-importar-exportar-app button, #pm-importar-exportar-app a[class*="btn"] { max-width:100%; white-space:normal; text-align:center; }
#pm-importar-exportar-app :focus-visible { outline:3px solid var(--pm-ring,var(--mapos-ring,#3B82F6)); outline-offset:2px; }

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
#pm-importar-exportar-app, #pm-importar-exportar-app *, #pm-importar-exportar-app *::before, #pm-importar-exportar-app *::after { box-sizing:border-box !important; }
#pm-importar-exportar-app { min-width:0 !important; overflow-x:clip !important; }
#pm-importar-exportar-app label { display:block !important; margin:0 0 6px !important;
  font-size:15px !important; font-weight:500 !important; line-height:1.4 !important; }
#pm-importar-exportar-app input:not([type="checkbox"]):not([type="radio"]):not([type="hidden"]):not([type="range"]),
#pm-importar-exportar-app select, #pm-importar-exportar-app textarea { display:block !important; width:100% !important; min-width:0 !important;
  max-width:100% !important; margin:0 !important; padding:11px 13px !important;
  border:1.5px solid var(--pm-input-border) !important; border-radius:10px !important;
  background:var(--pm-input-bg) !important; color:var(--pm-text) !important;
  font:inherit !important; font-size:16px !important; line-height:1.4 !important;
  appearance:auto !important; -webkit-appearance:auto !important; }
#pm-importar-exportar-app textarea { min-height:76px !important; }
#pm-importar-exportar-app input[type="checkbox"], #pm-importar-exportar-app input[type="radio"] { display:inline-block !important;
  width:20px !important; height:20px !important; min-width:20px !important; margin:0 !important;
  padding:0 !important; accent-color:var(--mapos-primary,#F37338) !important;
  appearance:auto !important; -webkit-appearance:auto !important; flex:0 0 auto !important; }
#pm-importar-exportar-app .pm-ie-btn { display:inline-flex !important; align-items:center !important;
  justify-content:center !important; gap:7px !important; width:auto !important; max-width:100% !important;
  margin:0 !important; padding:12px 18px !important; min-height:44px !important;
  border:1.5px solid var(--pm-input-border) !important; border-radius:12px !important;
  background:var(--pm-card) !important; color:var(--pm-text) !important;
  font:inherit !important; font-size:14px !important; font-weight:600 !important; line-height:1.2 !important;
  text-decoration:none !important; text-align:center !important; cursor:pointer !important;
  appearance:none !important; -webkit-appearance:none !important; }
#pm-importar-exportar-app .pm-ie-btn-primary { background:var(--mapos-primary,#F37338) !important; border-color:var(--mapos-primary,#F37338) !important; color:var(--pm-on-primary) !important; font-weight:800 !important; }
#pm-importar-exportar-app .pm-ie-btn-verde { background:linear-gradient(160deg,#22c55e,#16a34a 60%,#15803d) !important; border-color:#15803d !important; color:#fff !important; font-weight:800 !important; }
#pm-importar-exportar-app .pm-ie-btn-azul { background:linear-gradient(160deg,#0ea5e9,#0284c7 60%,#075985) !important; border-color:#075985 !important; color:#fff !important; font-weight:700 !important; }
#pm-importar-exportar-app .pm-ie-btn-violeta { background:linear-gradient(160deg,#8b5cf6,#7c3aed 60%,#5b21b6) !important; border-color:#5b21b6 !important; color:#fff !important; font-weight:700 !important; }
#pm-importar-exportar-app .pm-ie-btn-perigo { background:linear-gradient(160deg,#ef4444,#dc2626 60%,#991b1b) !important; border-color:#991b1b !important; color:#fff !important; font-weight:800 !important; }
#pm-importar-exportar-app .pm-ie-faixa .pm-ie-btn { border-color:rgba(255,255,255,.65) !important;
  background:rgba(255,255,255,.14) !important; color:#fff !important; }
#pm-importar-exportar-app .pm-ie-faixa { display:flex !important; flex-wrap:wrap !important; gap:16px !important;
  align-items:center !important; justify-content:space-between !important;
  padding:18px 22px !important; margin:8px 0 18px !important;
  border:1px solid var(--mapos-border,#e5e7eb) !important; border-radius:18px !important;
  background:linear-gradient(115deg,#0f766e 0%,#1d4ed8 55%,#6d28d9 110%) !important; color:#fff !important; }
#pm-importar-exportar-app .pm-ie-faixa .pm-ie-title { color:#fff !important; }
#pm-importar-exportar-app .pm-ie-faixa .pm-ie-sub { color:rgba(255,255,255,.94) !important; }
#pm-importar-exportar-app .pm-ie-header { display:flex !important; flex-wrap:wrap !important; gap:16px !important;
  justify-content:space-between !important; align-items:flex-end !important; margin:8px 0 18px !important; }
#pm-importar-exportar-app .pm-ie-title { display:block !important; margin:0 !important; font-size:30px !important;
  font-weight:700 !important; line-height:1.15 !important; }
#pm-importar-exportar-app .pm-ie-sub { display:block !important; margin:6px 0 0 !important; font-size:15px !important;
  line-height:1.5 !important; color:var(--pm-muted) !important; }
#pm-importar-exportar-app .pm-ie-muted { font-size:14px !important; line-height:1.5 !important; color:var(--pm-muted) !important; }
#pm-importar-exportar-app .pm-ie-badge { display:inline-flex !important; align-items:center !important;
  padding:3px 10px !important; margin:0 !important; border-radius:9999px !important;
  font-size:11px !important; font-weight:700 !important; line-height:1.4 !important; }
#pm-importar-exportar-app .pm-ie-alert { display:block !important; padding:14px 16px !important; margin:0 0 16px !important;
  border:1px solid var(--mapos-border,#e5e7eb) !important; border-radius:12px !important;
  font-size:15px !important; line-height:1.5 !important; }
#pm-importar-exportar-app .pm-ie-alert-ok { background:var(--pm-success-soft) !important; color:var(--pm-success-ink) !important; }
#pm-importar-exportar-app .pm-ie-alert-warn { background:var(--pm-warning-soft,#f6e3bf) !important; color:var(--pm-warning-ink,#8a5207) !important; }
#pm-importar-exportar-app .pm-ie-alert-err { background:var(--pm-danger-soft) !important; color:var(--pm-danger-ink) !important; }
#pm-importar-exportar-app .pm-info-rodape { display:block !important; margin:18px 0 0 !important; padding:0 !important;
  text-align:right !important; font-size:11px !important; }
/* Botao de ajuda: reserva propria (o pm_ajuda.css do Core pode nao carregar). */
#pm-importar-exportar-app .pm-ajuda-btn { display:inline-flex !important; align-items:center !important; justify-content:center !important;
  width:34px !important; height:34px !important; min-height:34px !important; margin:0 0 0 8px !important;
  padding:0 !important; border:1px solid var(--mapos-border,#e5e7eb) !important; border-radius:999px !important;
  background:var(--pm-card) !important; color:var(--pm-text) !important; font:inherit !important;
  font-weight:700 !important; cursor:pointer !important; vertical-align:middle !important; }
#pm-importar-exportar-app .pm-ie-tabs { display:flex !important; flex-wrap:wrap !important; gap:8px !important;
  margin:0 0 20px !important; padding:0 !important; }
#pm-importar-exportar-app .pm-ie-tab { display:inline-flex !important; align-items:center !important; margin:0 !important;
  padding:9px 16px !important; min-height:42px !important;
  border:1.5px solid var(--pm-input-border) !important; border-radius:9999px !important;
  background:var(--pm-card) !important; color:var(--pm-muted) !important;
  font-size:15px !important; font-weight:500 !important; line-height:1.3 !important; text-decoration:none !important; }
#pm-importar-exportar-app .pm-ie-tab.active { background:var(--pm-primary-tint) !important; color:var(--pm-text) !important;
  font-weight:700 !important; border-color:var(--mapos-border,#e5e7eb) !important;
  box-shadow:inset 0 -3px 0 var(--mapos-primary,#F37338) !important; }
/* Cards/secoes: moldura na cor primaria do tema (botoes do tema). */
#pm-importar-exportar-app .pm-ie-card { display:block !important; margin:0 0 20px !important; padding:22px !important;
  border:1px solid var(--mapos-border,#e5e7eb) !important; border-radius:16px !important;
  background:var(--pm-card) !important; color:var(--pm-text) !important; min-width:0 !important; }
#pm-importar-exportar-app .pm-ie-card h3 { display:flex !important; flex-wrap:wrap !important; align-items:center !important; gap:10px !important; margin:0 0 16px !important; font-size:20px !important; font-weight:700 !important; line-height:1.25 !important; }
#pm-importar-exportar-app .pm-ie-item, #pm-importar-exportar-app .pm-ie-depara-item, #pm-importar-exportar-app .pm-ie-objeto, #pm-importar-exportar-app .pm-ie-kpi, #pm-importar-exportar-app .pm-ie-lote-resumo, #pm-importar-exportar-app .pm-ie-modal { border:1px solid var(--mapos-border,#e5e7eb) !important;
  border-radius:14px !important; background:var(--pm-card) !important; min-width:0 !important; }
#pm-importar-exportar-app fieldset { display:block !important; margin:0 !important; padding:16px !important;
  border:1px solid var(--mapos-border,#e5e7eb) !important; border-radius:14px !important;
  background:var(--pm-card) !important; min-width:0 !important; }
#pm-importar-exportar-app legend { display:block !important; margin:0 !important; padding:0 8px !important;
  font-size:16px !important; font-weight:700 !important; line-height:1.4 !important; color:var(--pm-text) !important; }
#pm-importar-exportar-app .pm-ie-grid, #pm-importar-exportar-app .pm-ie-filtros, #pm-importar-exportar-app .pm-ie-lista, #pm-importar-exportar-app .pm-ie-depara, #pm-importar-exportar-app .pm-ie-depara-opcoes, #pm-importar-exportar-app .pm-ie-kpis { display:grid !important; gap:14px !important; min-width:0 !important; }
#pm-importar-exportar-app .pm-ie-actions { display:flex !important; flex-wrap:wrap !important; gap:10px !important; align-items:center !important; min-width:0 !important; }
#pm-importar-exportar-app label.pm-ie-check, #pm-importar-exportar-app label.pm-ie-radio, #pm-importar-exportar-app label.pm-ie-radio-card,
#pm-importar-exportar-app label.pm-ie-venda-card, #pm-importar-exportar-app label.pm-ie-selecionar { display:flex !important; gap:10px !important;
  align-items:center !important; margin:0 !important; }
#pm-importar-exportar-app table { width:100% !important; border-collapse:collapse !important; }
#pm-importar-exportar-app th, #pm-importar-exportar-app td { padding:10px 8px !important; margin:0 !important;
  border-bottom:1px solid var(--pm-border) !important; text-align:left !important;
  font-size:15px !important; line-height:1.45 !important; vertical-align:top !important; }
#pm-importar-exportar-app img, #pm-importar-exportar-app video, #pm-importar-exportar-app canvas, #pm-importar-exportar-app svg { max-width:100% !important; }
#pm-importar-exportar-app .pm-ie-margem-topo { margin-top:12px !important; }
#pm-importar-exportar-app .pm-ie-margem-topo-md { margin-top:14px !important; }
#pm-importar-exportar-app .pm-ie-margem-topo-lg { margin-top:16px !important; }
#pm-importar-exportar-app .pm-ie-bloco { display:block !important; }
#pm-importar-exportar-app .pm-ie-item { display:flex !important; flex-wrap:wrap !important; gap:12px !important;
  justify-content:space-between !important; align-items:center !important; margin:0 !important; padding:16px 18px !important; }
#pm-importar-exportar-app .pm-ie-item-titulo { display:block !important; margin:0 0 4px !important;
  font-size:17px !important; font-weight:700 !important; line-height:1.35 !important; }
#pm-importar-exportar-app .pm-ie-depara-item, #pm-importar-exportar-app .pm-ie-objeto {
  display:grid !important; gap:8px !important; margin:0 !important; padding:16px 18px !important; }
#pm-importar-exportar-app .pm-ie-kpi { display:block !important; margin:0 !important; padding:18px !important; }
#pm-importar-exportar-app .pm-ie-kpi-valor { display:block !important; margin:0 !important;
  font-size:28px !important; font-weight:800 !important; line-height:1.1 !important; }
#pm-importar-exportar-app .pm-ie-kpi-rotulo { display:block !important; margin:6px 0 0 !important;
  color:var(--pm-muted) !important; font-size:13px !important; font-weight:700 !important; text-transform:uppercase !important; }
#pm-importar-exportar-app .pm-ie-vazio { display:block !important; margin:0 !important; padding:26px !important;
  border:1px dashed var(--mapos-border,#e5e7eb) !important; border-radius:14px !important;
  background:var(--pm-subtle) !important; text-align:center !important; color:var(--pm-muted) !important; font-size:15px !important; }
#pm-importar-exportar-app .pm-ie-arquivo { display:block !important; margin:0 !important; padding:22px !important;
  border:1px dashed var(--mapos-border,#e5e7eb) !important; border-radius:14px !important;
  background:var(--pm-subtle) !important; text-align:center !important; }
#pm-importar-exportar-app .pm-ie-arquivo input[type="file"] { width:100% !important; margin:0 !important;
  padding:10px !important; border:0 !important; background:transparent !important; }
#pm-importar-exportar-app .pm-ie-radio { display:flex !important; gap:10px !important; align-items:flex-start !important;
  margin:0 !important; padding:10px 12px !important; border:1px solid var(--mapos-border,#e5e7eb) !important;
  border-radius:10px !important; background:var(--pm-card) !important; cursor:pointer !important; }
#pm-importar-exportar-app .pm-ie-lote-resumo { display:grid !important; gap:10px !important;
  margin:16px 0 0 !important; padding:16px 18px !important; background:var(--pm-subtle) !important; }
#pm-importar-exportar-app .pm-ie-apagar { display:grid !important; gap:12px !important;
  margin:16px 0 0 !important; padding:18px !important;
  border:2px solid var(--pm-vermelho,#dc2626) !important; border-radius:14px !important;
  background:var(--pm-danger-soft) !important; }
#pm-importar-exportar-app .pm-ie-historico { display:block !important; margin:0 !important; padding:16px !important;
  border:1px solid var(--mapos-border,#e5e7eb) !important; border-radius:12px !important;
  background:var(--pm-subtle) !important; font-size:13.5px !important; line-height:1.55 !important;
  max-height:420px !important; overflow:auto !important; white-space:pre-wrap !important; }
#pm-importar-exportar-app details.pm-ie-detalhes { display:block !important; margin:0 !important; padding:0 !important; }
#pm-importar-exportar-app details.pm-ie-detalhes summary { display:list-item !important; margin:0 !important;
  padding:8px 0 !important; font-weight:600 !important; cursor:pointer !important; }
#pm-importar-exportar-app .pm-ie-modal-fundo { position:fixed !important; inset:0 !important; z-index:9999 !important;
  display:flex !important; align-items:center !important; justify-content:center !important;
  margin:0 !important; padding:16px !important; background:rgba(15,10,30,.62) !important; }
#pm-importar-exportar-app .pm-ie-modal { display:grid !important; gap:14px !important;
  width:100% !important; max-width:560px !important; max-height:90dvh !important; overflow:auto !important; margin:0 !important; }
#pm-importar-exportar-app .pm-ie-btn-sm { padding:8px 13px !important; font-size:13px !important; min-height:40px !important; }
@media (max-width:720px) {
  #pm-importar-exportar-app .pm-ie-filtros { grid-template-columns:1fr !important; }
  #pm-importar-exportar-app .pm-ie-item { flex-direction:column !important; align-items:flex-start !important; }
  #pm-importar-exportar-app .pm-ie-faixa { padding:16px !important; }
}
@media (max-width:720px) {
  #pm-importar-exportar-app .pm-ie-title { font-size:24px !important; }
  #pm-importar-exportar-app .pm-ie-card { padding:16px !important; border-radius:14px !important; }
  #pm-importar-exportar-app .pm-ie-tabs { flex-wrap:nowrap !important; overflow-x:auto !important; padding-bottom:4px !important; }
  #pm-importar-exportar-app .pm-ie-tab { white-space:nowrap !important; flex:0 0 auto !important; }
  #pm-importar-exportar-app .pm-ie-actions .pm-ie-btn { flex:1 1 auto !important; }
}
#pm-importar-exportar-app [hidden] { display:none !important; }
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
  #pm-importar-exportar-app { max-width:100% !important; overflow-x:clip !important; }
  #pm-importar-exportar-app table { max-width:100% !important; }
  #pm-importar-exportar-app td, #pm-importar-exportar-app th { overflow-wrap:anywhere !important; }
  @media (max-width:640px) {
    #pm-importar-exportar-app table { font-size:13px !important; }
    #pm-importar-exportar-app td, #pm-importar-exportar-app th { padding:6px 6px !important; }
    #pm-importar-exportar-app h2 { font-size:22px !important; }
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
<script defer src="<?= site_url('importar_exportar/asset_js') ?>"></script>
<script defer src="<?= base_url('assets/js/pm_importar_exportar.js?v=118') ?>"></script>
<div id="pm-importar-exportar-app" data-pagina="<?= $h($pagina) ?>" data-pm-tutorial-tela="<?= $pagina === 'importar' ? 'importar-pacote' : 'importar-exportar' ?>" data-pm-tutorial-url="<?= site_url('tutorial') ?>"
     data-csrf-name="<?= $h($csrfName) ?>" data-csrf-hash="<?= $h($csrfHash) ?>"
     data-url-buscar="<?= site_url('importar_exportar/ajax_buscar') ?>"
     data-url-exportar="<?= site_url('importar_exportar/ajax_exportar') ?>"
     data-url-excluir="<?= site_url('importar_exportar/ajax_excluir') ?>"
     data-url-previa="<?= site_url('importar_exportar/ajax_previa') ?>"
     data-url-importar="<?= site_url('importar_exportar/ajax_importar') ?>"
     data-url-historico="<?= site_url('importar_exportar/ajax_historico') ?>"
     data-url-relatorios="<?= site_url('importar_exportar/ajax_relatorios') ?>"
     data-url-desfazer="<?= site_url('importar_exportar/ajax_desfazer') ?>"
     data-url-pacote-baixar="<?= site_url('importar_exportar/ajax_pacote_baixar') ?>"
     data-pode-exportar="<?= !empty($permissoes['exportar']) || empty($permissoes) ? '1' : '0' ?>"
     data-pode-importar="<?= !empty($permissoes['importar']) || empty($permissoes) ? '1' : '0' ?>"
     data-pode-apagar="<?= !empty($permissoes['apagar']) ? '1' : '0' ?>">
  <script type="application/json" id="pm-importar-exportar-dados" nonce="<?= function_exists('segurancaNonceAtual') ? e(segurancaNonceAtual()) : '' ?>"><?= $dadosJson ?></script>

  <div class="pm-ie-header pm-ie-faixa">
    <div>
      <h2 class="pm-ie-title"><?= $pagina === 'importar' ? 'Importar pacote .edg' : 'Exportar para .edg' ?> <?php if (!empty($pmAjuda) && (!empty($pmAjuda['objetivo']) || !empty($pmAjuda['secoes']))): ?><button type="button" class="pm-ajuda-btn" data-pm-ajuda data-pm-ajuda-json="<?= htmlspecialchars(json_encode($pmAjuda, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), ENT_QUOTES, 'UTF-8') ?>" title="Ajuda — como funciona Importar / Exportar" aria-label="Ajuda — como funciona Importar / Exportar">?</button><?php endif; ?></h2>
    </div>
    <div class="pm-ie-actions">
      <?php if (!empty($permissoes['exportar']) || empty($permissoes)): ?><a class="pm-ie-btn" href="<?= site_url('importar_exportar/exportar') ?>">Exportar</a><?php endif; ?>
      <?php if (!empty($permissoes['importar']) || empty($permissoes)): ?><a class="pm-ie-btn" href="<?= site_url('importar_exportar/importar') ?>">Importar</a><?php endif; ?>
      <?php if (empty($relatoriosCentralizadosOcultar)): ?><a class="pm-ie-btn" href="<?= site_url('importar_exportar/relatorios') ?>">Relatórios</a><?php endif; ?>
    </div>
  </div>

  <nav class="pm-ie-tabs" aria-label="Importar / Exportar">
      <?php if (!empty($permissoes['exportar']) || empty($permissoes)): ?><a class="pm-ie-tab<?= $pagina === 'exportar' ? ' active' : '' ?>" href="<?= site_url('importar_exportar/exportar') ?>">Exportar</a><?php endif; ?>
      <?php if (!empty($permissoes['importar']) || empty($permissoes)): ?><a class="pm-ie-tab<?= $pagina === 'importar' ? ' active' : '' ?>" href="<?= site_url('importar_exportar/importar') ?>">Importar</a><?php endif; ?>
      <?php if (empty($relatoriosCentralizadosOcultar)): ?><a class="pm-ie-tab" href="<?= site_url('importar_exportar/relatorios') ?>">Relatórios</a><?php endif; ?>
  </nav>

  <?php if (!empty($erroPainel)): ?><div class="pm-ie-alert pm-ie-alert-err"><?= $h($erroPainel) ?></div><?php endif; ?>
  <div class="pm-ie-alert" id="pm-ie-feedback" hidden></div>

  <?php if ($pagina === 'exportar'): ?>
  <section class="pm-ie-card pm-ie-card-verde">
    <h3>Exportar OS, venda ou pedido (.edg)</h3>
    <div class="pm-ie-filtros">
      <div>
        <label for="pm-ie-tipo">Tipo</label>
        <select id="pm-ie-tipo">
          <option value="os">Ordem de serviço</option>
          <option value="venda">Venda</option>
          <option value="pedido">Pedido</option>
        </select>
      </div>
      <div data-pm-tour="ie-busca">
        <label for="pm-ie-busca">Busca (número/código, cliente ou documento)</label>
        <input id="pm-ie-busca" type="search" autocomplete="off" placeholder="Digite para buscar…" />
      </div>
      <div>
        <label for="pm-ie-status">Status (opcional)</label>
        <input id="pm-ie-status" type="search" autocomplete="off" placeholder="Ex.: Aberto" />
      </div>
      <button type="button" class="pm-ie-btn pm-ie-btn-azul" id="pm-ie-btn-buscar">Buscar</button>
    </div>
    <div class="pm-ie-actions pm-ie-margem-topo">
      <button type="button" class="pm-ie-btn pm-ie-btn-sm" id="pm-ie-btn-marcar-todos">Marcar todos da lista</button>
      <button type="button" class="pm-ie-btn pm-ie-btn-sm" id="pm-ie-btn-limpar-selecao">Limpar seleção</button>
    </div>
    <div class="pm-ie-lista pm-ie-margem-topo-md" id="pm-ie-resultados" data-pm-tour="ie-resultados">
      <div class="pm-ie-vazio">Carregando registros…</div>
    </div>
    <div class="pm-ie-lote-resumo" id="pm-ie-lote-resumo" hidden>
      <strong id="pm-ie-lote-titulo">Nenhum objeto selecionado</strong>
      <div class="pm-ie-muted" id="pm-ie-lote-detalhe"></div>
      <div class="pm-ie-filtros" data-pm-tour="ie-exportar-opcoes">
        <div>
          <label for="pm-ie-senha">Senha do pacote (opcional, mín. 6)</label>
          <input id="pm-ie-senha" type="password" autocomplete="new-password" placeholder="Sem senha = pacote aberto" />
        </div>
        <div>
          <label for="pm-ie-senha-confirma">Confirmar senha</label>
          <input id="pm-ie-senha-confirma" type="password" autocomplete="new-password" />
        </div>
        <div>
          <label for="pm-ie-validade">Validade (dias, 0 = sem expiração)</label>
          <input id="pm-ie-validade" type="number" min="0" max="3650" value="<?= (int)($config['validade_padrao_dias'] ?? 0) ?>" />
        </div>
      </div>
      <div class="pm-ie-actions">
        <button type="button" class="pm-ie-btn pm-ie-btn-verde" id="pm-ie-btn-exportar-lote">Exportar selecionados (.edg)</button>
        <button type="button" class="pm-ie-btn" id="pm-ie-btn-exportar-cancelar" hidden>Cancelar</button>
      </div>
      <div class="pm-ie-muted" id="pm-ie-exportar-progresso" hidden>Gerando pacote no Painel…</div>
    </div>
    <div id="pm-ie-pos-exportacao"></div>
  </section>
  <?php endif; ?>

  <?php if ($pagina === 'importar'): ?>
  <section class="pm-ie-card pm-ie-card-violeta">
    <h3>Importar pacote .edg</h3>
    <div class="pm-ie-arquivo" data-pm-tour="ie-arquivo">
      <label for="pm-ie-arquivo">Arquivo .edg</label>
      <input id="pm-ie-arquivo" type="file" accept=".edg,application/octet-stream,application/zip" />
      <div class="pm-ie-muted" id="pm-ie-arquivo-info"></div>
    </div>
    <div class="pm-ie-filtros">
      <div>
        <label for="pm-ie-senha-importar">Senha do pacote (se protegido)</label>
        <input id="pm-ie-senha-importar" type="password" autocomplete="off" placeholder="Só se o pacote tiver senha" />
      </div>
    </div>
    <div class="pm-ie-actions pm-ie-margem-topo-lg">
      <button type="button" class="pm-ie-btn pm-ie-btn-violeta" id="pm-ie-btn-previa" data-pm-tour="ie-previa-btn">Ver prévia e de/para</button>
    </div>
    <div id="pm-ie-importar-progresso" hidden>
      <div class="pm-ie-muted" id="pm-ie-progresso-texto"></div>
      <progress id="pm-ie-progresso-barra" max="100" value="0"></progress>
      <button type="button" class="pm-ie-btn" id="pm-ie-btn-cancelar-importacao">Cancelar (para nos próximos)</button>
    </div>
  </section>

  <div id="pm-ie-previa"></div>
  <?php endif; ?>

  <section class="pm-ie-card pm-ie-card-azul">
    <h3>Pacotes recentes nesta base</h3>
    <div class="pm-ie-lista" id="pm-ie-historico" data-pm-tour="ie-historico">
      <div class="pm-ie-vazio">Carregando histórico…</div>
    </div>
  </section>

  <?php if (!empty($pmInfo)): ?>
  <div class="pm-info-rodape">
    <?= !empty($pmInfo['conectado']) ? 'Integração extra via Painel Master' : 'Sem conexão com o Painel · Integração extra via Painel Master' ?>
    · Painel v<?= $h($pmInfo['painel_versao'] ?? '—') ?> · Importar / Exportar v<?= $h($pmInfo['modulo_versao']) ?>
  · © <?= date('Y') ?> Edgar Meireles · <a href="https://github.com/ICCodeLib/-Map-OS---Painel-Extra" target="_blank" rel="noopener">GitHub</a>
  </div>
  <?php endif; ?>
</div>
