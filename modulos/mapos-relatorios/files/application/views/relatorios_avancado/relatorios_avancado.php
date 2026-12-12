<?php
defined('BASEPATH') or exit('No direct script access allowed');
$csrfName = $this->security->get_csrf_token_name();
$csrfHash = $this->security->get_csrf_hash();
$h = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
$dadosJson = json_encode(['catalogo' => $catalogo ?? [], 'usuario' => $usuario ?? []],
    JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP);
// Relatórios declarados pelos outros módulos instalados/ativos nesta
// base (catalogo.modulos, agregado pelo Painel a partir do "reports"
// de cada manifesto). Card gera o relatório AQUI, pelo renderizador
// comum do Core (centralizado de verdade, sem tela duplicada).
$modulosRel = is_array($catalogo['modulos'] ?? null) ? $catalogo['modulos'] : [];
$modulosRelErro = trim((string)($catalogo['modulos_erro'] ?? ''));
?>
<link rel="stylesheet" href="<?= base_url('assets/css/pm_relatorios.css?v=1110') ?>" />
<style nonce="<?= function_exists('segurancaNonceAtual') ? e(segurancaNonceAtual()) : '' ?>">
/* PAINEL Master — Módulo Relatórios Avançado v1.0.1
 * CSS embutido na view com nonce CSP + este arquivo externo idêntico
 * (assets/css/pm_relatorios.css, ?v=1110). Tema claro/escuro via
 * variáveis --mapos-* da base, sempre com fallback. Escopo:
 * #pm-relatorios-app (o wrapper da view tem esse id).
 * Responsivo PC + celular; CSS de impressão no fim (PDF pelo navegador).
 */
#pm-relatorios-app {
  --pm-primary:var(--mapos-primary,#F37338); --pm-primary-hover:var(--mapos-primary-hover,#f47e48);
  --pm-on-primary:var(--mapos-on-primary,#1f1633); --pm-primary-tint:var(--mapos-primary-tint,#feeee7);
  --pm-card:var(--mapos-surface,#ffffff); --pm-subtle:var(--mapos-surface-subtle,#f6f5f9);
  --pm-border:var(--mapos-border,#e5e7eb); --pm-text:var(--mapos-text,#1f1633);
  --pm-muted:var(--mapos-muted,#5b5470); --pm-input-bg:var(--mapos-field,#ffffff);
  --pm-input-border:var(--mapos-input,#8a849c); --pm-ring:var(--mapos-ring,#3B82F6);
  --pm-danger-ink:var(--mapos-danger-ink,#b31818); --pm-danger-soft:var(--mapos-danger-soft,#f8d2d2);
  --pm-success-ink:var(--mapos-success-ink,#136234); --pm-success-soft:var(--mapos-success-soft,#c9ecd5);
  --pm-warning-ink:var(--mapos-warning-ink,#8a5207); --pm-warning-soft:var(--mapos-warning-soft,#f6e3bf);
  --pm-info-ink:var(--mapos-info-ink,#0a5a86); --pm-info-soft:var(--mapos-info-soft,#cde4f6);
  --pm-barra:#2563eb; --pm-barra2:#0d9488;
  font-family:Rubik,-apple-system,system-ui,'Segoe UI',Helvetica,Arial,sans-serif;
  color:var(--pm-text); max-width:1400px; margin:0 auto; padding:8px 4px 40px; box-sizing:border-box;
}
html.dark #pm-relatorios-app, body.dark #pm-relatorios-app, body.dark-mode #pm-relatorios-app {
  --pm-card:var(--mapos-surface,#150f23); --pm-subtle:var(--mapos-surface-subtle,#1b1430);
  --pm-border:var(--mapos-border,#362d59); --pm-text:var(--mapos-text,#ffffff);
  --pm-muted:var(--mapos-muted,rgba(255,255,255,.72)); --pm-input-bg:var(--mapos-field,#1f1633);
  --pm-input-border:var(--mapos-input,#756d8a); --pm-primary-tint:var(--mapos-primary-tint,#391f26);
}
#pm-relatorios-app *, #pm-relatorios-app *::before, #pm-relatorios-app *::after { box-sizing:border-box; }
#pm-relatorios-app :focus-visible { outline:3px solid var(--pm-ring); outline-offset:2px; }

#pm-relatorios-app .pm-rel-header { display:flex !important; flex-wrap:wrap; gap:16px; justify-content:space-between; align-items:center;
  padding:18px 22px !important; border-radius:18px !important; color:#fff; margin:8px 0 18px !important;
  background:linear-gradient(115deg,#1d4ed8 0%,#0f766e 60%,#15803d 115%) !important;
  box-shadow:0 10px 28px rgba(20,60,140,.32); }
#pm-relatorios-app .pm-rel-title { font-size:30px !important; font-weight:700 !important; line-height:1.15; margin:0 !important; overflow-wrap:anywhere; }
#pm-relatorios-app .pm-rel-sub { color:rgba(255,255,255,.94); font-size:15px; line-height:1.5; margin:6px 0 0; overflow-wrap:anywhere; }

#pm-relatorios-app .pm-rel-tabs { display:flex !important; flex-wrap:wrap; gap:8px; margin:0 0 20px !important; }
#pm-relatorios-app .pm-rel-tab { padding:9px 16px !important; border:1px solid var(--pm-border) !important; border-radius:9999px !important;
  color:var(--pm-muted); font-size:15px; font-weight:500; background:var(--pm-card) !important; cursor:pointer; font:inherit; }
#pm-relatorios-app .pm-rel-tab:hover { background:var(--pm-subtle) !important; color:var(--pm-text); }
#pm-relatorios-app .pm-rel-tab.active { background:var(--pm-primary-tint) !important; color:var(--pm-text); font-weight:600;
  border-color:var(--mapos-border,#e5e7eb) !important; box-shadow:inset 0 -3px 0 var(--pm-primary); }

#pm-relatorios-app .pm-rel-card { background:var(--pm-card) !important; border:1px solid var(--pm-border) !important; border-radius:18px !important;
  padding:22px !important; margin:0 0 20px !important; box-shadow:0 3px 14px rgba(31,22,51,.07); min-width:0; }
#pm-relatorios-app .pm-rel-card h3 { font-size:20px !important; font-weight:700 !important; margin:0 0 6px !important; overflow-wrap:anywhere; }
#pm-relatorios-app .pm-rel-desc { color:var(--pm-muted); font-size:14px; line-height:1.5; margin:0 0 16px; overflow-wrap:anywhere; }
#pm-relatorios-app .pm-rel-fonte { color:var(--pm-muted); font-size:12px; margin:14px 0 0; overflow-wrap:anywhere; }
#pm-relatorios-app .pm-rel-muted { color:var(--pm-muted); font-size:14px; line-height:1.5; }
#pm-relatorios-app .pm-rel-vazio { color:var(--pm-muted); padding:18px; text-align:center; font-size:15px; }

#pm-relatorios-app .pm-rel-filtros { display:grid !important; grid-template-columns:repeat(auto-fit,minmax(min(180px,100%),1fr)); gap:14px; align-items:end; }
#pm-relatorios-app label { display:block !important; font-size:14px !important; font-weight:500 !important; margin:0 0 6px !important; }
#pm-relatorios-app input, #pm-relatorios-app select { width:100% !important; padding:11px 13px !important; min-width:0;
  border:1px solid var(--pm-input-border) !important; border-radius:10px !important; background:var(--pm-input-bg) !important; color:var(--pm-text);
  font:inherit; font-size:16px; }
#pm-relatorios-app input:focus, #pm-relatorios-app select:focus { outline:3px solid var(--pm-ring); outline-offset:0; border-color:var(--pm-ring) !important; }
#pm-relatorios-app .pm-rel-actions { display:flex !important; flex-wrap:wrap; gap:10px; align-items:center; margin-top:16px !important; }
#pm-relatorios-app .pm-rel-btn { display:inline-flex !important; align-items:center; justify-content:center; gap:8px; padding:12px 18px !important;
  border:1px solid var(--pm-input-border) !important; border-radius:12px !important; background:transparent !important; color:var(--pm-text);
  font:inherit; font-size:14px; font-weight:600; letter-spacing:.2px; text-transform:uppercase;
  cursor:pointer; text-decoration:none; line-height:1.14; }
#pm-relatorios-app .pm-rel-btn:hover { background:var(--pm-subtle) !important; }
#pm-relatorios-app .pm-rel-btn:disabled { opacity:.45; cursor:not-allowed; }
#pm-relatorios-app .pm-rel-btn-primary { background:var(--pm-primary) !important; border-color:var(--pm-primary) !important; color:var(--pm-on-primary); font-weight:800; }
#pm-relatorios-app .pm-rel-btn-primary:hover { background:var(--pm-primary-hover) !important; }

#pm-relatorios-app .pm-rel-resumo { display:grid !important; grid-template-columns:repeat(auto-fit,minmax(min(200px,100%),1fr)); gap:14px; margin:0 0 20px !important; }
#pm-relatorios-app .pm-rel-kpi { background:var(--pm-subtle) !important; border:1px solid var(--pm-border) !important; border-radius:14px !important; padding:16px !important; min-width:0; }
#pm-relatorios-app .pm-rel-kpi-label { color:var(--pm-muted); font-size:13px !important; font-weight:600 !important; text-transform:uppercase; letter-spacing:.3px; overflow-wrap:anywhere; }
#pm-relatorios-app .pm-rel-kpi-valor { font-size:26px; font-weight:700; margin-top:6px !important; overflow-wrap:anywhere; }
#pm-relatorios-app .pm-rel-delta { font-size:13px; font-weight:700; margin-top:4px; }
#pm-relatorios-app .pm-rel-delta.sobe { color:var(--pm-success-ink); }
#pm-relatorios-app .pm-rel-delta.desce { color:var(--pm-danger-ink); }

#pm-relatorios-app .pm-rel-grafico { display:grid !important; gap:8px; margin:0 0 20px !important; }
#pm-relatorios-app .pm-rel-barra-linha { display:grid !important; grid-template-columns:minmax(0,220px) 1fr auto; gap:10px; align-items:center; }
#pm-relatorios-app .pm-rel-barra-label { font-size:13px !important; color:var(--pm-muted); overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
#pm-relatorios-app .pm-rel-barra-trilho { background:var(--pm-subtle) !important; border:1px solid var(--pm-border) !important; border-radius:9999px !important; height:18px; overflow:hidden; min-width:0; }
#pm-relatorios-app .pm-rel-barra { height:100%; border-radius:9999px !important; background:linear-gradient(90deg,var(--pm-barra),var(--pm-barra2)) !important; min-width:2px; }
#pm-relatorios-app .pm-rel-barra-valor { font-size:13px; font-weight:600; white-space:nowrap; }

#pm-relatorios-app .pm-rel-tabela-wrap { overflow-x:auto; border:1px solid var(--pm-border) !important; border-radius:14px !important; }
#pm-relatorios-app table { width:100% !important; border-collapse:collapse !important; font-size:14px; }
#pm-relatorios-app th, #pm-relatorios-app td { padding:10px 12px; text-align:left; border-bottom:1px solid var(--pm-border); overflow-wrap:anywhere; }
#pm-relatorios-app th { background:var(--pm-subtle); font-weight:700; white-space:nowrap; }
#pm-relatorios-app td.num, #pm-relatorios-app th.num { text-align:right; white-space:nowrap; }
#pm-relatorios-app tr:last-child td { border-bottom:0; }

#pm-relatorios-app .pm-rel-alert { border-radius:12px !important; padding:14px 16px !important; margin:0 0 16px !important; font-size:15px; font-weight:600; white-space:pre-wrap; overflow-wrap:anywhere; }
#pm-relatorios-app .pm-rel-alert-ok { background:var(--pm-success-soft) !important; color:var(--pm-success-ink); }
#pm-relatorios-app .pm-rel-alert-warn { background:var(--pm-warning-soft) !important; color:var(--pm-warning-ink); }
#pm-relatorios-app .pm-rel-alert-err { background:var(--pm-danger-soft) !important; color:var(--pm-danger-ink); }
#pm-relatorios-app .pm-info-rodape { margin-top:18px; text-align:right; font-size:11px; opacity:.55; overflow-wrap:anywhere; }

/* Relatórios dos outros módulos (área centralizada): seção por módulo
 * com cards que abrem a rota do relatório no próprio módulo. */
#pm-relatorios-app .pm-rel-modulos-titulo { font-size:22px; font-weight:700; margin:26px 0 4px !important; overflow-wrap:anywhere; }
#pm-relatorios-app .pm-rel-modulo { margin:0 0 20px !important; min-width:0; }
#pm-relatorios-app .pm-rel-modulo-nome { font-size:17px; font-weight:700; margin:18px 0 10px !important; overflow-wrap:anywhere; }
#pm-relatorios-app .pm-rel-modulo-versao { color:var(--pm-muted); font-size:13px; font-weight:500; }
#pm-relatorios-app .pm-rel-modulo-grid { display:grid !important; grid-template-columns:repeat(auto-fit,minmax(min(260px,100%),1fr)); gap:14px; }
#pm-relatorios-app .pm-rel-modulo-card { display:block !important; background:var(--pm-card) !important; border:1px solid var(--pm-border) !important;
  border-radius:16px !important; padding:18px !important; color:var(--pm-text); text-decoration:none; min-width:0;
  box-shadow:0 3px 14px rgba(31,22,51,.07); }
#pm-relatorios-app .pm-rel-modulo-card:hover { background:var(--pm-subtle) !important; border-color:var(--mapos-border,#e5e7eb) !important; }
#pm-relatorios-app .pm-rel-origem { display:inline-block; background:var(--pm-primary-tint); color:var(--pm-text);
  border:1px solid var(--mapos-border,#e5e7eb); border-radius:9999px; padding:2px 10px; font-size:12px; font-weight:700;
  margin:0 0 10px; overflow-wrap:anywhere; }
#pm-relatorios-app .pm-rel-modulo-card h4 { font-size:17px; font-weight:700; margin:0 0 6px !important; overflow-wrap:anywhere; }
#pm-relatorios-app .pm-rel-modulo-card p { color:var(--pm-muted); font-size:14px; line-height:1.5; margin:0 !important; overflow-wrap:anywhere; }
#pm-relatorios-app .pm-rel-abrir { display:inline-block; margin-top:12px; font-size:13px; font-weight:700;
  text-transform:uppercase; letter-spacing:.2px; }

@media (max-width:640px) {
  #pm-relatorios-app .pm-rel-title { font-size:24px !important; }
  #pm-relatorios-app .pm-rel-card { padding:16px !important; }
  #pm-relatorios-app .pm-rel-barra-linha { grid-template-columns:minmax(0,110px) 1fr auto; }
  #pm-relatorios-app .pm-rel-btn { flex:1 1 auto; }
}

#pm-relatorios-app tr.pm-rel-clicavel { cursor:pointer; }
#pm-relatorios-app th button { all:unset; cursor:pointer; font:inherit; }
@media (max-width:640px) {
  #pm-relatorios-app .pm-rel-tabela-wrap { overflow:visible; border:0 !important; }
  #pm-relatorios-app table, #pm-relatorios-app tbody,
  #pm-relatorios-app tr, #pm-relatorios-app td { display:block !important; width:100% !important; }
  #pm-relatorios-app thead { display:none !important; }
  #pm-relatorios-app tr { border:1px solid var(--pm-border); border-radius:12px;
    padding:8px 12px; margin:0 0 10px; }
  #pm-relatorios-app td { border-bottom:0 !important; padding:3px 0 !important;
    display:flex !important; justify-content:space-between; gap:12px; }
  #pm-relatorios-app td::before { content:attr(data-label); opacity:.65;
    font-size:12px; text-transform:uppercase; letter-spacing:.3px; }
}
/* Impressão / PDF pelo navegador: só o relatório, sem menu da base,
 * sem filtros/abas/botões. */
@media print {
  body * { visibility:hidden !important; }
  #pm-relatorios-app, #pm-relatorios-app * { visibility:visible !important; }
  #pm-relatorios-app { position:absolute; inset:0 auto auto 0; width:100%; max-width:none; padding:0; color:#000; }
  #pm-relatorios-app .pm-rel-noprint { display:none !important; }
  #pm-relatorios-app .pm-rel-header { background:#fff !important; color:#000; box-shadow:none; border:1px solid #999 !important; }
  #pm-relatorios-app .pm-rel-sub { color:#333; }
  #pm-relatorios-app .pm-rel-card, #pm-relatorios-app .pm-rel-kpi { box-shadow:none; border-color:#999 !important; background:#fff !important; }
  #pm-relatorios-app .pm-rel-tabela-wrap { overflow:visible; }
  #pm-relatorios-app table { font-size:11px; }
  #pm-relatorios-app th { background:#eee !important; }
}
#pm-relatorios-app .pm-rel-extra { margin-top:22px; }

/* Layout do relatório (cabeçalho/rodapé editável só-admin, v1.1.7) */
#pm-relatorios-app .pm-rel-layout-cab, #pm-relatorios-app .pm-rel-layout-rod {
  white-space:pre-line; overflow-wrap:anywhere; line-height:1.45; }
#pm-relatorios-app .pm-rel-layout-cab { margin:0 0 16px !important; padding-bottom:12px !important; font-weight:600; }
#pm-relatorios-app .pm-rel-layout-rod { margin:18px 0 0 !important; padding-top:12px !important; color:var(--pm-muted); }
#pm-relatorios-app .pm-rel-layout-linha-cab { border-bottom:1px solid var(--mapos-border,#e5e7eb) !important; }
#pm-relatorios-app .pm-rel-layout-linha-rod { border-top:1px solid var(--mapos-border,#e5e7eb) !important; }
#pm-relatorios-app .pm-rel-alinha-esquerda { text-align:left; }
#pm-relatorios-app .pm-rel-alinha-centro { text-align:center; }
#pm-relatorios-app .pm-rel-alinha-direita { text-align:right; }
#pm-relatorios-app .pm-rel-logo { display:block; max-height:72px; max-width:min(240px,80%); object-fit:contain; margin:0 0 10px; }
#pm-relatorios-app .pm-rel-logo-centro { margin-left:auto; margin-right:auto; }
#pm-relatorios-app .pm-rel-logo-direita { margin-left:auto; }
#pm-relatorios-app textarea { width:100% !important; padding:11px 13px !important; min-width:0;
  border:1px solid var(--pm-input-border) !important; border-radius:10px !important;
  background:var(--pm-input-bg) !important; color:var(--pm-text); font:inherit; font-size:15px; }
#pm-relatorios-app .pm-rel-editor { border:1px solid var(--mapos-border,#e5e7eb) !important; }
#pm-relatorios-app .pm-rel-editor[hidden] { display:none !important; }
#pm-relatorios-app .pm-rel-chips { display:flex !important; flex-wrap:wrap; gap:6px; margin:6px 0 12px !important; }
#pm-relatorios-app .pm-rel-chip { padding:5px 10px !important; border:1px solid var(--mapos-border,#e5e7eb) !important;
  border-radius:9999px !important; background:var(--pm-primary-tint) !important; color:var(--pm-text);
  font:inherit; font-size:12px; font-weight:600; cursor:pointer; appearance:none !important; }
#pm-relatorios-app .pm-rel-chip-grupo { width:100%; color:var(--pm-muted); font-size:12px; font-weight:700;
  text-transform:uppercase; letter-spacing:.3px; margin-top:6px; }
#pm-relatorios-app .pm-rel-previa { border:1px dashed var(--pm-input-border) !important; border-radius:12px !important;
  padding:14px !important; margin-top:14px !important; background:var(--pm-subtle) !important; min-width:0; }
#pm-relatorios-app .pm-rel-check { display:flex !important; align-items:center; gap:8px; font-weight:500; }
#pm-relatorios-app .pm-rel-check input { width:auto !important; }
@media print {
  @page { margin:16mm 12mm 18mm;
    @bottom-center { content:"Página " counter(page) " de " counter(pages); font-size:11px; color:#555; } }
  #pm-relatorios-app thead { display:table-header-group; }
  #pm-relatorios-app .pm-rel-layout-cab, #pm-relatorios-app .pm-rel-layout-rod { color:#000; }
  #pm-relatorios-app .pm-rel-editor { display:none !important; }
}

@media screen {
  @layer shell {
/* Bordas na cor dos botões do tema + reforço anti-reset da base
     (layout.css :where(.v5-shell) * com !important); regras acima
     também levam !important nas propriedades críticas. */
  #pm-relatorios-app .pm-rel-card, #pm-relatorios-app .pm-rel-kpi,
  #pm-relatorios-app .pm-rel-modulo-card, #pm-relatorios-app .pm-rel-tabela-wrap,
  #pm-relatorios-app .pm-rel-header {
    border:1px solid var(--mapos-border,#e5e7eb) !important; }
  #pm-relatorios-app .pm-rel-card { background:var(--pm-card) !important; padding:22px !important;
    margin:0 0 20px !important; border-radius:18px !important; }
  #pm-relatorios-app .pm-rel-kpi { background:var(--pm-subtle) !important; padding:16px !important; border-radius:14px !important; }
  #pm-relatorios-app .pm-rel-modulo-card { background:var(--pm-card) !important; padding:18px !important; border-radius:16px !important; }
  #pm-relatorios-app label { display:block !important; margin:0 0 6px !important; }
  #pm-relatorios-app textarea { display:block !important; width:100% !important; padding:11px 13px !important;
    border:1px solid var(--pm-input-border) !important; border-radius:10px !important;
    background:var(--pm-input-bg) !important; appearance:auto !important; }
  #pm-relatorios-app .pm-rel-editor { background:var(--pm-card) !important; padding:22px !important;
    margin:0 0 20px !important; border-radius:18px !important; }
  #pm-relatorios-app .pm-rel-chips { display:flex !important; }
  #pm-relatorios-app .pm-rel-check { display:flex !important; }
  #pm-relatorios-app input, #pm-relatorios-app select { display:block !important; width:100% !important;
    padding:11px 13px !important; border:1px solid var(--pm-input-border) !important;
    border-radius:10px !important; background:var(--pm-input-bg) !important; appearance:auto !important; }
  #pm-relatorios-app input[type="checkbox"], #pm-relatorios-app input[type="radio"] {
    display:inline-block !important; width:auto !important; padding:0 !important; }
  #pm-relatorios-app .pm-rel-btn { display:inline-flex !important; padding:12px 18px !important;
    border:1px solid var(--pm-input-border) !important; border-radius:12px !important;
    background:transparent !important; appearance:none !important; }
  #pm-relatorios-app .pm-rel-btn-primary { background:var(--pm-primary) !important; border-color:var(--pm-primary) !important; }
  #pm-relatorios-app .pm-rel-tab { padding:9px 16px !important; border:1px solid var(--pm-border) !important;
    border-radius:9999px !important; background:var(--pm-card) !important; appearance:none !important; }
  #pm-relatorios-app .pm-rel-tab.active { background:var(--pm-primary-tint) !important; border-color:var(--mapos-border,#e5e7eb) !important; }
  #pm-relatorios-app .pm-rel-filtros, #pm-relatorios-app .pm-rel-resumo,
  #pm-relatorios-app .pm-rel-modulo-grid, #pm-relatorios-app .pm-rel-grafico { display:grid !important; }
  #pm-relatorios-app .pm-rel-tabs, #pm-relatorios-app .pm-rel-actions,
  #pm-relatorios-app .pm-rel-header { display:flex !important; }
  #pm-relatorios-app .pm-rel-header { padding:18px 22px !important; border-radius:18px !important; margin:8px 0 18px !important; }
  @media (max-width:640px) {
    #pm-relatorios-app .pm-rel-card { padding:16px !important; }
  }
}
}

/* v1.1.7: reforco anti-reset do que faltava (item 77/102): !important
 * FORA de camada perde para o reset @layer shell da base — titulo,
 * abas, alertas, KPIs, tabela, cards de modulo e rodape sem espacamento. */
@media screen {
@layer shell {
  #pm-relatorios-app { min-width:0 !important; overflow-x:clip !important; }
  #pm-relatorios-app .pm-rel-header { display:flex !important; flex-wrap:wrap !important; gap:16px !important; }
  #pm-relatorios-app .pm-rel-title { display:block !important; margin:0 !important; font-size:30px !important;
    font-weight:700 !important; line-height:1.15 !important; }
  #pm-relatorios-app .pm-rel-sub { display:block !important; margin:6px 0 0 !important; font-size:15px !important; line-height:1.5 !important; }
  #pm-relatorios-app .pm-rel-tabs { display:flex !important; flex-wrap:wrap !important; gap:8px !important; margin:0 0 20px !important; padding:0 !important; }
  #pm-relatorios-app .pm-rel-tab { display:inline-flex !important; align-items:center !important; margin:0 !important; min-height:42px !important; }
  #pm-relatorios-app .pm-rel-card h3 { display:block !important; margin:0 0 6px !important; font-size:20px !important; font-weight:700 !important; }
  #pm-relatorios-app .pm-rel-desc { display:block !important; margin:0 0 16px !important; font-size:14px !important; color:var(--pm-muted) !important; }
  #pm-relatorios-app .pm-rel-fonte { display:block !important; margin:14px 0 0 !important; font-size:12px !important; color:var(--pm-muted) !important; }
  #pm-relatorios-app .pm-rel-muted { font-size:14px !important; color:var(--pm-muted) !important; }
  #pm-relatorios-app .pm-rel-vazio { display:block !important; margin:0 !important; padding:18px !important;
    text-align:center !important; font-size:15px !important; color:var(--pm-muted) !important; }
  #pm-relatorios-app .pm-rel-filtros, #pm-relatorios-app .pm-rel-resumo, #pm-relatorios-app .pm-rel-modulo-grid { gap:14px !important; }
  #pm-relatorios-app .pm-rel-resumo { margin:0 0 20px !important; }
  #pm-relatorios-app .pm-rel-kpi-label { display:block !important; margin:0 !important; font-size:13px !important;
    font-weight:600 !important; color:var(--pm-muted) !important; }
  #pm-relatorios-app .pm-rel-kpi-valor { display:block !important; margin:6px 0 0 !important; font-size:26px !important; font-weight:700 !important; }
  #pm-relatorios-app .pm-rel-grafico { gap:8px !important; margin:0 0 20px !important; }
  #pm-relatorios-app .pm-rel-barra-linha { gap:10px !important; }
  #pm-relatorios-app .pm-rel-actions { display:flex !important; flex-wrap:wrap !important; gap:10px !important; margin:16px 0 0 !important; }
  #pm-relatorios-app .pm-rel-btn { color:var(--pm-text) !important; font-size:14px !important; font-weight:600 !important; margin:0 !important; }
  #pm-relatorios-app .pm-rel-btn-primary { color:var(--pm-on-primary) !important; font-weight:800 !important; }
  #pm-relatorios-app .pm-rel-tabela-wrap { overflow-x:auto !important; margin:0 !important; border-radius:14px !important; }
  #pm-relatorios-app table { width:100% !important; border-collapse:collapse !important; margin:0 !important; }
  #pm-relatorios-app th, #pm-relatorios-app td { padding:10px 12px !important; margin:0 !important;
    border-bottom:1px solid var(--pm-border) !important; text-align:left !important; font-size:14px !important; }
  #pm-relatorios-app th { background:var(--pm-subtle) !important; font-weight:700 !important; }
  #pm-relatorios-app .pm-rel-alert { display:block !important; padding:14px 16px !important; margin:0 0 16px !important;
    border-radius:12px !important; font-size:15px !important; font-weight:600 !important; }
  #pm-relatorios-app .pm-rel-alert-ok { background:var(--pm-success-soft) !important; color:var(--pm-success-ink) !important; }
  #pm-relatorios-app .pm-rel-alert-warn { background:var(--pm-warning-soft) !important; color:var(--pm-warning-ink) !important; }
  #pm-relatorios-app .pm-rel-alert-err { background:var(--pm-danger-soft) !important; color:var(--pm-danger-ink) !important; }
  #pm-relatorios-app .pm-rel-modulos-titulo { display:block !important; margin:26px 0 4px !important; font-size:22px !important; font-weight:700 !important; }
  #pm-relatorios-app .pm-rel-modulo { margin:0 0 20px !important; }
  #pm-relatorios-app .pm-rel-modulo-nome { display:block !important; margin:18px 0 10px !important; font-size:17px !important; font-weight:700 !important; }
  #pm-relatorios-app .pm-rel-modulo-versao { font-size:13px !important; color:var(--pm-muted) !important; }
  #pm-relatorios-app .pm-rel-origem { display:inline-block !important; margin:0 0 10px !important; padding:2px 10px !important;
    border:1px solid var(--mapos-border,#e5e7eb) !important; border-radius:9999px !important;
    background:var(--pm-primary-tint) !important; font-size:12px !important; font-weight:700 !important; }
  #pm-relatorios-app .pm-rel-modulo-card h4 { display:block !important; margin:0 0 6px !important; font-size:17px !important; font-weight:700 !important; }
  #pm-relatorios-app .pm-rel-modulo-card p { display:block !important; margin:0 !important; font-size:14px !important; color:var(--pm-muted) !important; }
  #pm-relatorios-app .pm-rel-abrir { display:inline-block !important; margin:12px 0 0 !important; font-size:13px !important; font-weight:700 !important; }
  #pm-relatorios-app .pm-rel-extra { margin:22px 0 0 !important; }
  #pm-relatorios-app .pm-rel-previa { margin:14px 0 0 !important; padding:14px !important; border-radius:12px !important; }
  #pm-relatorios-app .pm-rel-chips { display:flex !important; flex-wrap:wrap !important; gap:6px !important; margin:6px 0 12px !important; }
  #pm-relatorios-app .pm-info-rodape { display:block !important; margin:18px 0 0 !important; padding:0 !important;
    text-align:right !important; font-size:11px !important; }

  #pm-relatorios-app .pm-rel-js-alerta { display:block !important; padding:14px 16px !important; margin:0 0 16px !important;
    border:1.5px solid var(--pm-danger-ink,#b31818) !important; border-radius:12px !important;
    background:var(--pm-danger-soft,#f8d2d2) !important; color:var(--pm-danger-ink,#b31818) !important;
    font-size:15px !important; font-weight:600 !important; line-height:1.5 !important;
    opacity:0; visibility:hidden; animation:pm-rel-js-alerta 0s linear 5s forwards !important; }
  #pm-relatorios-app .pm-rel-js-alerta[hidden] { display:none !important; }
  @keyframes pm-rel-js-alerta { to { opacity:1; visibility:visible; } }
  #pm-relatorios-app .pm-ajuda-btn { display:inline-flex !important; align-items:center !important; justify-content:center !important;
    width:34px !important; height:34px !important; min-height:34px !important; margin:0 0 0 8px !important;
    padding:0 !important; border:1px solid var(--mapos-border,#e5e7eb) !important; border-radius:999px !important;
    background:var(--pm-card,#fff) !important; color:var(--pm-text,inherit) !important; font:inherit !important;
    font-weight:700 !important; cursor:pointer !important; vertical-align:middle !important; }

  @media (max-width:640px) { #pm-relatorios-app .pm-rel-title { font-size:24px !important; } }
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
  #pm-relatorios-app { max-width:100% !important; overflow-x:clip !important; }
  #pm-relatorios-app table { max-width:100% !important; }
  #pm-relatorios-app td, #pm-relatorios-app th { overflow-wrap:anywhere !important; }
  @media (max-width:640px) {
    #pm-relatorios-app table { font-size:13px !important; }
    #pm-relatorios-app td, #pm-relatorios-app th { padding:6px 6px !important; }
    #pm-relatorios-app h2 { font-size:22px !important; }
  }
}
}
@media print {
  [data-pm-enxuta-oculto="1"] { display:revert !important; }
  .pm-enxuta-mais { display:none !important; }
}
</style>
<link rel="stylesheet" href="<?= base_url('assets/css/pm_ajuda.css') ?>?v=<?= is_file(APPPATH . '../assets/css/pm_ajuda.css') ? (string)filemtime(APPPATH . '../assets/css/pm_ajuda.css') : '1' ?>" />
<link rel="stylesheet" href="<?= base_url('assets/css/pm_relatorios_comum.css') ?>?v=<?= is_file(APPPATH . '../assets/css/pm_relatorios_comum.css') ? (string)filemtime(APPPATH . '../assets/css/pm_relatorios_comum.css') : '1' ?>" />
<script defer src="<?= base_url('assets/js/pm_relatorios_comum.js') ?>?v=<?= is_file(APPPATH . '../assets/js/pm_relatorios_comum.js') ? (string)filemtime(APPPATH . '../assets/js/pm_relatorios_comum.js') : '1' ?>"></script>
<script defer src="<?= base_url('assets/js/pm_ajuda.js') ?>?v=<?= is_file(APPPATH . '../assets/js/pm_ajuda.js') ? (string)filemtime(APPPATH . '../assets/js/pm_ajuda.js') : '1' ?>"></script>
<link rel="stylesheet" href="<?= base_url('assets/css/pm_tutorial.css') ?>?v=<?= is_file(APPPATH . '../assets/css/pm_tutorial.css') ? (string)filemtime(APPPATH . '../assets/css/pm_tutorial.css') : '1' ?>" />
<script defer src="<?= base_url('assets/js/pm_tutorial.js') ?>?v=<?= is_file(APPPATH . '../assets/js/pm_tutorial.js') ? (string)filemtime(APPPATH . '../assets/js/pm_tutorial.js') : '1' ?>"></script>
<script defer src="<?= site_url('relatorios_avancado/asset_js') ?>?v=<?= is_file(APPPATH . '../assets/js/pm_relatorios.js') ? (string)filemtime(APPPATH . '../assets/js/pm_relatorios.js') : '1.0.1' ?>"></script>
<script defer src="<?= base_url('assets/js/pm_relatorios.js?v=1110') ?>"></script>
<div id="pm-relatorios-app" data-pm-tutorial-tela="relatorios" data-pm-tutorial-url="<?= site_url('tutorial') ?>"
     data-csrf-name="<?= $h($csrfName) ?>" data-csrf-hash="<?= $h($csrfHash) ?>"
     data-url-gerar="<?= site_url('relatorios_avancado/ajax_gerar') ?>"
     data-url-csv="<?= site_url('relatorios_avancado/csv') ?>"
     data-url-xls="<?= site_url('relatorios_avancado/xls') ?>"
     data-url-layout="<?= site_url('relatorios_avancado/ajax_layout') ?>"
     data-url-modulo="<?= site_url('relatorios_avancado/ajax_modulo') ?>"
     data-url-exportacao="<?= site_url('relatorios_avancado/ajax_exportacao') ?>"
     data-eh-admin="<?= !empty($ehAdmin) ? '1' : '0' ?>">
  <div class="pm-rel-js-alerta" id="pm-rel-js-alerta">⚠ Os botões desta tela não responderam: o JavaScript do módulo não carregou nesta base. No Painel Master, importe Relatórios v1.0.1 e clique em "Aplicar nas bases marcadas" (não "Só no catálogo"); depois recarregue com Ctrl+F5.</div>
  <script type="application/json" id="pm-relatorios-dados" nonce="<?= function_exists('segurancaNonceAtual') ? e(segurancaNonceAtual()) : '' ?>"><?= $dadosJson ?></script>

  <div class="pm-rel-header">
    <div>
      <h2 class="pm-rel-title">Relatórios Avançado <?php if (!empty($pmAjuda) && (!empty($pmAjuda['objetivo']) || !empty($pmAjuda['secoes']))): ?><button type="button" class="pm-ajuda-btn" data-pm-ajuda data-pm-ajuda-json="<?= htmlspecialchars(json_encode($pmAjuda, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), ENT_QUOTES, 'UTF-8') ?>" title="Ajuda — como funciona Relatórios Avançado" aria-label="Ajuda — como funciona Relatórios Avançado">?</button><?php endif; ?></h2>
    </div>
  </div>

  <?php if (!empty($erroPainel)): ?><div class="pm-rel-alert pm-rel-alert-err"><?= $h($erroPainel) ?></div><?php endif; ?>
  <div class="pm-rel-alert" id="pm-rel-feedback" hidden></div>

  <nav class="pm-rel-tabs pm-rel-noprint" id="pm-rel-tabs" aria-label="Relatórios" data-pm-tour="rel-abas"></nav>

  <section class="pm-rel-card pm-rel-noprint">
    <h3 id="pm-rel-titulo">Relatórios</h3>
    <div class="pm-rel-filtros" id="pm-rel-filtros" data-pm-tour="rel-filtros"></div>
    <div class="pm-rel-actions">
      <button type="button" class="pm-rel-btn pm-rel-btn-primary" id="pm-rel-btn-gerar" data-pm-tour="rel-gerar">Gerar relatório</button>
      <button type="button" class="pm-rel-btn" id="pm-rel-btn-csv">Exportar CSV</button>
      <button type="button" class="pm-rel-btn" id="pm-rel-btn-xls">Exportar XLS</button>
      <?php if (!empty($ehAdmin)): ?><button type="button" class="pm-rel-btn" id="pm-rel-btn-layout">Editar layout</button><?php endif; ?>
      <button type="button" class="pm-rel-btn" id="pm-rel-btn-imprimir">Imprimir / PDF</button>
      <input type="search" id="pm-rel-busca" placeholder="Buscar no resultado" aria-label="Buscar no resultado" />
    </div>
  </section>


  <?php if (!empty($ehAdmin)): ?>
  <section class="pm-rel-card pm-rel-editor pm-rel-noprint" id="pm-rel-editor" hidden aria-label="Editor de layout do relatório">
    <h3>Editor de layout do relatório</h3>
    <div class="pm-rel-filtros">
      <div><label for="pm-rel-layout-cabecalho">Cabeçalho</label>
        <textarea id="pm-rel-layout-cabecalho" rows="4" maxlength="2000"></textarea></div>
      <div><label for="pm-rel-layout-rodape">Rodapé</label>
        <textarea id="pm-rel-layout-rodape" rows="4" maxlength="2000"></textarea></div>
    </div>
    <p class="pm-rel-desc">Campos:</p>
    <div class="pm-rel-chips" id="pm-rel-layout-chips"></div>
    <div class="pm-rel-filtros">
      <div><label for="pm-rel-layout-alinha-cab">Alinhamento do cabeçalho</label>
        <select id="pm-rel-layout-alinha-cab"><option value="esquerda">Esquerda</option><option value="centro">Centro</option><option value="direita">Direita</option></select></div>
      <div><label for="pm-rel-layout-alinha-rod">Alinhamento do rodapé</label>
        <select id="pm-rel-layout-alinha-rod"><option value="esquerda">Esquerda</option><option value="centro">Centro</option><option value="direita">Direita</option></select></div>
      <div><label for="pm-rel-layout-fonte">Tamanho da fonte (px)</label>
        <input type="number" id="pm-rel-layout-fonte" min="9" max="22" step="1"></div>
      <div><label for="pm-rel-layout-logo-pos">Posição do logo</label>
        <select id="pm-rel-layout-logo-pos"><option value="esquerda">Esquerda</option><option value="centro">Centro</option><option value="direita">Direita</option></select></div>
      <div><label class="pm-rel-check"><input type="checkbox" id="pm-rel-layout-logo"> Mostrar logo da empresa</label></div>
      <div><label class="pm-rel-check"><input type="checkbox" id="pm-rel-layout-linha"> Linha separadora na cor do tema</label></div>
    </div>
    <div class="pm-rel-previa" id="pm-rel-layout-previa" aria-label="Prévia do layout"></div>
    <div class="pm-rel-actions">
      <button type="button" class="pm-rel-btn pm-rel-btn-primary" id="pm-rel-layout-salvar">Salvar layout</button>
      <button type="button" class="pm-rel-btn" id="pm-rel-layout-padrao">Restaurar padrão</button>
      <button type="button" class="pm-rel-btn" id="pm-rel-layout-fechar">Fechar editor</button>
    </div>
  </section>
  <?php endif; ?>

  <section class="pm-rel-card" id="pm-rel-resultado-card">
    <div id="pm-rel-resultado" data-pm-tour="rel-resultado"><div class="pm-rel-vazio">Carregando relatórios…</div></div>
  </section>

  <?php if ($modulosRelErro !== ''): ?>
  <div class="pm-rel-alert pm-rel-alert-warn pm-rel-noprint"><?= $h($modulosRelErro) ?></div>
  <?php endif; ?>
  <section class="pm-rel-card" id="pm-rel-modulo-card" hidden>
    <h3 id="pm-rel-modulo-titulo">Relatório do módulo</h3>
    <div id="pm-rel-modulo-resultado"></div>
  </section>

  <?php if ($modulosRel): ?>
  <section class="pm-rel-noprint" aria-label="Relatórios dos módulos">
    <h3 class="pm-rel-modulos-titulo">Relatórios dos módulos</h3>
    <?php foreach ($modulosRel as $grupo): ?>
      <?php $relGrupo = is_array($grupo['relatorios'] ?? null) ? $grupo['relatorios'] : []; ?>
      <?php if (!$relGrupo) continue; ?>
      <div class="pm-rel-modulo">
        <h4 class="pm-rel-modulo-nome"><?= $h($grupo['nome'] ?? $grupo['slug'] ?? 'Módulo') ?><?php if (!empty($grupo['versao'])): ?> <span class="pm-rel-modulo-versao">v<?= $h($grupo['versao']) ?></span><?php endif; ?></h4>
        <div class="pm-rel-modulo-grid">
          <?php foreach ($relGrupo as $rel): ?>
            <?php $urlAbs = trim((string)($rel['url'] ?? '')); ?>
            <?php if ($urlAbs !== '' && preg_match('#^https?://#', $urlAbs)): ?>
            <a class="pm-rel-modulo-card" href="<?= $h($urlAbs) ?>" target="_blank" rel="noopener">
              <span class="pm-rel-origem"><?= $h($rel['modulo_nome'] ?? $grupo['nome'] ?? 'Módulo') ?></span>
              <h4><?= $h($rel['titulo'] ?? 'Relatório') ?></h4>
              <span class="pm-rel-abrir">Abrir relatório →</span>
            </a>
            <?php else: ?>
            <button type="button" class="pm-rel-modulo-card" data-pm-rel-modulo
                    data-slug="<?= $h($rel['modulo_slug'] ?? $grupo['slug'] ?? '') ?>"
                    data-id="<?= $h($rel['id'] ?? '') ?>"
                    data-titulo="<?= $h($rel['titulo'] ?? 'Relatório') ?>"
                    data-descricao="<?= $h($rel['descricao'] ?? '') ?>">
              <span class="pm-rel-origem"><?= $h($rel['modulo_nome'] ?? $grupo['nome'] ?? 'Módulo') ?></span>
              <h4><?= $h($rel['titulo'] ?? 'Relatório') ?></h4>
              <?php if (!empty($rel['descricao'])): ?><span class="pm-rel-desc"><?= $h($rel['descricao']) ?></span><?php endif; ?>
              <span class="pm-rel-abrir">Gerar aqui →</span>
            </button>
            <?php endif; ?>
          <?php endforeach; ?>
        </div>
      </div>
    <?php endforeach; ?>
  </section>
  <?php endif; ?>

  <?php if (!empty($pmInfo)): ?>
  <div class="pm-info-rodape">
    <?= !empty($pmInfo['conectado']) ? 'Integração extra via Painel Master' : 'Sem conexão com o Painel · Integração extra via Painel Master' ?>
    · Painel v<?= $h($pmInfo['painel_versao'] ?? '—') ?> · Relatórios Avançado v<?= $h($pmInfo['modulo_versao']) ?>
  · © <?= date('Y') ?> Edgar Meireles · <a href="https://github.com/ICCodeLib/-Map-OS---Painel-Extra" target="_blank" rel="noopener">GitHub</a>
  </div>
  <?php endif; ?>
</div>
