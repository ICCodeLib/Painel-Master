<?php
defined('BASEPATH') or exit('No direct script access allowed');
$csrfName = $this->security->get_csrf_token_name();
$csrfHash = $this->security->get_csrf_hash();
$h = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
?><!DOCTYPE html>
<html lang="pt-BR" class="pm-tv-tela-html">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta http-equiv="refresh" content="180" id="pm-tv-meta-refresh">
<title>TV Corporativa</title>
<link rel="stylesheet" href="<?= base_url('assets/css/pm_tv_corporativa.css') ?>?v=<?= is_file(APPPATH . '../assets/css/pm_tv_corporativa.css') ? (string)filemtime(APPPATH . '../assets/css/pm_tv_corporativa.css') : '215' ?>">
<style nonce="<?= function_exists('segurancaNonceAtual') ? e(segurancaNonceAtual()) : '' ?>">
/* PAINEL Master — Módulo TV Corporativa v1.0.1
 * CSS embutido nas views com nonce CSP + este arquivo externo idêntico
 * (assets/css/pm_tv_corporativa.css, ?v=filemtime). Tema claro/escuro via
 * variáveis --mapos-* da base, sempre com fallback. Escopos:
 * #pm-tv-app (admin/relatórios) e #pm-tv-tela (exibição fullscreen).
 * Responsivo PC + celular, sem overflow. Autor: Edgar Meireles · MIT.
 */
#pm-tv-app {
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
html.dark #pm-tv-app, body.dark #pm-tv-app, body.dark-mode #pm-tv-app {
  --pm-card:var(--mapos-surface,#150f23); --pm-subtle:var(--mapos-surface-subtle,#1b1430);
  --pm-border:var(--mapos-border,#362d59); --pm-text:var(--mapos-text,#ffffff);
  --pm-muted:var(--mapos-muted,rgba(255,255,255,.72)); --pm-input-bg:var(--mapos-field,#1f1633);
  --pm-input-border:var(--mapos-input,#756d8a); --pm-primary-tint:var(--mapos-primary-tint,#391f26);
}
#pm-tv-app *, #pm-tv-app *::before, #pm-tv-app *::after { box-sizing:border-box; }
#pm-tv-app :focus-visible { outline:3px solid var(--pm-ring); outline-offset:2px; }
#pm-tv-app .pm-tv-header { display:flex; flex-wrap:wrap; gap:16px; justify-content:space-between; align-items:center;
  padding:18px 22px; border-radius:18px; color:#fff; margin:8px 0 18px;
  background:linear-gradient(115deg,#1e1b4b 0%,#6d28d9 55%,#db2777 130%);
  box-shadow:0 10px 28px rgba(76,29,149,.30); }
#pm-tv-app .pm-tv-title { font-size:30px; font-weight:700; line-height:1.15; margin:0; overflow-wrap:anywhere; }
#pm-tv-app .pm-tv-sub { color:rgba(255,255,255,.94); font-size:15px; line-height:1.5; margin:6px 0 0; overflow-wrap:anywhere; }
#pm-tv-app .pm-tv-header-acoes { display:flex; flex-wrap:wrap; gap:10px; }
#pm-tv-app .pm-tv-card { background:var(--pm-card); border:1px solid var(--pm-border); border-radius:18px;
  padding:22px; margin:0 0 20px; box-shadow:0 3px 14px rgba(31,22,51,.07); min-width:0; }
#pm-tv-app .pm-tv-card h3 { font-size:20px; font-weight:700; margin:0 0 6px; overflow-wrap:anywhere; }
#pm-tv-app .pm-tv-muted { color:var(--pm-muted); font-size:14px; line-height:1.5; overflow-wrap:anywhere; }
#pm-tv-app .pm-tv-grid { display:grid; grid-template-columns:repeat(auto-fit,minmax(min(200px,100%),1fr)); gap:14px; align-items:end; }
#pm-tv-app label { display:block; font-size:14px; font-weight:500; margin:0 0 6px; }
#pm-tv-app input, #pm-tv-app select, #pm-tv-app textarea { width:100%; padding:11px 13px; min-width:0;
  border:1px solid var(--pm-input-border); border-radius:10px; background:var(--pm-input-bg); color:var(--pm-text);
  font:inherit; font-size:16px; }
#pm-tv-app input[type="color"] { padding:4px; height:46px; }
#pm-tv-app input:focus, #pm-tv-app select:focus, #pm-tv-app textarea:focus { outline:3px solid var(--pm-ring); outline-offset:0; border-color:var(--pm-ring); }
#pm-tv-app .pm-tv-check { display:flex; gap:8px; align-items:center; font-size:15px; padding:10px 0; }
#pm-tv-app .pm-tv-check input { width:20px; height:20px; flex:0 0 auto; accent-color:var(--pm-primary); }
#pm-tv-app .pm-tv-dias { display:flex; flex-wrap:wrap; gap:6px; }
#pm-tv-app .pm-tv-dia { display:inline-flex; align-items:center; gap:6px; padding:8px 12px; border:1px solid var(--pm-input-border);
  border-radius:999px; font-size:14px; cursor:pointer; background:var(--pm-input-bg); }
#pm-tv-app .pm-tv-dia input { width:16px; height:16px; accent-color:var(--pm-primary); }
#pm-tv-app .pm-tv-actions { display:flex; flex-wrap:wrap; gap:10px; align-items:center; margin-top:16px; }
#pm-tv-app .pm-tv-btn { display:inline-flex; align-items:center; justify-content:center; gap:8px; padding:12px 18px;
  border:1px solid var(--pm-input-border); border-radius:12px; background:transparent; color:var(--pm-text);
  font:inherit; font-size:14px; font-weight:600; cursor:pointer; text-decoration:none; line-height:1.14; }
#pm-tv-app .pm-tv-btn:hover { background:var(--pm-subtle); }
#pm-tv-app .pm-tv-btn:disabled { opacity:.45; cursor:not-allowed; }
#pm-tv-app .pm-tv-btn-primary { background:var(--pm-primary); border-color:var(--pm-primary); color:var(--pm-on-primary); font-weight:800; }
#pm-tv-app .pm-tv-btn-primary:hover { background:var(--pm-primary-hover); }
#pm-tv-app .pm-tv-btn-danger { color:var(--pm-danger-ink); border-color:var(--pm-danger-ink); }
#pm-tv-app .pm-tv-btn-sm { padding:8px 12px; font-size:13px; border-radius:10px; }
#pm-tv-app .pm-tv-header .pm-tv-btn { color:#fff; border-color:rgba(255,255,255,.65); background:rgba(255,255,255,.12); }
#pm-tv-app .pm-tv-lista { display:grid; gap:10px; margin-top:12px; }
#pm-tv-app .pm-tv-playlist { border:1px solid var(--pm-border); border-radius:14px; padding:14px 16px;
  background:var(--pm-subtle); min-width:0; }
#pm-tv-app .pm-tv-playlist-topo { display:flex; flex-wrap:wrap; gap:10px; justify-content:space-between; align-items:center; }
#pm-tv-app .pm-tv-playlist-nome { font-weight:700; font-size:17px; overflow-wrap:anywhere; }
#pm-tv-app .pm-tv-selo { display:inline-block; padding:2px 10px; border-radius:999px; font-size:12px; font-weight:700;
  background:var(--pm-primary-tint); color:var(--pm-text); margin-left:6px; vertical-align:middle; }
#pm-tv-app .pm-tv-selo-off { background:var(--pm-danger-soft); color:var(--pm-danger-ink); }
#pm-tv-app .pm-tv-itens { display:grid; gap:8px; margin-top:10px; }
#pm-tv-app .pm-tv-item { display:flex; flex-wrap:wrap; gap:8px; justify-content:space-between; align-items:center;
  padding:10px 12px; border:1px solid var(--pm-border); border-radius:12px; background:var(--pm-card);
  min-width:0; overflow-wrap:anywhere; font-size:14px; }
#pm-tv-app .pm-tv-item img, #pm-tv-app .pm-tv-item video { width:72px; height:44px; object-fit:cover; border-radius:8px; flex:0 0 auto; }
#pm-tv-app .pm-tv-item-info { flex:1 1 200px; min-width:0; }
#pm-tv-app .pm-tv-item-acoes { display:flex; flex-wrap:wrap; gap:6px; }
/* Cards resumidos expansíveis (grupos/dispositivos, padrão Painel):
   borda neutra do tema, sem moldura laranja; PC + celular. */
#pm-tv-app .pm-tv-card-equip { min-width:0; }
#pm-tv-app .pm-tv-card-chevron { flex:0 0 auto; width:40px; height:40px; margin-left:auto;
  border:1px solid var(--pm-border); border-radius:10px; background:transparent;
  color:var(--pm-text); font:inherit; font-size:20px; line-height:1; cursor:pointer; }
#pm-tv-app .pm-tv-card-chevron span { display:inline-block; transition:transform .15s; }
#pm-tv-app .pm-tv-card-chevron[aria-expanded="true"] span { transform:rotate(180deg); }
#pm-tv-app .pm-tv-card-detalhes { margin-top:10px; overflow-wrap:anywhere; }
#pm-tv-app .pm-tv-card-detalhes[hidden] { display:none !important; }
#pm-tv-app .pm-tv-card-acoes { margin-top:10px; }
#pm-tv-app .pm-tv-identidade { overflow-wrap:anywhere; }
#pm-tv-app .pm-tv-kpis { display:grid; grid-template-columns:repeat(auto-fit,minmax(min(170px,100%),1fr)); gap:14px; margin:14px 0; }
#pm-tv-app .pm-tv-kpi { background:var(--pm-subtle); border:1px solid var(--pm-border); border-radius:14px; padding:16px; min-width:0; }
#pm-tv-app .pm-tv-kpi-label { color:var(--pm-muted); font-size:13px; font-weight:600; text-transform:uppercase; letter-spacing:.3px; overflow-wrap:anywhere; }
#pm-tv-app .pm-tv-kpi-valor { font-size:24px; font-weight:700; margin-top:6px; overflow-wrap:anywhere; }
#pm-tv-app .pm-tv-tabela-wrap { overflow-x:auto; border:1px solid var(--pm-border); border-radius:14px; margin-top:12px; }
#pm-tv-app table { width:100%; border-collapse:collapse; font-size:14px; }
#pm-tv-app th, #pm-tv-app td { padding:10px 12px; text-align:left; border-bottom:1px solid var(--pm-border); overflow-wrap:anywhere; }
#pm-tv-app th { background:var(--pm-subtle); font-weight:700; white-space:nowrap; }
#pm-tv-app td.num, #pm-tv-app th.num { text-align:right; white-space:nowrap; }
#pm-tv-app tr:last-child td { border-bottom:0; }
#pm-tv-app .pm-tv-alert { border-radius:12px; padding:14px 16px; margin:0 0 16px; font-size:15px; font-weight:600; white-space:pre-wrap; overflow-wrap:anywhere; }
#pm-tv-app .pm-tv-alert-ok { background:var(--pm-success-soft); color:var(--pm-success-ink); }
#pm-tv-app .pm-tv-alert-warn { background:var(--pm-warning-soft); color:var(--pm-warning-ink); }
#pm-tv-app .pm-tv-alert-err { background:var(--pm-danger-soft); color:var(--pm-danger-ink); }
#pm-tv-app .pm-info-rodape { margin-top:18px; text-align:right; font-size:11px; opacity:.55; overflow-wrap:anywhere; }
@media (max-width:640px) {
  #pm-tv-app .pm-tv-title { font-size:24px; }
  #pm-tv-app .pm-tv-card { padding:16px; }
  #pm-tv-app .pm-tv-btn { flex:1 1 auto; }
  #pm-tv-app .pm-tv-item-acoes .pm-tv-btn { flex:0 1 auto; }
}
@media print {
  body * { visibility:hidden !important; }
  #pm-tv-app, #pm-tv-app * { visibility:visible !important; }
  #pm-tv-app { position:absolute; inset:0 auto auto 0; width:100%; max-width:none; padding:0; color:#000; }
  #pm-tv-app .pm-tv-noprint { display:none !important; }
  #pm-tv-app .pm-tv-header { background:#fff !important; color:#000; box-shadow:none; border:1px solid #999; }
  #pm-tv-app .pm-tv-sub { color:#333; }
  #pm-tv-app .pm-tv-card, #pm-tv-app .pm-tv-kpi { box-shadow:none; border-color:#999; background:#fff; }
  #pm-tv-app .pm-tv-tabela-wrap { overflow:visible; }
  #pm-tv-app table { font-size:11px; }
  #pm-tv-app th { background:#eee !important; }
}

/* ---- Tela de exibição (TV/navegador, fullscreen sem menus) ---- */
html.pm-tv-tela-html, html.pm-tv-tela-html body { margin:0; padding:0; height:100%; background:#0b0620; overflow:hidden; }
#pm-tv-tela { position:fixed; inset:0; width:100dvw; height:100dvh; overflow:hidden; color:#fff;
  font-family:Rubik,-apple-system,system-ui,'Segoe UI',Helvetica,Arial,sans-serif;
  background:linear-gradient(135deg,#1e1b4b 0%,#6d28d9 60%,#db2777 130%); }
#pm-tv-tela *, #pm-tv-tela *::before, #pm-tv-tela *::after { box-sizing:border-box; }
#pm-tv-tela .pm-tv-palco { position:absolute; inset:0; display:flex; align-items:center; justify-content:center;
  text-align:center; padding:4vmin; }
#pm-tv-tela .pm-tv-slide { max-width:100%; max-height:100%; min-width:0; overflow-wrap:anywhere; }
#pm-tv-tela .pm-tv-slide img, #pm-tv-tela .pm-tv-slide video { max-width:100%; max-height:82dvh; border-radius:2vmin;
  box-shadow:0 2vmin 6vmin rgba(0,0,0,.45); }
#pm-tv-tela .pm-tv-slide-titulo { font-size:clamp(28px,6vmin,84px); font-weight:800; line-height:1.12; margin:0 0 2vmin;
  text-shadow:0 2px 18px rgba(0,0,0,.45); overflow-wrap:anywhere; }
#pm-tv-tela .pm-tv-slide-texto { font-size:clamp(20px,3.6vmin,48px); line-height:1.35; margin:0; white-space:pre-wrap;
  text-shadow:0 2px 14px rgba(0,0,0,.45); overflow-wrap:anywhere; }
#pm-tv-tela .pm-tv-relogio { font-size:clamp(64px,18vmin,240px); font-weight:800; line-height:1; letter-spacing:.01em;
  text-shadow:0 4px 30px rgba(0,0,0,.5); font-variant-numeric:tabular-nums; }
#pm-tv-tela .pm-tv-data { font-size:clamp(20px,4vmin,52px); margin-top:2vmin; opacity:.92; text-transform:capitalize; }
#pm-tv-tela .pm-tv-empresa { font-size:clamp(22px,4.4vmin,56px); font-weight:700; margin-bottom:2vmin;
  text-shadow:0 2px 16px rgba(0,0,0,.45); overflow-wrap:anywhere; }
#pm-tv-tela .pm-tv-topo { position:absolute; top:0; left:0; right:0; display:flex; justify-content:space-between;
  align-items:center; gap:16px; padding:2.2vmin 3vmin; pointer-events:none; }
#pm-tv-tela .pm-tv-topo-empresa { font-size:clamp(18px,3vmin,36px); font-weight:700; overflow-wrap:anywhere;
  text-shadow:0 2px 12px rgba(0,0,0,.5); }
#pm-tv-tela .pm-tv-topo-relogio { font-size:clamp(18px,3.4vmin,42px); font-weight:700; font-variant-numeric:tabular-nums;
  text-shadow:0 2px 12px rgba(0,0,0,.5); white-space:nowrap; }
#pm-tv-tela .pm-tv-rodape { position:absolute; left:0; right:0; bottom:0; display:flex; justify-content:space-between;
  align-items:center; gap:16px; padding:1.6vmin 3vmin; font-size:clamp(12px,1.8vmin,20px); opacity:.75; }
#pm-tv-tela .pm-tv-rodape a { color:#fff; }
#pm-tv-tela .pm-tv-progresso { position:absolute; left:0; bottom:0; height:6px; width:0; background:rgba(255,255,255,.85); }
#pm-tv-tela .pm-tv-fullscreen { position:absolute; right:3vmin; bottom:7vmin; z-index:5; padding:12px 20px;
  border:1px solid rgba(255,255,255,.65); border-radius:12px; background:rgba(0,0,0,.35); color:#fff;
  font:inherit; font-size:16px; font-weight:600; cursor:pointer; }
#pm-tv-tela .pm-tv-fullscreen:hover { background:rgba(0,0,0,.55); }
#pm-tv-tela .pm-tv-vazio { font-size:clamp(20px,3.6vmin,44px); line-height:1.4; opacity:.95; overflow-wrap:anywhere; }

/* ---- v1.1.0: abas do admin, campanhas/dispositivos, QR ---- */
#pm-tv-app .pm-tv-abas { display:flex; flex-wrap:wrap; gap:8px; margin:0 0 18px; }
#pm-tv-app .pm-tv-aba { padding:12px 20px; border:1px solid var(--pm-input-border); border-radius:999px;
  background:var(--pm-card); color:var(--pm-text); font:inherit; font-size:15px; font-weight:700; cursor:pointer; }
#pm-tv-app .pm-tv-aba[aria-selected="true"] { background:var(--pm-primary); border-color:var(--pm-primary); color:var(--pm-on-primary); }
#pm-tv-app .pm-tv-aba:focus-visible { outline:3px solid var(--pm-ring); outline-offset:2px; }
#pm-tv-app .pm-tv-secao[hidden] { display:none; }
#pm-tv-app .pm-tv-checks { display:grid; gap:6px; max-height:220px; overflow:auto; padding:8px;
  border:1px solid var(--pm-input-border); border-radius:10px; background:var(--pm-input-bg); }
#pm-tv-app .pm-tv-online { color:var(--pm-success-ink); font-weight:700; }
#pm-tv-app .pm-tv-offline { color:var(--pm-muted); font-weight:700; }
#pm-tv-app .pm-tv-codigo { font-family:ui-monospace,Menlo,Consolas,monospace; font-weight:700; letter-spacing:.04em; overflow-wrap:anywhere; }
#pm-tv-app .pm-tv-qr { display:flex; flex-wrap:wrap; gap:18px; align-items:center; margin-top:14px;
  padding:16px; border:1px dashed var(--pm-input-border); border-radius:14px; background:var(--pm-subtle); }
#pm-tv-app .pm-tv-qr img { width:min(240px,80vw); height:auto; border-radius:10px; background:#fff; padding:8px; }
#pm-tv-app .pm-tv-qr-info { flex:1 1 240px; min-width:0; overflow-wrap:anywhere; }
#pm-tv-app .pm-tv-pin-grande { font-size:34px; font-weight:800; letter-spacing:.18em; overflow-wrap:anywhere; }

/* ---- v1.1.0: página pública só-TV (vínculo PIN/código/QR) ---- */
#pm-tv-tela .pm-tv-vinculo { position:absolute; inset:0; display:flex; align-items:center; justify-content:center;
  padding:20px; overflow:auto; }
#pm-tv-tela .pm-tv-vinculo[hidden] { display:none; }
#pm-tv-tela .pm-tv-vinculo-card { width:min(520px,100%); background:rgba(255,255,255,.97); color:#1f1633;
  border-radius:20px; padding:28px; box-shadow:0 24px 60px rgba(0,0,0,.45); box-sizing:border-box; }
#pm-tv-tela .pm-tv-vinculo-card h1 { font-size:28px; margin:0 0 8px; overflow-wrap:anywhere; }
#pm-tv-tela .pm-tv-vinculo-card p { font-size:16px; line-height:1.5; margin:0 0 16px; overflow-wrap:anywhere; }
#pm-tv-tela .pm-tv-vinculo-card label { display:block; font-size:15px; font-weight:600; margin:14px 0 6px; }
#pm-tv-tela .pm-tv-vinculo-card input { width:100%; padding:14px; border:1px solid #8a849c; border-radius:12px;
  font:inherit; font-size:20px; box-sizing:border-box; text-transform:uppercase; }
#pm-tv-tela .pm-tv-vinculo-card input.pm-tv-pin-input { font-size:30px; letter-spacing:.35em; text-align:center; }
#pm-tv-tela .pm-tv-vinculo-card input:focus { outline:3px solid #3B82F6; outline-offset:0; }
#pm-tv-tela .pm-tv-vinculo-btn { width:100%; margin-top:18px; padding:16px; border:0; border-radius:12px;
  background:#F37338; color:#1f1633; font:inherit; font-size:18px; font-weight:800; cursor:pointer; }
#pm-tv-tela .pm-tv-vinculo-btn:disabled { opacity:.5; cursor:not-allowed; }
#pm-tv-tela .pm-tv-vinculo-alt { width:100%; margin-top:10px; padding:12px; border:1px solid #8a849c;
  border-radius:12px; background:transparent; color:#1f1633; font:inherit; font-size:15px; font-weight:600; cursor:pointer; }
#pm-tv-tela .pm-tv-vinculo-erro { background:#f8d2d2; color:#b31818; border-radius:12px;
  padding:12px 14px; font-weight:600; margin:0 0 6px; overflow-wrap:anywhere; }
#pm-tv-tela .pm-tv-vinculo-erro[hidden] { display:none; }

/* ---- v1.3.0: prévia ao vivo + editor de imagem ---- */
#pm-tv-app .pm-tv-modal-fundo { position:fixed; inset:0; z-index:999; background:rgba(10,6,24,.72);
  display:flex; align-items:center; justify-content:center; padding:14px; }
#pm-tv-app .pm-tv-modal-fundo[hidden] { display:none; }
#pm-tv-app .pm-tv-modal { width:min(980px,100%); max-height:94dvh; overflow:auto; background:var(--pm-card);
  color:var(--pm-text); border-radius:18px; padding:18px; box-sizing:border-box; }
#pm-tv-app .pm-tv-previa-palco { position:relative; width:100%; aspect-ratio:16/9; border-radius:14px;
  overflow:hidden; color:#fff; background:linear-gradient(135deg,#1e1b4b,#6d28d9 60%,#db2777);
  display:flex; align-items:center; justify-content:center; text-align:center; }
#pm-tv-app .pm-tv-previa-palco img, #pm-tv-app .pm-tv-previa-palco video { max-width:100%; max-height:100%; }
#pm-tv-app .pm-tv-previa-titulo { font-size:clamp(22px,4.5vw,52px); font-weight:800; margin:0 0 8px; overflow-wrap:anywhere; }
#pm-tv-app .pm-tv-previa-texto { font-size:clamp(16px,2.6vw,32px); white-space:pre-wrap; overflow-wrap:anywhere; }
#pm-tv-app .pm-tv-previa-relogio { font-size:clamp(44px,9vw,120px); font-weight:800; font-variant-numeric:tabular-nums; }
#pm-tv-app .pm-tv-previa-barra { height:6px; background:var(--pm-border); border-radius:99px; overflow:hidden; margin-top:10px; }
#pm-tv-app .pm-tv-previa-barra > div { height:100%; width:0; background:var(--pm-primary); }
#pm-tv-app .pm-tv-editor-wrap { display:grid; grid-template-columns:minmax(0,1fr) 300px; gap:16px; align-items:start; }
#pm-tv-app .pm-tv-editor-palco { background:repeating-conic-gradient(#d8d8e2 0 25%,#f4f4f8 0 50%) 0 0/24px 24px;
  border:1px solid var(--pm-border); border-radius:14px; padding:10px; overflow:auto; }
#pm-tv-app canvas.pm-tv-editor-canvas { display:block; width:100%; height:auto; touch-action:none; cursor:move; background:transparent; }
#pm-tv-app .pm-tv-editor-lado { display:grid; gap:12px; min-width:0; }
#pm-tv-app .pm-tv-editor-grupo { border:1px solid var(--pm-border); border-radius:14px; padding:12px; background:var(--pm-subtle); display:grid; gap:8px; }
#pm-tv-app .pm-tv-editor-grupo h4 { margin:0; font-size:15px; }
#pm-tv-app .pm-tv-editor-botoes { display:flex; flex-wrap:wrap; gap:6px; }
#pm-tv-app .pm-tv-camada { display:flex; gap:6px; align-items:center; padding:8px; border:1px solid var(--pm-border);
  border-radius:10px; background:var(--pm-card); font-size:13px; min-width:0; overflow-wrap:anywhere; }
#pm-tv-app .pm-tv-camada.sel { border-color:var(--mapos-border,#e5e7eb); outline:2px solid var(--pm-primary); }
#pm-tv-app .pm-tv-biblioteca { display:grid; grid-template-columns:repeat(auto-fill,minmax(min(140px,100%),1fr)); gap:10px; }
#pm-tv-app .pm-tv-biblioteca figure { margin:0; border:1px solid var(--pm-border); border-radius:12px; padding:8px; background:var(--pm-card); min-width:0; }
#pm-tv-app .pm-tv-biblioteca img, #pm-tv-app .pm-tv-biblioteca video { width:100%; height:84px; object-fit:cover; border-radius:8px; }
#pm-tv-app .pm-tv-biblioteca figcaption { font-size:12px; overflow-wrap:anywhere; margin:6px 0; }
@media (max-width:820px) { #pm-tv-app .pm-tv-editor-wrap { grid-template-columns:minmax(0,1fr); } }

/* ---- v1.4.0: abas organizadas, assistente Associar uma TV, layouts ---- */
#pm-tv-app .pm-tv-abas { position:sticky; top:0; z-index:20; flex-wrap:nowrap; overflow-x:auto;
  padding:10px 2px; margin:0 0 14px; background:var(--pm-card); scrollbar-width:thin; }
#pm-tv-app .pm-tv-aba { flex:0 0 auto; white-space:nowrap; }
#pm-tv-app .pm-tv-aba .pm-tv-aba-cont { opacity:.75; font-weight:600; font-size:13px; }
#pm-tv-app .pm-tv-duas { display:grid; grid-template-columns:minmax(0,1.15fr) minmax(0,.85fr);
  gap:16px; align-items:start; }
#pm-tv-app .pm-tv-duas > .pm-tv-card { margin-bottom:16px; }
@media (max-width:900px) { #pm-tv-app .pm-tv-duas { grid-template-columns:minmax(0,1fr); } }
#pm-tv-app details.pm-tv-recolhivel > summary { cursor:pointer; font-size:17px; font-weight:700;
  padding:4px 0; overflow-wrap:anywhere; }
#pm-tv-app details.pm-tv-recolhivel > summary:focus-visible { outline:3px solid var(--pm-ring); }
#pm-tv-app .pm-tv-resumo-linha { display:flex; flex-wrap:wrap; gap:8px 18px; margin:6px 0 14px;
  color:var(--pm-muted); font-size:14px; overflow-wrap:anywhere; }
#pm-tv-app .pm-tv-resumo-linha strong { color:var(--pm-text); }
/* Assistente guiado */
#pm-tv-app .pm-tv-wizard { border:1px solid var(--mapos-border,#e5e7eb); }
#pm-tv-app .pm-tv-passos { display:flex; flex-wrap:wrap; gap:8px; margin:12px 0 16px; padding:0; list-style:none; }
#pm-tv-app .pm-tv-passo-chip { display:inline-flex; align-items:center; gap:8px; padding:8px 14px;
  border:1px solid var(--pm-input-border); border-radius:999px; font-size:14px; font-weight:600;
  color:var(--pm-muted); background:var(--pm-subtle); }
#pm-tv-app .pm-tv-passo-chip .pm-tv-passo-num { display:inline-flex; align-items:center; justify-content:center;
  width:24px; height:24px; border-radius:50%; background:var(--pm-input-border); color:#fff; font-size:13px; }
#pm-tv-app .pm-tv-passo-chip.atual { border-color:var(--mapos-border,#e5e7eb); color:var(--pm-text);
  background:var(--pm-primary-tint); }
#pm-tv-app .pm-tv-passo-chip.atual .pm-tv-passo-num { background:var(--pm-primary); color:var(--pm-on-primary); }
#pm-tv-app .pm-tv-passo-chip.feito { color:var(--pm-success-ink); border-color:var(--pm-success-ink); }
#pm-tv-app .pm-tv-passo-chip.feito .pm-tv-passo-num { background:var(--pm-success-ink); }
#pm-tv-app .pm-tv-passo-corpo { display:grid; gap:12px; }
#pm-tv-app .pm-tv-passo-corpo[hidden] { display:none; }
#pm-tv-app .pm-tv-url-grande { font-size:clamp(20px,4.5vw,34px); font-weight:800; overflow-wrap:anywhere; }
#pm-tv-app .pm-tv-aguardando { display:flex; flex-wrap:wrap; gap:10px; align-items:center;
  padding:14px 16px; border-radius:12px; background:var(--pm-warning-soft); color:var(--pm-warning-ink);
  font-weight:600; overflow-wrap:anywhere; }
#pm-tv-app .pm-tv-conectado { display:flex; flex-wrap:wrap; gap:10px; align-items:center;
  padding:14px 16px; border-radius:12px; background:var(--pm-success-soft); color:var(--pm-success-ink);
  font-weight:700; overflow-wrap:anywhere; }
#pm-tv-app .pm-tv-pulso { width:14px; height:14px; border-radius:50%; background:currentColor;
  animation:pm-tv-pulso 1.2s ease-in-out infinite; flex:0 0 auto; }
@keyframes pm-tv-pulso { 0%,100% { opacity:.25; } 50% { opacity:1; } }
/* Editor de layouts */
#pm-tv-app .pm-tv-layout-palco { position:relative; width:100%; aspect-ratio:16/9; border-radius:14px;
  overflow:hidden; color:#fff; container-type:inline-size;
  background:linear-gradient(135deg,#1e1b4b,#6d28d9 60%,#db2777);
  border:1px solid var(--pm-border); touch-action:none; }
#pm-tv-app .pm-tv-layout-ferramentas { display:flex; flex-wrap:wrap; gap:6px; margin:10px 0; }
#pm-tv-app .pm-tv-layout-grade { display:grid; grid-template-columns:minmax(0,1fr) 300px;
  gap:16px; align-items:start; }
@media (max-width:900px) { #pm-tv-app .pm-tv-layout-grade { grid-template-columns:minmax(0,1fr); } }
#pm-tv-app .pm-tv-bloco-props { display:grid; gap:10px; }
#pm-tv-app .pm-tv-bloco-props[hidden] { display:none; }
#pm-tv-app .pm-tv-pos-grade { display:grid; grid-template-columns:repeat(4,minmax(0,1fr)); gap:8px; }
#pm-tv-app .pm-tv-pos-grade label { font-size:12px; margin:0 0 3px; }
#pm-tv-app .pm-tv-pos-grade input { padding:8px; font-size:14px; }
/* Blocos do layout (editor, prévia e exibição real) */
.pm-tv-bloco { position:absolute; box-sizing:border-box; overflow:hidden; display:flex;
  flex-direction:column; align-items:center; justify-content:center; text-align:center;
  padding:1.2cqw 1.6cqw; overflow-wrap:anywhere; min-width:0; }
.pm-tv-bloco[data-alinhamento="esquerda"] { align-items:flex-start; text-align:left; }
.pm-tv-bloco[data-alinhamento="direita"] { align-items:flex-end; text-align:right; }
.pm-tv-bloco .pm-tv-bloco-titulo { font-weight:800; line-height:1.15;
  font-size:calc(3.4cqw * var(--pm-fonte,1)); }
.pm-tv-bloco .pm-tv-bloco-texto { line-height:1.3; white-space:pre-wrap;
  font-size:calc(2.2cqw * var(--pm-fonte,1)); }
.pm-tv-bloco .pm-tv-bloco-preco { font-weight:800; line-height:1.1;
  font-size:calc(5cqw * var(--pm-fonte,1)); font-variant-numeric:tabular-nums; }
.pm-tv-bloco .pm-tv-bloco-relogio { font-weight:800; line-height:1;
  font-size:calc(7cqw * var(--pm-fonte,1)); font-variant-numeric:tabular-nums; }
.pm-tv-bloco .pm-tv-bloco-data { font-size:calc(2.2cqw * var(--pm-fonte,1)); text-transform:capitalize; }
.pm-tv-bloco .pm-tv-bloco-clima { font-weight:700; line-height:1.25;
  font-size:calc(2.6cqw * var(--pm-fonte,1)); }
.pm-tv-bloco img.pm-tv-bloco-img { max-width:100%; max-height:100%; object-fit:contain; }
.pm-tv-bloco[data-tipo="principal"] { padding:0; }
.pm-tv-bloco[data-tipo="barra"] { flex-direction:row; justify-content:space-between;
  gap:2cqw; padding:.6cqw 2cqw; }
.pm-tv-bloco[data-tipo="barra"] .pm-tv-barra-parte { display:flex; align-items:center;
  gap:1.2cqw; min-width:0; overflow-wrap:anywhere; }
.pm-tv-bloco[data-tipo="barra"] .pm-tv-bloco-relogio { font-size:calc(3.6cqw * var(--pm-fonte,1)); }
.pm-tv-bloco[data-tipo="barra"] .pm-tv-bloco-data,
.pm-tv-bloco[data-tipo="barra"] .pm-tv-bloco-clima { font-size:calc(2cqw * var(--pm-fonte,1)); }
.pm-tv-bloco .pm-tv-bloco-rotulo { font-size:calc(1.6cqw * var(--pm-fonte,1)); opacity:.85; font-weight:700; }
/* Editor: seleção/arrastar/redimensionar */
#pm-tv-app .pm-tv-layout-palco .pm-tv-bloco { cursor:move; outline:1px dashed rgba(255,255,255,.55);
  outline-offset:-1px; user-select:none; -webkit-user-select:none; }
#pm-tv-app .pm-tv-layout-palco .pm-tv-bloco.sel { outline:3px solid var(--pm-primary); outline-offset:-3px; }
#pm-tv-app .pm-tv-bloco-alca { position:absolute; right:0; bottom:0; width:26px; height:26px;
  cursor:nwse-resize; background:linear-gradient(135deg,transparent 50%,var(--pm-primary) 50%);
  border-radius:0 0 6px 0; touch-action:none; }
#pm-tv-app .pm-tv-bloco-tag { position:absolute; top:4px; left:4px; padding:2px 8px; border-radius:999px;
  background:rgba(10,6,24,.72); color:#fff; font-size:11px; font-weight:700; pointer-events:none; }
/* Prévia com layout: palco vira container dos blocos */
#pm-tv-app .pm-tv-previa-palco { container-type:inline-size; }
#pm-tv-app .pm-tv-previa-principal { position:absolute; inset:0; display:flex; align-items:center;
  justify-content:center; text-align:center; padding:2cqw; box-sizing:border-box; }
#pm-tv-app .pm-tv-previa-principal img, #pm-tv-app .pm-tv-previa-principal video {
  max-width:100%; max-height:100%; }
/* Exibição real com layout */
#pm-tv-tela { container-type:inline-size; }
#pm-tv-tela .pm-tv-layout-camada { position:absolute; inset:0; }
#pm-tv-tela .pm-tv-layout-camada[hidden] { display:none; }
#pm-tv-tela .pm-tv-bloco[data-tipo="principal"] .pm-tv-palco { position:absolute; inset:0;
  padding:2.5cqw; }
#pm-tv-tela .pm-tv-bloco { text-shadow:0 2px 14px rgba(0,0,0,.45); }
#pm-tv-tela .pm-tv-bloco[data-tipo="barra"] { text-shadow:none; }

/* ---- v1.5.0: mensagens do administrador, chamadas do caixa, tipo TV/PDV ---- */
#pm-tv-app .pm-tv-selo-pdv { background:var(--pm-warning-soft); color:var(--pm-warning-ink); }
#pm-tv-app .pm-tv-msg-historico { display:grid; gap:10px; margin-top:12px; }
#pm-tv-app .pm-tv-msg-item { border:1px solid var(--pm-border); border-radius:14px; padding:14px 16px;
  background:var(--pm-subtle); min-width:0; overflow-wrap:anywhere; }
#pm-tv-app .pm-tv-msg-topo { display:flex; flex-wrap:wrap; gap:8px; align-items:center; justify-content:space-between; }
#pm-tv-app .pm-tv-msg-texto { font-size:16px; font-weight:600; margin:6px 0 4px; white-space:pre-wrap; overflow-wrap:anywhere; }
#pm-tv-app .pm-tv-msg-entregas { display:grid; gap:6px; margin-top:10px; }
#pm-tv-app .pm-tv-msg-entrega { display:flex; flex-wrap:wrap; gap:6px 14px; padding:8px 12px;
  border:1px solid var(--pm-border); border-radius:10px; background:var(--pm-card); font-size:13px; min-width:0; }
#pm-tv-app .pm-tv-msg-acao-ok { color:var(--pm-success-ink); font-weight:700; }
#pm-tv-app .pm-tv-msg-acao-nao { color:var(--pm-danger-ink); font-weight:700; }
#pm-tv-app .pm-tv-config-chamada { border:2px dashed var(--pm-input-border); border-radius:14px;
  padding:16px; background:var(--pm-subtle); overflow-wrap:anywhere; }
/* Overlay de comunicação na exibição (chamada do caixa / mensagem do admin) */
#pm-tv-tela .pm-tv-comunicacao { position:absolute; inset:0; z-index:40; display:flex;
  align-items:center; justify-content:center; padding:4vmin; text-align:center;
  background:rgba(10,6,24,.88); }
#pm-tv-tela .pm-tv-comunicacao[hidden] { display:none; }
#pm-tv-tela .pm-tv-comunicacao-caixa { width:min(1100px,100%); max-height:92dvh; overflow:auto;
  border-radius:3vmin; padding:5vmin; box-sizing:border-box; color:#fff;
  background:linear-gradient(135deg,#7c2d12 0%,#dc2626 55%,#db2777 130%);
  box-shadow:0 3vmin 8vmin rgba(0,0,0,.55); }
#pm-tv-tela .pm-tv-comunicacao[data-tipo="mensagem_admin"] .pm-tv-comunicacao-caixa {
  background:linear-gradient(135deg,#1e1b4b 0%,#6d28d9 60%,#2563eb 130%); }
#pm-tv-tela .pm-tv-comunicacao-rotulo { font-size:clamp(16px,3vmin,30px); font-weight:800;
  letter-spacing:.14em; text-transform:uppercase; opacity:.92; }
#pm-tv-tela .pm-tv-comunicacao-titulo { font-size:clamp(36px,9vmin,120px); font-weight:800;
  line-height:1.08; margin:2vmin 0; overflow-wrap:anywhere; text-shadow:0 3px 24px rgba(0,0,0,.45); }
#pm-tv-tela .pm-tv-comunicacao-texto { font-size:clamp(22px,4.6vmin,56px); line-height:1.3;
  margin:0 0 2vmin; white-space:pre-wrap; overflow-wrap:anywhere; }
#pm-tv-tela .pm-tv-comunicacao-detalhe { font-size:clamp(18px,3.4vmin,40px); line-height:1.4;
  opacity:.95; overflow-wrap:anywhere; }
#pm-tv-tela .pm-tv-comunicacao-acoes { display:flex; flex-wrap:wrap; gap:2vmin;
  justify-content:center; margin-top:4vmin; }
#pm-tv-tela .pm-tv-comunicacao-btn { padding:2.2vmin 5vmin; border:0; border-radius:2vmin;
  background:#fff; color:#7c2d12; font:inherit; font-size:clamp(20px,4vmin,42px);
  font-weight:800; cursor:pointer; }
#pm-tv-tela .pm-tv-comunicacao[data-tipo="mensagem_admin"] .pm-tv-comunicacao-btn { color:#1e1b4b; }
#pm-tv-tela .pm-tv-comunicacao-btn-sec { background:rgba(255,255,255,.18); color:#fff;
  border:2px solid rgba(255,255,255,.7); }
#pm-tv-tela .pm-tv-comunicacao-btn:disabled { opacity:.55; cursor:wait; }
#pm-tv-tela .pm-tv-comunicacao-btn:focus-visible { outline:4px solid #fff; outline-offset:3px; }
/* v1.0.1: hidden vence display:flex/inline-block das acoes/botoes da comunicacao
 * (chamada do caixa/solicitacao/aviso do sistema nao mostram Confirmar/Recusar/Fechar;
 * mensagem do administrador o JS desoculta e as acoes voltam). Especificidade
 * ID+classe+atributo p/ vencer tambem o fallback display !important das views. */
#pm-tv-tela .pm-tv-comunicacao[hidden],
#pm-tv-tela .pm-tv-comunicacao-acoes[hidden],
#pm-tv-tela .pm-tv-comunicacao-btn[hidden] { display:none !important; }
#pm-tv-tela .pm-tv-comunicacao-pulso { animation:pm-tv-chamada-pulso 1s ease-in-out infinite; }
@keyframes pm-tv-chamada-pulso { 0%,100% { transform:scale(1); } 50% { transform:scale(1.025); } }
#pm-tv-tela .pm-tv-som-btn { position:absolute; left:3vmin; bottom:7vmin; z-index:41;
  padding:12px 20px; border:1px solid rgba(255,255,255,.65); border-radius:12px;
  background:rgba(0,0,0,.45); color:#fff; font:inherit; font-size:16px; font-weight:700; cursor:pointer; }
#pm-tv-tela .pm-tv-som-btn[hidden] { display:none; }
@media (prefers-reduced-motion: reduce) {
  #pm-tv-tela .pm-tv-comunicacao-pulso { animation:none; }
}

#pm-tv-tela .pm-tv-comunicacao[data-tipo="solicitacao_caixa"] .pm-tv-comunicacao-caixa {
  width:min(1300px,100%); text-align:left; }
#pm-tv-tela .pm-tv-solicitacao-linha { padding:1.2vmin 0; border-bottom:1px solid rgba(255,255,255,.25);
  overflow-wrap:anywhere; }
#pm-tv-tela .pm-tv-solicitacao-hora { opacity:.75; font-size:.75em; }

/* v1.5.2: emergência destacada na fila de supervisão */
#pm-tv-tela .pm-tv-solicitacao-emergencia { background:rgba(185,28,28,.18);
  border-radius:12px; padding:6px 12px; }

/* ---- v1.5.3: prévia ao vivo contida (correção visual) ----
 * Antes: palco só limitado pela largura (altura 16/9 podia passar da
 * viewport), modal rolando, fontes da prévia em vw (viewport, não o
 * palco) e altura dependente só de aspect-ratio/container-type — em
 * tela baixa/celular os textos estouravam sobre info/rodapé.
 * Agora: modal flex sem rolagem, caixa flexível é o container que
 * limita o palco por largura E altura, fontes em cqw do palco (com
 * fallback px/vw), altura 16/9 também garantida por espaçador
 * ::before (padding-top % da largura) se aspect-ratio faltar, e
 * nome/origem/progresso/info/membros fora da tela, compactos. */
#pm-tv-app .pm-tv-modal-fundo { padding:10px; overflow:hidden; }
#pm-tv-app .pm-tv-modal { display:flex; flex-direction:column; gap:8px;
  width:min(980px,100%); height:min(94dvh,860px); max-height:calc(100dvh - 20px);
  overflow:hidden; padding:14px 16px; }
#pm-tv-app .pm-tv-modal > .pm-tv-playlist-topo { flex:0 0 auto; min-width:0; }
#pm-tv-app .pm-tv-previa-caixa { flex:1 1 auto; min-height:0; min-width:0;
  display:flex; align-items:center; justify-content:center; container-type:size; }
#pm-tv-app .pm-tv-previa-palco { flex:0 0 auto; max-height:100%;
  width:min(100%,max(300px,calc((100dvh - 300px) * 16 / 9))); }
@supports (width:1cqw) {
  #pm-tv-app .pm-tv-previa-palco { width:min(100cqw,calc(100cqh * 16 / 9)); }
}
#pm-tv-app .pm-tv-previa-palco::before { content:""; flex:0 0 0; padding-top:56.25%; }
#pm-tv-app .pm-tv-previa-palco > * { max-width:100%; min-width:0; }
#pm-tv-app .pm-tv-previa-principal { padding:12px; padding:2cqw; overflow:hidden; }
#pm-tv-app .pm-tv-previa-principal > div { max-width:100%; min-width:0; max-height:100%; overflow:hidden; }
#pm-tv-app .pm-tv-previa-principal img, #pm-tv-app .pm-tv-previa-principal video,
#pm-tv-app .pm-tv-previa-palco > img, #pm-tv-app .pm-tv-previa-palco > video {
  object-fit:contain; }
#pm-tv-app .pm-tv-previa-titulo { font-size:clamp(18px,4.5vw,44px); font-size:5cqw;
  line-height:1.15; }
#pm-tv-app .pm-tv-previa-texto { font-size:clamp(14px,2.6vw,28px); font-size:2.9cqw;
  line-height:1.3; }
#pm-tv-app .pm-tv-previa-relogio { font-size:clamp(40px,9vw,110px); font-size:10cqw;
  line-height:1; }
#pm-tv-app .pm-tv-previa-barra { flex:0 0 auto; margin-top:0; }
#pm-tv-app #pm-tv-previa-info { flex:0 0 auto; margin:0; font-size:13px; }
#pm-tv-app #pm-tv-previa-membros { flex:0 1 auto; min-height:0; overflow:auto;
  max-height:20dvh; }
#pm-tv-app #pm-tv-previa-membros:empty { display:none; }
#pm-tv-app #pm-tv-previa-membros h4 { margin:2px 0 6px; font-size:14px; }
#pm-tv-app #pm-tv-previa-membros .pm-tv-item { padding:7px 10px; margin-bottom:6px; }
#pm-tv-app .pm-tv-previa-nota { flex:0 0 auto; margin:0; font-size:12px; }
@media (max-width:640px) {
  #pm-tv-app .pm-tv-modal { height:auto; padding:12px; }
  #pm-tv-app .pm-tv-previa-caixa { flex:0 0 auto; container-type:normal; }
  #pm-tv-app .pm-tv-previa-palco { width:100%; }
}
/* Blocos: fallback px antes do cqw (navegador sem container units não
 * herda fonte gigante); barra nunca quebra em linhas gigantes. */
.pm-tv-bloco { padding:8px 12px; padding:1.2cqw 1.6cqw; }
.pm-tv-bloco .pm-tv-bloco-titulo { font-size:28px; font-size:calc(3.4cqw * var(--pm-fonte,1)); }
.pm-tv-bloco .pm-tv-bloco-texto { font-size:18px; font-size:calc(2.2cqw * var(--pm-fonte,1)); }
.pm-tv-bloco .pm-tv-bloco-preco { font-size:40px; font-size:calc(5cqw * var(--pm-fonte,1)); }
.pm-tv-bloco .pm-tv-bloco-relogio { font-size:56px; font-size:calc(7cqw * var(--pm-fonte,1)); }
.pm-tv-bloco .pm-tv-bloco-data { font-size:18px; font-size:calc(2.2cqw * var(--pm-fonte,1)); }
.pm-tv-bloco .pm-tv-bloco-clima { font-size:21px; font-size:calc(2.6cqw * var(--pm-fonte,1)); }
.pm-tv-bloco .pm-tv-bloco-rotulo { font-size:13px; font-size:calc(1.6cqw * var(--pm-fonte,1)); }
.pm-tv-bloco[data-tipo="barra"] { flex-wrap:nowrap; gap:16px; gap:2cqw;
  padding:6px 16px; padding:.6cqw 2cqw; }
.pm-tv-bloco[data-tipo="barra"] .pm-tv-barra-parte { flex:0 1 auto; gap:10px; gap:1.2cqw;
  overflow:hidden; }
.pm-tv-bloco[data-tipo="barra"] .pm-tv-barra-parte:last-child { justify-content:flex-end; }
.pm-tv-bloco[data-tipo="barra"] .pm-tv-barra-parte > * { white-space:nowrap;
  overflow:hidden; text-overflow:ellipsis; min-width:0; }
.pm-tv-bloco[data-tipo="barra"] .pm-tv-bloco-relogio { flex:0 0 auto;
  font-size:30px; font-size:calc(3.6cqw * var(--pm-fonte,1)); }
.pm-tv-bloco[data-tipo="barra"] .pm-tv-bloco-data,
.pm-tv-bloco[data-tipo="barra"] .pm-tv-bloco-clima { font-size:17px;
  font-size:calc(2cqw * var(--pm-fonte,1)); }
.pm-tv-bloco[data-tipo="barra"] .pm-tv-bloco-titulo { font-size:20px;
  font-size:calc(2.4cqw * var(--pm-fonte,1)); }
/* Palco de layouts (editor): mesmo defeito potencial — largura também
 * limitada pela altura da viewport, altura garantida sem aspect-ratio. */
#pm-tv-app .pm-tv-layout-palco { margin-inline:auto;
  width:min(100%,max(320px,calc((100dvh - 340px) * 16 / 9))); }
#pm-tv-app .pm-tv-layout-palco::before { content:""; display:block; padding-top:56.25%; }
/* Editor de imagem: canvas contido na altura da viewport. */
#pm-tv-app .pm-tv-editor-palco { margin-inline:auto;
  max-width:min(100%,max(320px,calc((100dvh - 280px) * 16 / 9))); }

/* ---- v1.6.0: campanhas/chamadas em destaque + widgets ---- */
#pm-tv-app .pm-tv-aba-destaque { font-size:17px; font-weight:800; padding:14px 24px;
  border-width:2px; }
#pm-tv-app .pm-tv-aba-secundaria { opacity:.82; }
#pm-tv-app .pm-tv-aba-separador { align-self:center; color:var(--pm-muted); font-size:13px;
  font-weight:700; text-transform:uppercase; letter-spacing:.04em; padding:0 2px; }
#pm-tv-app .pm-tv-cp-editor { border:1px solid var(--mapos-border,#e5e7eb); border-radius:16px;
  padding:16px; margin:16px 0; min-width:0; }
#pm-tv-app .pm-tv-cp-editor[hidden] { display:none; }
#pm-tv-app .pm-tv-visualizar-linha { display:flex; flex-wrap:wrap; gap:10px; align-items:end; }
#pm-tv-app .pm-tv-visualizar-linha > div { flex:1 1 200px; min-width:0; }
.pm-tv-bloco .pm-tv-bloco-empresa { font-weight:800; line-height:1.15; overflow-wrap:anywhere;
  font-size:calc(3.4cqw * var(--pm-fonte,1)); }
.pm-tv-bloco .pm-tv-bloco-saudacao { font-weight:800; line-height:1.1; overflow-wrap:anywhere;
  font-size:calc(5.2cqw * var(--pm-fonte,1)); }
.pm-tv-bloco .pm-tv-bloco-lista { list-style:none; margin:0; padding:0; width:100%;
  display:grid; gap:.35em; overflow:hidden; text-align:left;
  font-size:calc(1.9cqw * var(--pm-fonte,1)); line-height:1.3; }
.pm-tv-bloco .pm-tv-bloco-lista li { overflow-wrap:anywhere; white-space:normal; }
.pm-tv-bloco .pm-tv-bloco-lista .pm-tv-bloco-hora { opacity:.75; font-variant-numeric:tabular-nums; }
.pm-tv-bloco[data-tipo="midia"] { padding:0; }
.pm-tv-bloco img.pm-tv-bloco-midia, .pm-tv-bloco video.pm-tv-bloco-midia {
  width:100%; height:100%; object-fit:cover; display:block; }

/* ---- v1.6.2: layout do admin sem depender de style= (CSP bloqueia
 * atributo style; só <style nonce> e CSS externo idêntico valem) ---- */
#pm-tv-app [hidden], #pm-tv-tela [hidden] { display:none !important; }
#pm-tv-app { min-width:0; overflow-x:clip; }
#pm-tv-app .pm-tv-sem-margem-topo { margin-top:0; }
#pm-tv-app .pm-tv-alinha-centro { align-self:center; }
#pm-tv-app .pm-tv-pos-grade-2 { grid-template-columns:repeat(2,minmax(0,1fr)); }
#pm-tv-app .pm-tv-margem-topo { margin-top:14px; }
#pm-tv-app .pm-tv-margem-topo-lg { margin-top:18px; }
#pm-tv-app .pm-tv-muted-margem { margin:6px 0; }
#pm-tv-app .pm-tv-muted-sem-margem { margin:0; }
#pm-tv-app .pm-tv-muted-margem-topo { margin:10px 0 6px; }
#pm-tv-app .pm-tv-muted-margem-cima { margin:6px 0 0; }
#pm-tv-app .pm-tv-pin-medio { font-size:26px; }
#pm-tv-tela .pm-tv-vinculo-nota { margin-top:16px; font-size:14px; }
.pm-tv-bloco .pm-tv-bloco-titulo-barra { font-size:calc(2.4cqw * var(--pm-fonte,1)); }
/* Botão de ajuda: estilo próprio de reserva (o pm_ajuda.css do Core
 * pode não carregar; sem isto o botão fica solto no layout). */
#pm-tv-app .pm-ajuda-btn { display:inline-flex; align-items:center; justify-content:center;
  width:34px; height:34px; border-radius:999px; border:1px solid var(--pm-input-border);
  background:var(--pm-card); color:var(--pm-text); font:inherit; font-weight:700; cursor:pointer; }
/* Anti-rolagem: admin compacto, abas fixas já existentes, cards e
 * grade mais densos sem apertar o toque no celular. */
#pm-tv-app .pm-tv-card { padding:18px; margin-bottom:16px; }
#pm-tv-app .pm-tv-header { padding:14px 18px; margin-bottom:14px; }
@media (max-width:640px) {
  #pm-tv-app { padding:6px 2px 28px; }
  #pm-tv-app .pm-tv-card { padding:14px; }
  #pm-tv-app .pm-tv-grid { grid-template-columns:minmax(0,1fr); }
  #pm-tv-app .pm-tv-pos-grade { grid-template-columns:repeat(2,minmax(0,1fr)); }
}

@layer shell {
/* ---- v1.6.2: reforço definitivo de layout (causa raiz) ----
 * A base v6 tem reset agressivo com !important (margin/padding/border
 * zerados, form controls width:auto/fundo transparente/radius:0,
 * títulos e labels font:inherit). CSS normal do módulo perdia e o
 * formulário ficava solto, sem caixa, com a prévia estourando.
 * Propriedades críticas abaixo vão com !important, escopadas nos
 * wrappers da TV, e as bordas dos cards na cor dos botões do tema
 * (primária). Não remover sem provar no navegador da base. */
#pm-tv-app, #pm-tv-tela { box-sizing:border-box !important; }
#pm-tv-app .pm-tv-card, #pm-tv-app .pm-tv-cp-editor, #pm-tv-app .pm-tv-wizard {
  display:block !important; background:var(--pm-card) !important;
  border:1px solid var(--mapos-border,#e5e7eb) !important; border-radius:18px !important;
  padding:18px !important; margin:0 0 16px !important; min-width:0 !important; }
#pm-tv-app .pm-tv-header { display:flex !important; flex-wrap:wrap !important;
  padding:14px 18px !important; margin:8px 0 14px !important; border-radius:18px !important; }
#pm-tv-app .pm-tv-grid { display:grid !important; gap:14px !important;
  grid-template-columns:repeat(auto-fit,minmax(min(200px,100%),1fr)) !important; }
#pm-tv-app .pm-tv-visualizar-linha { display:flex !important; flex-wrap:wrap !important; gap:10px !important; }
#pm-tv-app .pm-tv-visualizar-linha > div { flex:1 1 200px !important; min-width:0 !important; }
#pm-tv-app label { display:block !important; margin:0 0 6px !important;
  font-size:14px !important; font-weight:600 !important; }
#pm-tv-app .pm-tv-check, #pm-tv-app .pm-tv-dia { display:flex !important; align-items:center !important; gap:8px !important; }
#pm-tv-app input:not([type="checkbox"]):not([type="radio"]):not([type="color"]):not([type="range"]):not([type="file"]),
#pm-tv-app select, #pm-tv-app textarea {
  display:block !important; width:100% !important; max-width:100% !important;
  padding:11px 13px !important; margin:0 !important; min-width:0 !important;
  border:1px solid var(--mapos-border,#e5e7eb) !important; border-radius:10px !important;
  background:var(--pm-input-bg) !important; color:var(--pm-text) !important;
  font-size:16px !important; appearance:auto !important; box-sizing:border-box !important; }
#pm-tv-app input[type="file"] { display:block !important; width:100% !important;
  padding:9px !important; border:1px dashed var(--mapos-border,#e5e7eb) !important;
  border-radius:10px !important; background:var(--pm-input-bg) !important; color:var(--pm-text) !important; }
#pm-tv-app input[type="color"] { display:block !important; width:100% !important; height:46px !important;
  padding:4px !important; border:1px solid var(--mapos-border,#e5e7eb) !important; border-radius:10px !important;
  background:var(--pm-input-bg) !important; }
#pm-tv-app input[type="checkbox"], #pm-tv-app input[type="radio"] {
  width:20px !important; height:20px !important; flex:0 0 auto !important;
  accent-color:var(--pm-primary) !important; appearance:auto !important; }
#pm-tv-app .pm-tv-btn, #pm-tv-app .pm-tv-aba {
  display:inline-flex !important; align-items:center !important; justify-content:center !important;
  padding:12px 18px !important; border:1px solid var(--mapos-border,#e5e7eb) !important;
  border-radius:12px !important; background:var(--pm-card) !important; color:var(--pm-text) !important;
  font-size:14px !important; font-weight:700 !important; cursor:pointer !important; }
#pm-tv-app .pm-tv-aba { border-radius:999px !important; }
#pm-tv-app .pm-tv-btn-primary, #pm-tv-app .pm-tv-aba[aria-selected="true"] {
  background:var(--pm-primary) !important; border-color:var(--mapos-border,#e5e7eb) !important;
  color:var(--pm-on-primary) !important; }
#pm-tv-app .pm-tv-header .pm-tv-btn { background:rgba(255,255,255,.14) !important;
  border-color:rgba(255,255,255,.7) !important; color:#fff !important; }
#pm-tv-app h3 { font-size:20px !important; font-weight:700 !important; margin:14px 0 8px !important; }
#pm-tv-app .pm-tv-title { font-size:30px !important; font-weight:800 !important; margin:0 !important; }
#pm-tv-app .pm-tv-abas { display:flex !important; flex-wrap:nowrap !important; overflow-x:auto !important;
  gap:8px !important; padding:10px 2px !important; margin:0 0 14px !important; }
#pm-tv-app .pm-tv-playlist, #pm-tv-app .pm-tv-item, #pm-tv-app .pm-tv-msg-item,
#pm-tv-app .pm-tv-kpi, #pm-tv-app .pm-tv-editor-grupo, #pm-tv-app .pm-tv-qr {
  border:1px solid var(--mapos-border,#e5e7eb) !important; border-radius:14px !important;
  padding:14px 16px !important; background:var(--pm-subtle) !important; }
#pm-tv-app .pm-tv-modal-fundo { position:fixed !important; inset:0 !important; z-index:999 !important;
  display:flex !important; align-items:center !important; justify-content:center !important; padding:10px !important; }
#pm-tv-app .pm-tv-modal-fundo[hidden] { display:none !important; }
#pm-tv-app .pm-tv-previa-palco, #pm-tv-app .pm-tv-layout-palco {
  position:relative !important; display:flex !important; width:100% !important; max-width:100% !important;
  aspect-ratio:16/9 !important; height:auto !important; min-height:180px !important;
  overflow:hidden !important; border:1px solid var(--mapos-border,#e5e7eb) !important;
  border-radius:14px !important; margin-inline:auto !important; box-sizing:border-box !important; }
#pm-tv-app .pm-tv-layout-palco { width:min(100%,max(320px,calc((100dvh - 340px) * 16 / 9))) !important; }
#pm-tv-app .pm-tv-previa-caixa { display:flex !important; align-items:center !important;
  justify-content:center !important; min-height:0 !important; min-width:0 !important; }
@media (max-width:640px) {
  #pm-tv-app .pm-tv-grid { grid-template-columns:minmax(0,1fr) !important; }
  #pm-tv-app .pm-tv-card { padding:14px !important; }
  #pm-tv-app .pm-tv-title { font-size:24px !important; }
}
}

/* ---- v1.6.4: biblioteca reutilizável, preview e imagem padrão ---- */
#pm-tv-app .pm-tv-midia-acoes { display:flex; align-items:center; gap:8px; flex-wrap:wrap; margin-top:6px; min-width:0; }
#pm-tv-app .pm-tv-midia-preview { display:inline-flex; align-items:center; gap:8px; min-width:0; font-size:12px; overflow-wrap:anywhere; }
#pm-tv-app .pm-tv-midia-preview img, #pm-tv-app .pm-tv-midia-preview video {
  width:72px; height:44px; object-fit:cover; border-radius:8px;
  border:1px solid var(--mapos-border,#e5e7eb); background:var(--pm-subtle); }
#pm-tv-app .pm-tv-preview-erro { color:var(--pm-danger, #b91c1c); font-weight:600; }
#pm-tv-app #pm-tv-biblioteca-modal { position:fixed; inset:0; z-index:1000;
  background:rgba(10,6,24,.72); display:flex; align-items:center; justify-content:center; padding:10px; }
#pm-tv-app #pm-tv-biblioteca-modal[hidden] { display:none; }
#pm-tv-app .pm-tv-modal-caixa { width:min(920px,100%); max-height:92dvh; overflow:auto;
  background:var(--pm-card); color:var(--pm-text); border:1px solid var(--mapos-border,#e5e7eb);
  border-radius:16px; padding:14px; display:flex; flex-direction:column; gap:10px; box-sizing:border-box; }
#pm-tv-app .pm-tv-modal-topo { display:flex; align-items:center; justify-content:space-between; gap:10px; flex-wrap:wrap; }
#pm-tv-app .pm-tv-biblioteca-modal { grid-template-columns:repeat(auto-fill,minmax(min(150px,100%),1fr)); }
@media (max-width:640px) {
  #pm-tv-app .pm-tv-modal-caixa { padding:10px; max-height:96dvh; }
  #pm-tv-app .pm-tv-midia-preview img, #pm-tv-app .pm-tv-midia-preview video { width:56px; height:36px; }
}

/* ---- v2.0.0: reforço final na MESMA @layer shell do reset da base ----
 * O bloco v1.6.4 (biblioteca/modal) nasceu fora da layer e sem
 * !important: o reset da base v6 derrubava modal, miniaturas e
 * botões novos. Tudo que é crítico volta aqui, escopado nos wrappers,
 * bordas na cor dos botões do tema. Marcador: data-pm-layout="tv-2.0.0". */
@layer shell {
#pm-tv-app .pm-tv-secao[hidden], #pm-tv-app [hidden] { display:none !important; }
#pm-tv-app details, #pm-tv-app fieldset { display:block !important; min-width:0 !important; }
#pm-tv-app summary { display:list-item !important; cursor:pointer !important; font-weight:700 !important; padding:8px 0 !important; }
#pm-tv-app img, #pm-tv-app video, #pm-tv-app canvas { max-width:100% !important; }
#pm-tv-app table { width:100% !important; border-collapse:collapse !important; }
#pm-tv-app th, #pm-tv-app td { padding:10px 12px !important; text-align:left !important; }
#pm-tv-app .pm-tv-tabela-wrap { overflow-x:auto !important; border:1px solid var(--mapos-border,#e5e7eb) !important; border-radius:14px !important; }
#pm-tv-app #pm-tv-biblioteca-modal { position:fixed !important; inset:0 !important; z-index:1000 !important; display:flex !important; align-items:center !important; justify-content:center !important; padding:10px !important; }
#pm-tv-app #pm-tv-biblioteca-modal[hidden] { display:none !important; }
#pm-tv-app .pm-tv-modal-caixa { display:flex !important; flex-direction:column !important; gap:10px !important; width:min(920px,100%) !important; max-height:92dvh !important; overflow:auto !important; padding:14px !important; border:1px solid var(--mapos-border,#e5e7eb) !important; border-radius:16px !important; background:var(--pm-card) !important; color:var(--pm-text) !important; box-sizing:border-box !important; }
#pm-tv-app .pm-tv-midia-acoes { display:flex !important; flex-wrap:wrap !important; gap:8px !important; align-items:center !important; margin-top:6px !important; }
#pm-tv-app .pm-tv-midia-preview { display:inline-flex !important; flex-wrap:wrap !important; gap:8px !important; align-items:center !important; min-width:0 !important; }
#pm-tv-app .pm-tv-midia-preview img, #pm-tv-app .pm-tv-midia-preview video { width:72px !important; height:44px !important; object-fit:cover !important; border:1px solid var(--mapos-border,#e5e7eb) !important; border-radius:8px !important; }
#pm-tv-app .pm-tv-resumo-linha, #pm-tv-app .pm-tv-alert { display:block !important; padding:12px 14px !important; margin:0 0 14px !important; border:1px solid var(--mapos-border,#e5e7eb) !important; border-radius:12px !important; overflow-wrap:anywhere !important; }
#pm-tv-app .pm-tv-resumo-linha:empty { display:none !important; }
@media (max-width:640px) {
  #pm-tv-app .pm-tv-modal-caixa { padding:10px !important; max-height:96dvh !important; }
  #pm-tv-app .pm-tv-abas { overflow-x:auto !important; }
  #pm-tv-app .pm-tv-btn { min-height:44px !important; }
}
}

/* ---- associacao-simples: Inserir (admin) + QR/codigo (TV) ----
 * Reforco na MESMA @layer shell do reset da base, !important escopado,
 * bordas na cor dos botoes do tema (--pm-primary/--mapos-primary).
 * Zero style=, zero script inline: tudo classe + JS externo. */
@layer shell {
#pm-tv-app .pm-tv-inserir-topo { display:flex !important; flex-wrap:wrap !important; gap:12px !important; align-items:center !important; justify-content:space-between !important; }
#pm-tv-app .pm-tv-inserir-topo h3 { margin:0 !important; }
#pm-tv-app .pm-tv-assoc-codigo { font-size:26px !important; letter-spacing:.35em !important; text-align:center !important; font-weight:800 !important; font-variant-numeric:tabular-nums !important; }
#pm-tv-app details.pm-tv-legado { border:1px solid var(--mapos-border,#e5e7eb) !important; border-radius:18px !important; padding:6px 18px 14px !important; margin:0 0 16px !important; background:var(--pm-card) !important; }
#pm-tv-tela .pm-tv-vinculo { position:absolute !important; inset:0 !important; display:flex !important; align-items:center !important; justify-content:center !important; padding:16px !important; overflow:auto !important; }
#pm-tv-tela .pm-tv-vinculo[hidden] { display:none !important; }
#pm-tv-tela .pm-tv-vinculo-card { width:min(560px,100%) !important; max-height:96dvh !important; overflow:auto !important; background:rgba(255,255,255,.98) !important; color:#1f1633 !important; border:1px solid var(--mapos-border,#e5e7eb) !important; border-radius:20px !important; padding:22px !important; box-sizing:border-box !important; text-align:center !important; }
#pm-tv-tela .pm-tv-vinculo-card h1 { font-size:28px !important; margin:0 0 6px !important; }
#pm-tv-tela .pm-tv-vinculo-card p { font-size:16px !important; line-height:1.5 !important; margin:0 0 12px !important; }
#pm-tv-tela .pm-tv-assoc-qr { display:block !important; width:min(260px,70vw) !important; height:auto !important; margin:10px auto !important; background:#fff !important; padding:8px !important; border:1px solid var(--mapos-border,#e5e7eb) !important; border-radius:14px !important; }
#pm-tv-tela .pm-tv-assoc-qr[hidden] { display:none !important; }
#pm-tv-tela .pm-tv-assoc-codigo-grande { display:block !important; font-size:clamp(44px,11vw,76px) !important; font-weight:900 !important; letter-spacing:.22em !important; line-height:1.1 !important; margin:8px 0 !important; font-variant-numeric:tabular-nums !important; overflow-wrap:anywhere !important; }
#pm-tv-tela .pm-tv-assoc-url { display:block !important; font-size:clamp(16px,4vw,24px) !important; font-weight:700 !important; overflow-wrap:anywhere !important; margin:6px 0 12px !important; }
#pm-tv-tela .pm-tv-vinculo-card label { display:block !important; text-align:left !important; font-size:15px !important; font-weight:600 !important; margin:14px 0 6px !important; }
#pm-tv-tela .pm-tv-vinculo-card input { display:block !important; width:100% !important; padding:14px !important; margin:0 !important; border:1px solid var(--mapos-border,#e5e7eb) !important; border-radius:12px !important; background:#fff !important; color:#1f1633 !important; font-size:20px !important; box-sizing:border-box !important; }
#pm-tv-tela .pm-tv-vinculo-btn { display:block !important; width:100% !important; margin-top:16px !important; padding:16px !important; border:1px solid var(--mapos-border,#e5e7eb) !important; border-radius:12px !important; background:var(--mapos-primary,#F37338) !important; color:var(--mapos-on-primary,#1f1633) !important; font-size:18px !important; font-weight:800 !important; cursor:pointer !important; }
#pm-tv-tela .pm-tv-vinculo-alt { display:block !important; width:100% !important; margin-top:10px !important; padding:12px !important; border:1px solid var(--mapos-border,#e5e7eb) !important; border-radius:12px !important; background:transparent !important; color:#1f1633 !important; font-size:15px !important; font-weight:600 !important; cursor:pointer !important; }
#pm-tv-tela .pm-tv-vinculo-card details { text-align:left !important; margin-top:14px !important; }
#pm-tv-tela .pm-tv-vinculo-card summary { cursor:pointer !important; font-weight:700 !important; padding:8px 0 !important; }
@media (max-width:640px) {
  #pm-tv-app .pm-tv-inserir-topo .pm-tv-btn { width:100% !important; min-height:48px !important; }
  #pm-tv-tela .pm-tv-vinculo-card { padding:16px !important; }
}
}

/* ---- v2.0.1: CONTENÇÃO DEFINITIVA dos widgets no palco 16/9 ----
 * Defeito real (admin, campanha padrão): widgets do editor vazavam
 * sobre o admin inteiro ("Bom dia!" gigante sobre o cabeçalho, tags
 * Área principal/Clima/Barra fora do palco). Causa: a contenção
 * dependia só de regras normais fora de camada (.pm-tv-bloco sem
 * escopo nem !important; container-type/position/overflow do palco
 * só no CSS comum) — perdendo essa disputa (reset/utilities da base,
 * CSS velho em cache/deploy parcial), o bloco absoluto se ancorava
 * num ancestral distante e o cqw caía para a viewport (fonte
 * gigante). Correção em duas camadas: (1) este bloco na MESMA
 * @layer shell do reset da base, !important escopado nos palcos;
 * (2) o JS reaplica a contenção via CSSOM com prioridade important
 * e limita x/y/w/h a 0-100% em tickBlocos() — nem folha velha nem
 * coordenada salva fora do palco vazam. Vale p/ editor da campanha,
 * editor de layouts, prévia (terminal/grupo/campanha) e exibição
 * real. Bordas na cor dos botões do tema; responsivo PC+celular.
 * Marcador: data-pm-layout="tv-2.0.1". */
@layer shell {
/* Palco: caixa 16/9 contida, referência do cqw, contexto isolado. */
#pm-tv-app .pm-tv-layout-palco, #pm-tv-app .pm-tv-previa-palco {
  position:relative !important; display:block !important;
  width:100% !important; max-width:100% !important; height:auto !important;
  min-height:0 !important; aspect-ratio:16/9 !important;
  overflow:hidden !important; overflow:clip !important;
  isolation:isolate !important; contain:layout paint !important;
  container-type:inline-size !important; box-sizing:border-box !important;
  margin-inline:auto !important; color:#fff !important;
  background:linear-gradient(135deg,#1e1b4b,#6d28d9 60%,#db2777) !important;
  border:1px solid var(--mapos-border,#e5e7eb) !important; border-radius:14px !important; }
#pm-tv-app .pm-tv-layout-palco {
  width:min(100%,max(240px,calc((100dvh - 340px) * 16 / 9))) !important; }
#pm-tv-app .pm-tv-previa-caixa { container-type:size !important;
  min-height:0 !important; min-width:0 !important; overflow:hidden !important; }
@supports (width:1cqw) {
  #pm-tv-app .pm-tv-previa-palco {
    width:min(100cqw,calc(100cqh * 16 / 9)) !important; }
}
#pm-tv-app .pm-tv-layout-grade, #pm-tv-app .pm-tv-cp-editor,
#pm-tv-app #pm-tv-cp-editor-corpo { min-width:0 !important; max-width:100% !important; }
#pm-tv-app .pm-tv-cp-editor { overflow:clip !important; }
/* Exibição real: camada de blocos presa à tela, cqw da tela. */
#pm-tv-tela { overflow:hidden !important; isolation:isolate !important;
  container-type:inline-size !important; }
#pm-tv-tela .pm-tv-layout-camada { position:absolute !important; inset:0 !important;
  overflow:hidden !important; overflow:clip !important;
  isolation:isolate !important; contain:layout paint !important;
  container-type:inline-size !important; }
#pm-tv-tela .pm-tv-layout-camada[hidden] { display:none !important; }
/* Bloco/widget: absoluto DENTRO do palco, recortado nele. */
#pm-tv-app .pm-tv-layout-palco .pm-tv-bloco,
#pm-tv-app .pm-tv-previa-palco .pm-tv-bloco,
#pm-tv-tela .pm-tv-layout-camada .pm-tv-bloco {
  position:absolute !important; display:flex !important;
  flex-direction:column !important; align-items:center !important;
  justify-content:center !important; text-align:center !important;
  overflow:hidden !important; overflow:clip !important;
  box-sizing:border-box !important; margin:0 !important;
  min-width:0 !important; min-height:0 !important;
  max-width:100% !important; max-height:100% !important;
  padding:1.2cqw 1.6cqw !important; overflow-wrap:anywhere !important; }
#pm-tv-app .pm-tv-layout-palco .pm-tv-bloco[data-alinhamento="esquerda"],
#pm-tv-app .pm-tv-previa-palco .pm-tv-bloco[data-alinhamento="esquerda"],
#pm-tv-tela .pm-tv-layout-camada .pm-tv-bloco[data-alinhamento="esquerda"] {
  align-items:flex-start !important; text-align:left !important; }
#pm-tv-app .pm-tv-layout-palco .pm-tv-bloco[data-alinhamento="direita"],
#pm-tv-app .pm-tv-previa-palco .pm-tv-bloco[data-alinhamento="direita"],
#pm-tv-tela .pm-tv-layout-camada .pm-tv-bloco[data-alinhamento="direita"] {
  align-items:flex-end !important; text-align:right !important; }
#pm-tv-app .pm-tv-bloco[data-tipo="principal"],
#pm-tv-tela .pm-tv-bloco[data-tipo="principal"] { padding:0 !important; }
#pm-tv-app .pm-tv-bloco[data-tipo="barra"],
#pm-tv-tela .pm-tv-bloco[data-tipo="barra"] {
  flex-direction:row !important; justify-content:space-between !important;
  flex-wrap:nowrap !important; gap:2cqw !important; padding:.6cqw 2cqw !important; }
#pm-tv-app .pm-tv-bloco[data-tipo="midia"],
#pm-tv-tela .pm-tv-bloco[data-tipo="midia"] { padding:0 !important; }
/* Fontes sempre em cqw DO PALCO (nunca da viewport), texto recortado. */
#pm-tv-app .pm-tv-bloco .pm-tv-bloco-titulo,
#pm-tv-tela .pm-tv-bloco .pm-tv-bloco-titulo {
  font-size:calc(3.4cqw * var(--pm-fonte,1)) !important; font-weight:800 !important;
  line-height:1.15 !important; max-width:100% !important;
  overflow:hidden !important; overflow-wrap:anywhere !important; }
#pm-tv-app .pm-tv-bloco .pm-tv-bloco-texto,
#pm-tv-tela .pm-tv-bloco .pm-tv-bloco-texto {
  font-size:calc(2.2cqw * var(--pm-fonte,1)) !important; line-height:1.3 !important;
  max-width:100% !important; max-height:100% !important;
  overflow:hidden !important; overflow-wrap:anywhere !important; }
#pm-tv-app .pm-tv-bloco .pm-tv-bloco-empresa,
#pm-tv-tela .pm-tv-bloco .pm-tv-bloco-empresa {
  font-size:calc(3.4cqw * var(--pm-fonte,1)) !important; font-weight:800 !important;
  line-height:1.15 !important; max-width:100% !important;
  overflow:hidden !important; overflow-wrap:anywhere !important; }
#pm-tv-app .pm-tv-bloco .pm-tv-bloco-saudacao,
#pm-tv-tela .pm-tv-bloco .pm-tv-bloco-saudacao {
  font-size:calc(5.2cqw * var(--pm-fonte,1)) !important; font-weight:800 !important;
  line-height:1.1 !important; max-width:100% !important;
  overflow:hidden !important; overflow-wrap:anywhere !important; }
#pm-tv-app .pm-tv-bloco .pm-tv-bloco-preco,
#pm-tv-tela .pm-tv-bloco .pm-tv-bloco-preco {
  font-size:calc(5cqw * var(--pm-fonte,1)) !important; font-weight:800 !important;
  line-height:1.1 !important; max-width:100% !important; overflow:hidden !important; }
#pm-tv-app .pm-tv-bloco .pm-tv-bloco-relogio,
#pm-tv-tela .pm-tv-bloco .pm-tv-bloco-relogio {
  font-size:calc(7cqw * var(--pm-fonte,1)) !important; font-weight:800 !important;
  line-height:1 !important; max-width:100% !important; overflow:hidden !important; }
#pm-tv-app .pm-tv-bloco .pm-tv-bloco-data,
#pm-tv-tela .pm-tv-bloco .pm-tv-bloco-data {
  font-size:calc(2.2cqw * var(--pm-fonte,1)) !important;
  max-width:100% !important; overflow:hidden !important; overflow-wrap:anywhere !important; }
#pm-tv-app .pm-tv-bloco .pm-tv-bloco-clima,
#pm-tv-tela .pm-tv-bloco .pm-tv-bloco-clima {
  font-size:calc(2.6cqw * var(--pm-fonte,1)) !important; font-weight:700 !important;
  line-height:1.25 !important; max-width:100% !important;
  overflow:hidden !important; overflow-wrap:anywhere !important; }
#pm-tv-app .pm-tv-bloco .pm-tv-bloco-rotulo,
#pm-tv-tela .pm-tv-bloco .pm-tv-bloco-rotulo {
  font-size:calc(1.6cqw * var(--pm-fonte,1)) !important; font-weight:700 !important; }
#pm-tv-app .pm-tv-bloco .pm-tv-bloco-lista,
#pm-tv-tela .pm-tv-bloco .pm-tv-bloco-lista {
  font-size:calc(1.9cqw * var(--pm-fonte,1)) !important; line-height:1.3 !important;
  width:100% !important; max-height:100% !important; overflow:hidden !important;
  margin:0 !important; padding:0 !important; list-style:none !important; }
#pm-tv-app .pm-tv-bloco[data-tipo="barra"] .pm-tv-barra-parte,
#pm-tv-tela .pm-tv-bloco[data-tipo="barra"] .pm-tv-barra-parte {
  display:flex !important; align-items:center !important; gap:1.2cqw !important;
  min-width:0 !important; max-width:100% !important; overflow:hidden !important; }
#pm-tv-app .pm-tv-bloco[data-tipo="barra"] .pm-tv-barra-parte > *,
#pm-tv-tela .pm-tv-bloco[data-tipo="barra"] .pm-tv-barra-parte > * {
  white-space:nowrap !important; overflow:hidden !important;
  text-overflow:ellipsis !important; min-width:0 !important; }
#pm-tv-app .pm-tv-bloco[data-tipo="barra"] .pm-tv-bloco-relogio,
#pm-tv-tela .pm-tv-bloco[data-tipo="barra"] .pm-tv-bloco-relogio {
  font-size:calc(3.6cqw * var(--pm-fonte,1)) !important; flex:0 0 auto !important; }
#pm-tv-app .pm-tv-bloco[data-tipo="barra"] .pm-tv-bloco-data,
#pm-tv-app .pm-tv-bloco[data-tipo="barra"] .pm-tv-bloco-clima,
#pm-tv-tela .pm-tv-bloco[data-tipo="barra"] .pm-tv-bloco-data,
#pm-tv-tela .pm-tv-bloco[data-tipo="barra"] .pm-tv-bloco-clima {
  font-size:calc(2cqw * var(--pm-fonte,1)) !important; }
#pm-tv-app .pm-tv-bloco[data-tipo="barra"] .pm-tv-bloco-titulo,
#pm-tv-tela .pm-tv-bloco[data-tipo="barra"] .pm-tv-bloco-titulo {
  font-size:calc(2.4cqw * var(--pm-fonte,1)) !important; }
#pm-tv-app .pm-tv-bloco img, #pm-tv-app .pm-tv-bloco video,
#pm-tv-tela .pm-tv-bloco img, #pm-tv-tela .pm-tv-bloco video {
  max-width:100% !important; max-height:100% !important; }
#pm-tv-app .pm-tv-bloco img.pm-tv-bloco-midia,
#pm-tv-app .pm-tv-bloco video.pm-tv-bloco-midia,
#pm-tv-tela .pm-tv-bloco img.pm-tv-bloco-midia,
#pm-tv-tela .pm-tv-bloco video.pm-tv-bloco-midia {
  width:100% !important; height:100% !important; object-fit:cover !important; }
/* Tag/alça do editor: dentro do bloco (recortadas por ele). */
#pm-tv-app .pm-tv-bloco-tag { position:absolute !important; top:4px !important;
  left:4px !important; max-width:calc(100% - 8px) !important;
  overflow:hidden !important; white-space:nowrap !important;
  text-overflow:ellipsis !important; padding:2px 8px !important;
  border-radius:999px !important; background:rgba(10,6,24,.72) !important;
  color:#fff !important; font-size:11px !important; font-weight:700 !important;
  pointer-events:none !important; }
#pm-tv-app .pm-tv-bloco-alca { position:absolute !important; right:0 !important;
  bottom:0 !important; width:26px !important; height:26px !important;
  max-width:100% !important; max-height:100% !important; }
/* Prévia: conteúdo principal preso ao palco da prévia. */
#pm-tv-app .pm-tv-previa-principal { position:absolute !important; inset:0 !important;
  display:flex !important; align-items:center !important;
  justify-content:center !important; text-align:center !important;
  padding:2cqw !important; box-sizing:border-box !important;
  overflow:hidden !important; overflow:clip !important; max-width:100% !important; }
#pm-tv-app .pm-tv-previa-principal > div { max-width:100% !important;
  max-height:100% !important; min-width:0 !important; overflow:hidden !important; }
#pm-tv-app .pm-tv-previa-titulo { font-size:5cqw !important; max-width:100% !important;
  overflow:hidden !important; overflow-wrap:anywhere !important; }
#pm-tv-app .pm-tv-previa-texto { font-size:2.9cqw !important; max-width:100% !important;
  overflow:hidden !important; overflow-wrap:anywhere !important; }
#pm-tv-app .pm-tv-previa-relogio { font-size:10cqw !important; max-width:100% !important;
  overflow:hidden !important; }
@media (max-width:640px) {
  #pm-tv-app .pm-tv-layout-palco, #pm-tv-app .pm-tv-previa-palco {
    width:100% !important; border-radius:10px !important; }
  /* Celular: modal sem altura fixa — caixa sem contenção de tamanho,
   * senão a altura colapsa e o palco da prévia some. */
  #pm-tv-app .pm-tv-previa-caixa { container-type:normal !important;
    width:100% !important; flex:0 0 auto !important; }
  #pm-tv-app .pm-tv-bloco-alca { width:34px !important; height:34px !important; }
}
}

/* ---- v2.0.1: demonstração da voz (central de configurações) ----
 * centralPreview nas seções de chamada: frase editável + Ouvir com
 * voz/velocidade/volume dos campos da seção. Mesmo @layer shell,
 * bordas na cor dos botões do tema, responsivo sem rolagem. */
@layer shell {
#pm-tv-app[data-pagina="central-voz"] { max-width:100% !important;
  padding:0 !important; margin:0 !important; min-width:0 !important; }
#pm-tv-app .pm-tv-voz-demo { display:grid !important; gap:10px !important;
  min-width:0 !important; max-width:100% !important;
  border:1px solid var(--mapos-border,#e5e7eb) !important; border-radius:14px !important;
  padding:14px !important; background:var(--pm-subtle) !important;
  box-sizing:border-box !important; }
#pm-tv-app .pm-tv-voz-demo .pm-tv-actions { display:flex !important;
  flex-wrap:wrap !important; gap:10px !important; align-items:center !important;
  margin-top:0 !important; }
@media (max-width:640px) {
  #pm-tv-app .pm-tv-voz-demo { padding:12px !important; }
  #pm-tv-app .pm-tv-voz-demo .pm-tv-btn { min-height:44px !important; }
}
}

/* ---- v2.0.2: ouvir os sons (central + admin) ----
 * centralPreview nas seções de chamada/supervisor: um botão de
 * prévia por som (sino/campainha/alerta/suave) no volume do campo da
 * seção; no admin, os mesmos botões ao lado do seletor da mensagem.
 * Mesmo @layer shell, bordas na cor dos botões do tema, responsivo
 * PC/celular sem rolagem (botões quebram de linha, alvo >=44px). */
@layer shell {
#pm-tv-app[data-pagina="central-som"] { max-width:100% !important;
  padding:0 !important; margin:0 !important; min-width:0 !important; }
#pm-tv-app .pm-tv-som-demo { display:grid !important; gap:10px !important;
  min-width:0 !important; max-width:100% !important;
  border:1px solid var(--mapos-border,#e5e7eb) !important; border-radius:14px !important;
  padding:14px !important; background:var(--pm-subtle) !important;
  box-sizing:border-box !important; }
#pm-tv-app .pm-tv-som-demo .pm-tv-actions,
#pm-tv-app .pm-tv-som-previa { display:flex !important;
  flex-wrap:wrap !important; gap:10px !important; align-items:center !important;
  margin-top:0 !important; min-width:0 !important; }
#pm-tv-app .pm-tv-som-previa { margin-top:12px !important; }
#pm-tv-app .pm-tv-btn.pm-tv-som-selecionado {
  border-color:var(--mapos-border,#e5e7eb) !important;
  background:var(--pm-primary-tint) !important;
  box-shadow:inset 0 0 0 1.5px var(--pm-primary) !important;
  font-weight:800 !important; }
@media (max-width:640px) {
  #pm-tv-app .pm-tv-som-demo { padding:12px !important; }
  #pm-tv-app .pm-tv-som-demo .pm-tv-btn,
  #pm-tv-app .pm-tv-som-previa .pm-tv-btn { min-height:44px !important;
    flex:1 1 auto !important; }
}
}

/* ---- v2.0.3: selo de versão + autochecagem de layout (fail-safe) ----
 * Defeito repetido no servidor: layout "do mesmo jeito" após importar
 * correção — sem selo visível não dava para saber se a base estava com
 * view/JS/CSS novos, velhos em cache ou deploy só no catálogo. Agora:
 * assets com ?v=filemtime (cache nunca serve arquivo velho após
 * reimplantar), selo "TV vX · layout tv-X" no cabeçalho do admin e
 * autochecagem no JS (computed style do palco + versão HTML x JS):
 * se a contenção não estiver aplicada, os widgets são OCULTADOS
 * (.pm-tv-layout-quebrado) e um alerta vermelho explica o passo —
 * widget nunca mais vaza sobre o admin, mesmo com CSS velho.
 * Marcador: data-pm-layout="tv-2.0.3". */
@layer shell {
#pm-tv-app .pm-tv-versao-selo { display:inline-flex !important; align-items:center !important;
  padding:6px 12px !important; margin:10px 0 0 !important; border-radius:999px !important;
  border:1.5px solid rgba(255,255,255,.75) !important; background:rgba(10,6,24,.45) !important;
  color:#fff !important; font-size:13px !important; font-weight:800 !important;
  overflow-wrap:anywhere !important; }
#pm-tv-app .pm-tv-layout-alerta { display:block !important; padding:14px 16px !important;
  margin:0 0 14px !important; border:2px solid #b31818 !important; border-radius:14px !important;
  background:#fdecec !important; color:#7f1d1d !important; font-size:15px !important;
  font-weight:700 !important; line-height:1.5 !important; overflow-wrap:anywhere !important; }
#pm-tv-app .pm-tv-layout-alerta[hidden] { display:none !important; }
#pm-tv-app .pm-tv-layout-quebrado .pm-tv-bloco { display:none !important; }
#pm-tv-app .pm-tv-layout-quebrado::after {
  content:"Layout não aplicado nesta base — widgets ocultados para não vazar sobre a tela. Reimplante a TV pelo Painel (Aplicar nas bases marcadas).";
  position:absolute !important; inset:0 !important; display:flex !important;
  align-items:center !important; justify-content:center !important; text-align:center !important;
  padding:16px !important; color:#fff !important; font-size:15px !important;
  font-weight:700 !important; line-height:1.5 !important; }
@media (max-width:640px) {
  #pm-tv-app .pm-tv-versao-selo { font-size:12px !important; }
  #pm-tv-app .pm-tv-layout-alerta { font-size:14px !important; padding:12px !important; }
}
}

/* ---- v2.0.4: polimento final do admin (captura do Edgar) ----
 * Contadores grudados: o reforço v2.0.0 punha .pm-tv-resumo-linha em
 * display:block e matava o gap do flex. Abas cortadas: flex-wrap:nowrap
 * + overflow-x:auto. Formulário solto: h3 com margem de topo e grade
 * alinhada embaixo. Agora: contadores em chips com respiro, abas que
 * quebram de linha (sem rolagem lateral), grade alinhada no topo e
 * espaçamentos consistentes. Mesmo @layer shell, bordas na cor dos
 * botões do tema. Marcador: data-pm-layout="tv-2.0.4". */
@layer shell {
#pm-tv-app { max-width:100% !important; overflow-x:clip !important;
  padding:8px 6px 36px !important; }
#pm-tv-app .pm-tv-header { display:grid !important;
  grid-template-columns:minmax(0,1fr) auto !important; gap:12px 18px !important;
  align-items:center !important; }
#pm-tv-app .pm-tv-header-acoes { display:flex !important; flex-wrap:wrap !important;
  gap:10px !important; justify-content:flex-end !important; }
#pm-tv-app .pm-tv-sub { max-width:72ch !important; }
/* Contadores: chips legíveis, nunca grudados. */
#pm-tv-app .pm-tv-resumo-linha { display:flex !important; flex-wrap:wrap !important;
  gap:8px !important; align-items:center !important; padding:10px 12px !important;
  margin:0 0 14px !important; border:1px solid var(--mapos-border,#e5e7eb) !important;
  border-radius:14px !important; background:var(--pm-card) !important; }
#pm-tv-app .pm-tv-resumo-linha > span { display:inline-flex !important;
  align-items:center !important; gap:6px !important; padding:6px 12px !important;
  border:1px solid var(--mapos-border,#e5e7eb) !important; border-radius:999px !important;
  background:var(--pm-subtle) !important; color:var(--pm-muted) !important;
  font-size:14px !important; line-height:1.3 !important; white-space:nowrap !important; }
#pm-tv-app .pm-tv-resumo-linha > span strong { color:var(--pm-text) !important;
  font-size:16px !important; font-variant-numeric:tabular-nums !important; }
/* Abas: quebram de linha, sem corte nem rolagem lateral. */
#pm-tv-app .pm-tv-abas { position:static !important; display:flex !important;
  flex-wrap:wrap !important; overflow:visible !important; gap:8px !important;
  padding:0 !important; margin:0 0 16px !important; background:transparent !important; }
#pm-tv-app .pm-tv-aba { flex:1 1 150px !important; min-width:0 !important;
  white-space:normal !important; text-align:center !important;
  padding:11px 14px !important; line-height:1.25 !important; }
#pm-tv-app .pm-tv-aba-destaque { flex:1 1 190px !important; font-size:16px !important; }
#pm-tv-app .pm-tv-aba-separador { flex:1 1 100% !important; align-self:center !important;
  color:var(--pm-muted) !important; font-size:12px !important; font-weight:800 !important;
  letter-spacing:.12em !important; text-transform:uppercase !important;
  margin:4px 2px 0 !important; }
/* Cards e formulário: grade alinhada, respiro consistente. */
#pm-tv-app .pm-tv-card { padding:20px !important; margin:0 0 16px !important; }
#pm-tv-app .pm-tv-card > h3:first-child, #pm-tv-app .pm-tv-card h3 { margin:0 0 8px !important; }
#pm-tv-app .pm-tv-card h3:not(:first-child) { margin:20px 0 10px !important; }
#pm-tv-app .pm-tv-muted { margin:0 0 14px !important; line-height:1.55 !important; }
#pm-tv-app .pm-tv-grid { align-items:start !important; gap:14px 16px !important; }
#pm-tv-app .pm-tv-grid > div { min-width:0 !important; }
#pm-tv-app .pm-tv-visualizar-linha { display:grid !important;
  grid-template-columns:minmax(0,1fr) auto minmax(0,1fr) auto !important;
  gap:12px !important; align-items:end !important; }
#pm-tv-app .pm-tv-visualizar-linha > div { min-width:0 !important; }
#pm-tv-app .pm-tv-visualizar-linha .pm-tv-btn { white-space:nowrap !important; }
#pm-tv-app .pm-tv-actions { display:flex !important; flex-wrap:wrap !important;
  gap:10px !important; margin-top:16px !important; }
#pm-tv-app .pm-tv-tabela-wrap { overflow-x:visible !important; }
#pm-tv-app table { table-layout:fixed !important; }
#pm-tv-app th, #pm-tv-app td { overflow-wrap:anywhere !important; }
@media (max-width:900px) {
  #pm-tv-app .pm-tv-header { grid-template-columns:minmax(0,1fr) !important; }
  #pm-tv-app .pm-tv-header-acoes { justify-content:flex-start !important; }
  #pm-tv-app .pm-tv-visualizar-linha { grid-template-columns:minmax(0,1fr) !important;
    align-items:stretch !important; }
  #pm-tv-app .pm-tv-visualizar-linha .pm-tv-btn { width:100% !important; }
}
@media (max-width:640px) {
  #pm-tv-app .pm-tv-card { padding:14px !important; }
  #pm-tv-app .pm-tv-aba, #pm-tv-app .pm-tv-aba-destaque { flex:1 1 44% !important;
    min-height:46px !important; }
  #pm-tv-app .pm-tv-resumo-linha > span { white-space:normal !important; }
  #pm-tv-app .pm-tv-header-acoes .pm-tv-btn { flex:1 1 auto !important; }
}
}

/* ---- v2.1.0: admin básico e limpo (pedido do Edgar) ----
 * Editor de layout/widgets e aba Layouts fora da tela (backend e
 * dados preservados; exibição/prévia seguem usando layout salvo).
 * Abas menores em grade que quebra linha (sem pílula gigante, sem
 * rolagem lateral), contadores discretos sem chips, cards e
 * formulários alinhados e compactos, prévia contida. Mesmo
 * @layer shell do reset da base, bordas na cor dos botões do tema,
 * responsivo PC + celular. Marcador: data-pm-layout="tv-2.1.0". */
@layer shell {
#pm-tv-app { max-width:1100px !important; padding:8px 6px 32px !important;
  overflow-x:clip !important; }
#pm-tv-app .pm-tv-header { padding:14px 16px !important; margin:6px 0 12px !important;
  border-radius:14px !important; gap:10px 16px !important; }
#pm-tv-app .pm-tv-title { font-size:22px !important; line-height:1.2 !important; }
#pm-tv-app .pm-tv-sub { font-size:13.5px !important; line-height:1.45 !important;
  margin:4px 0 0 !important; max-width:64ch !important; }
#pm-tv-app .pm-tv-versao-selo { padding:3px 9px !important; margin:8px 0 0 !important;
  font-size:11.5px !important; font-weight:700 !important; }
#pm-tv-app .pm-tv-header-acoes .pm-tv-btn { padding:8px 12px !important;
  font-size:13px !important; min-height:40px !important; }
/* Contadores: uma linha discreta, sem chips nem caixa. */
#pm-tv-app .pm-tv-resumo-linha { display:flex !important; flex-wrap:wrap !important;
  gap:4px 16px !important; align-items:baseline !important; padding:2px 4px !important;
  margin:0 0 10px !important; border:0 !important; background:transparent !important;
  color:var(--pm-muted) !important; font-size:13px !important; }
#pm-tv-app .pm-tv-resumo-linha > span { display:inline !important; padding:0 !important;
  border:0 !important; border-radius:0 !important; background:transparent !important;
  color:var(--pm-muted) !important; font-size:13px !important; white-space:normal !important; }
#pm-tv-app .pm-tv-resumo-linha > span strong { color:var(--pm-text) !important;
  font-size:13.5px !important; }
/* Abas: grade que quebra linha, botões menores, sem rolagem lateral. */
#pm-tv-app .pm-tv-abas { position:static !important; display:grid !important;
  grid-template-columns:repeat(auto-fit,minmax(min(138px,100%),1fr)) !important;
  gap:6px !important; padding:0 !important; margin:0 0 14px !important;
  overflow:visible !important; background:transparent !important; }
#pm-tv-app .pm-tv-aba { display:inline-flex !important; align-items:center !important;
  justify-content:center !important; gap:5px !important; min-width:0 !important;
  min-height:40px !important; padding:8px 10px !important; border-radius:10px !important;
  border:1px solid var(--mapos-border,#e5e7eb) !important; background:var(--pm-card) !important;
  color:var(--pm-text) !important; font-size:13.5px !important; font-weight:700 !important;
  line-height:1.2 !important; text-align:center !important; white-space:normal !important;
  overflow-wrap:anywhere !important; }
#pm-tv-app .pm-tv-aba[aria-selected="true"] { background:var(--pm-primary) !important;
  color:var(--pm-on-primary) !important; }
#pm-tv-app .pm-tv-aba .pm-tv-aba-cont { font-size:11.5px !important; font-weight:600 !important;
  opacity:.72 !important; }
/* Cards/formulários: alinhados, compactos, sem texto solto. */
#pm-tv-app .pm-tv-card { padding:16px !important; margin:0 0 14px !important;
  border-radius:14px !important; }
#pm-tv-app .pm-tv-card h3 { font-size:17px !important; margin:0 0 6px !important; }
#pm-tv-app .pm-tv-card h3:not(:first-child) { margin:16px 0 8px !important; }
#pm-tv-app .pm-tv-muted { font-size:13.5px !important; line-height:1.5 !important;
  margin:0 0 10px !important; }
#pm-tv-app .pm-tv-grid { gap:12px 14px !important; align-items:start !important;
  grid-template-columns:repeat(auto-fit,minmax(min(210px,100%),1fr)) !important; }
#pm-tv-app .pm-tv-grid > div { min-width:0 !important; }
#pm-tv-app label { font-size:13.5px !important; margin:0 0 5px !important; }
#pm-tv-app input:not([type="checkbox"]):not([type="radio"]):not([type="color"]):not([type="range"]):not([type="file"]),
#pm-tv-app select, #pm-tv-app textarea { padding:9px 11px !important;
  font-size:15px !important; border-radius:9px !important; }
#pm-tv-app .pm-tv-btn { padding:9px 14px !important; border-radius:10px !important;
  font-size:13.5px !important; min-height:40px !important; }
#pm-tv-app .pm-tv-btn-sm { padding:7px 10px !important; font-size:12.5px !important;
  min-height:36px !important; }
#pm-tv-app .pm-tv-actions { gap:8px !important; margin-top:14px !important; }
#pm-tv-app .pm-tv-playlist, #pm-tv-app .pm-tv-item, #pm-tv-app .pm-tv-msg-item,
#pm-tv-app .pm-tv-kpi, #pm-tv-app .pm-tv-qr { padding:12px 14px !important;
  border-radius:12px !important; }
#pm-tv-app .pm-tv-kpis { gap:10px !important; margin:10px 0 !important; }
#pm-tv-app .pm-tv-kpi-valor { font-size:20px !important; }
#pm-tv-app .pm-tv-visualizar-linha { display:grid !important;
  grid-template-columns:minmax(0,1fr) auto minmax(0,1fr) auto !important;
  gap:10px !important; align-items:end !important; }
#pm-tv-app .pm-tv-duas { gap:14px !important; }
#pm-tv-app details.pm-tv-legado { padding:4px 16px 12px !important;
  border-radius:14px !important; }
/* Prévia contida: nunca passa da viewport, sem rolagem lateral. */
#pm-tv-app .pm-tv-modal { width:min(920px,100%) !important;
  max-height:calc(100dvh - 20px) !important; overflow:hidden !important; }
#pm-tv-app .pm-tv-previa-palco { max-width:100% !important; }
@media (max-width:900px) {
  #pm-tv-app .pm-tv-visualizar-linha { grid-template-columns:minmax(0,1fr) !important;
    align-items:stretch !important; }
  #pm-tv-app .pm-tv-visualizar-linha .pm-tv-btn { width:100% !important; }
}
@media (max-width:640px) {
  #pm-tv-app { padding:6px 2px 28px !important; }
  #pm-tv-app .pm-tv-title { font-size:20px !important; }
  #pm-tv-app .pm-tv-abas { grid-template-columns:repeat(2,minmax(0,1fr)) !important; }
  #pm-tv-app .pm-tv-aba { min-height:42px !important; font-size:13px !important;
    padding:8px 6px !important; }
  #pm-tv-app .pm-tv-card { padding:13px !important; }
  #pm-tv-app .pm-tv-grid { grid-template-columns:minmax(0,1fr) !important; }
  #pm-tv-app .pm-tv-header-acoes .pm-tv-btn { flex:1 1 auto !important; }
  #pm-tv-app .pm-tv-btn { min-height:42px !important; }
}
}

/* ---- v2.1.5: secoes dentro do wrapper + JS resiliente ----
 * Causa raiz do admin sem formatacao/botoes mortos (relato do Edgar):
 * um </div> excedente apos a secao Dispositivos fechava o #pm-tv-app
 * no meio da pagina — Grupos/Campanhas/Playlists/Midia/Mensagem/
 * Avisos ficavam FORA do wrapper: CSS escopado nao aplicava e o JS
 * das abas (app.querySelectorAll) nunca desocultava essas secoes.
 * Correcao estrutural na view + autochecagem no JS (secao fora do
 * wrapper = alerta visivel). Contadores com respiro maior e alerta
 * "JS nao carregou" (aparece so se o JS externo nao rodar em ~5s;
 * o JS o oculta ao iniciar). Mesmo @layer shell, bordas na cor dos
 * botoes do tema, PC+celular sem rolagem lateral.
 * Marcador: data-pm-layout="tv-1.0.1". */
@layer shell {
#pm-tv-app .pm-tv-resumo-linha { gap:6px 22px !important; }
#pm-tv-app .pm-tv-resumo-linha > span strong { margin-right:4px !important; }
#pm-tv-app .pm-tv-aba .pm-tv-aba-cont { margin-left:2px !important; }
#pm-tv-app .pm-tv-js-alerta { display:block !important; padding:14px 16px !important;
  margin:0 0 14px !important; border:2px solid #b31818 !important;
  border-radius:14px !important; background:#fdecec !important;
  color:#7f1d1d !important; font-size:15px !important; font-weight:700 !important;
  line-height:1.5 !important; overflow-wrap:anywhere !important;
  opacity:0 !important; visibility:hidden !important;
  animation:pm-tv-js-alerta 0s linear 5s forwards !important; }
#pm-tv-app .pm-tv-js-alerta[hidden] { display:none !important; }
@keyframes pm-tv-js-alerta { to { opacity:1; visibility:visible; } }
@media (max-width:640px) {
  #pm-tv-app .pm-tv-resumo-linha { gap:4px 14px !important; }
  #pm-tv-app .pm-tv-js-alerta { font-size:14px !important; padding:12px !important; }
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
  #pm-tv-app { max-width:100% !important; overflow-x:clip !important; }
  #pm-tv-app table { max-width:100% !important; }
  #pm-tv-app td, #pm-tv-app th { overflow-wrap:anywhere !important; }
  @media (max-width:640px) {
    #pm-tv-app table { font-size:13px !important; }
    #pm-tv-app td, #pm-tv-app th { padding:6px 6px !important; }
    #pm-tv-app h2 { font-size:22px !important; }
  }
}
}
@media print {
  [data-pm-enxuta-oculto="1"] { display:revert !important; }
  .pm-enxuta-mais { display:none !important; }
}
@media screen { @layer shell {
  #pm-tv-app .pm-tv-itens-det > summary { cursor:pointer !important; min-height:44px !important; padding:10px 4px !important; font-weight:600 !important; }
} }

/* ---- Editor de layout (aba Layout): modelo 16:9 com área principal,
 * coluna lateral e rodapé fino; widgets arrastáveis entre regiões e
 * reordenáveis dentro delas. Região não existe no formato salvo:
 * o editor mapeia região+ordem+peso para x/y/w/h (%) sem sobreposição.
 * Mesmo @layer shell, bordas na cor dos botões do tema, PC+celular
 * sem rolagem lateral nem sobreposição do palco. */
@layer shell {
#pm-tv-app .pm-tv-lay-grade { display:grid !important; grid-template-columns:minmax(0,1fr) 300px !important;
  gap:16px !important; align-items:start !important; min-width:0 !important; }
#pm-tv-app .pm-tv-lay-palco { width:100% !important; max-width:100% !important; }
#pm-tv-app .pm-tv-lay-regiao { position:absolute !important; box-sizing:border-box !important;
  border:1.5px dashed rgba(255,255,255,.45) !important; pointer-events:none !important;
  z-index:0 !important; }
#pm-tv-app .pm-tv-lay-regiao[data-regiao="principal"] { left:0 !important; top:0 !important; width:74% !important; height:88% !important; }
#pm-tv-app .pm-tv-lay-regiao[data-regiao="lateral"] { left:74% !important; top:0 !important; width:26% !important; height:88% !important; }
#pm-tv-app .pm-tv-lay-regiao[data-regiao="rodape"] { left:0 !important; top:88% !important; width:100% !important; height:12% !important; }
#pm-tv-app .pm-tv-lay-regiao.alvo { border:1px solid var(--mapos-border,#e5e7eb) !important;
  background:rgba(255,255,255,.14) !important; }
#pm-tv-app .pm-tv-lay-regiao-rotulo { position:absolute !important; right:4px !important; bottom:3px !important;
  padding:1px 8px !important; border-radius:999px !important; background:rgba(10,6,24,.55) !important;
  color:#fff !important; font-size:10.5px !important; font-weight:700 !important; letter-spacing:.02em !important; }
#pm-tv-app .pm-tv-lay-palco .pm-tv-bloco { touch-action:none !important; z-index:1; }
#pm-tv-app .pm-tv-lay-palco .pm-tv-bloco.arrastando { opacity:.45 !important; }
#pm-tv-app .pm-tv-lay-palco .pm-tv-bloco.antes { box-shadow:inset 0 4px 0 var(--pm-primary) !important; }
#pm-tv-app .pm-tv-lay-palco .pm-tv-bloco.depois { box-shadow:inset 0 -4px 0 var(--pm-primary) !important; }
#pm-tv-app .pm-tv-lay-palco .pm-tv-bloco.antes-lado { box-shadow:inset 4px 0 0 var(--pm-primary) !important; }
#pm-tv-app .pm-tv-lay-palco .pm-tv-bloco.depois-lado { box-shadow:inset -4px 0 0 var(--pm-primary) !important; }
#pm-tv-app .pm-tv-lay-palco .pm-tv-bloco:focus-visible { outline:3px solid var(--pm-ring) !important; outline-offset:-3px !important; }
#pm-tv-app .pm-tv-lay-paleta { display:flex !important; flex-wrap:wrap !important; gap:6px !important; margin:10px 0 !important; }
#pm-tv-app .pm-tv-lay-chip { display:inline-flex !important; align-items:center !important; gap:5px !important;
  padding:7px 12px !important; min-height:36px !important; border-radius:999px !important;
  border:1px solid var(--mapos-border,#e5e7eb) !important; background:var(--pm-card) !important;
  color:var(--pm-text) !important; font-size:12.5px !important; font-weight:700 !important;
  cursor:grab !important; touch-action:none !important; user-select:none !important; -webkit-user-select:none !important; }
#pm-tv-app .pm-tv-lay-chip:active { cursor:grabbing !important; }
#pm-tv-app .pm-tv-lay-chip:disabled { opacity:.45 !important; cursor:not-allowed !important; }
#pm-tv-app .pm-tv-lay-props { display:grid !important; gap:10px !important; min-width:0 !important;
  border:1px solid var(--mapos-border,#e5e7eb) !important; border-radius:14px !important;
  padding:14px !important; background:var(--pm-subtle) !important; }
#pm-tv-app .pm-tv-lay-props h4 { margin:0 !important; font-size:15px !important; overflow-wrap:anywhere !important; }
#pm-tv-app .pm-tv-lay-props .pm-tv-grid { grid-template-columns:repeat(auto-fit,minmax(min(130px,100%),1fr)) !important; }
#pm-tv-app .pm-tv-lay-acoes { display:flex !important; flex-wrap:wrap !important; gap:6px !important; }
#pm-tv-app .pm-tv-lay-acoes .pm-tv-btn[aria-pressed="true"] { background:var(--pm-primary) !important;
  color:var(--pm-on-primary) !important; border-color:var(--mapos-border,#e5e7eb) !important; }
#pm-tv-app input[type="range"].pm-tv-lay-faixa { padding:0 !important; accent-color:var(--pm-primary) !important; }
#pm-tv-app .pm-tv-lay-item.sel { outline:2.5px solid var(--pm-primary) !important; outline-offset:-2px !important; }
.pm-tv-lay-ghost { position:fixed !important; z-index:1001 !important; pointer-events:none !important;
  padding:8px 14px !important; border-radius:10px !important; border:2px solid #F37338 !important;
  background:rgba(10,6,24,.88) !important; color:#fff !important; font-size:13px !important;
  font-weight:700 !important; font-family:Rubik,-apple-system,system-ui,sans-serif !important;
  transform:translate(-50%,-130%) !important; white-space:nowrap !important; }
@media (max-width:900px) {
  #pm-tv-app .pm-tv-lay-grade { grid-template-columns:minmax(0,1fr) !important; }
}
@media (max-width:640px) {
  #pm-tv-app .pm-tv-lay-chip { padding:7px 10px !important; font-size:12px !important; }
  #pm-tv-app .pm-tv-lay-regiao-rotulo { font-size:9.5px !important; padding:0 6px !important; }
  #pm-tv-app .pm-tv-lay-props { padding:12px !important; }
}
}
</style>
<script defer src="<?= base_url('tv/asset_js') ?>?v=<?= is_file(APPPATH . '../assets/js/pm_tv_exibicao.js') ? (string)filemtime(APPPATH . '../assets/js/pm_tv_exibicao.js') : '215' ?>"></script>
<script defer src="<?= base_url('assets/js/pm_tv_exibicao.js') ?>?v=<?= is_file(APPPATH . '../assets/js/pm_tv_exibicao.js') ? (string)filemtime(APPPATH . '../assets/js/pm_tv_exibicao.js') : '215' ?>"></script>

<style nonce="<?= function_exists('segurancaNonceAtual') ? e(segurancaNonceAtual()) : '' ?>">
/* EXIBICAO TV - modelo limpo em regioes (principal/lateral/rodape),
 * CSS simples p/ navegador precario de TV antiga: posicao absoluta
 * em %, float, table-cell, px com reforco vw; SEM grid/flex/clamp/
 * cqw/container queries. Bloco proprio DEPOIS do CSS compartilhado
 * (fonte unica do admin) - a sincronizacao daquele CSS nao apaga
 * este. Zero style= (CSP): tudo classe; JS externo pm_tv_exibicao. */
html.pm-tv-tela-html, html.pm-tv-tela-html body { margin:0 !important; padding:0 !important; height:100% !important; background:#14102e !important; overflow:hidden !important; }
#pm-tv-tela { position:fixed !important; top:0 !important; left:0 !important; right:0 !important; bottom:0 !important; width:auto !important; height:auto !important; overflow:hidden !important; color:#ffffff !important; background-color:#241a4d !important; background-image:linear-gradient(135deg,#1e1b4b 0%,#6d28d9 60%,#db2777 130%) !important; font-family:Arial,Helvetica,sans-serif !important; }
#pm-tv-tela [hidden] { display:none !important; }
#pm-tv-tela .pm-tv-corpo { position:absolute !important; top:0 !important; left:0 !important; right:0 !important; bottom:44px !important; overflow:hidden !important; }
#pm-tv-tela .pm-tv-corpo.pm-tv-sem-rodape { bottom:0 !important; }
/* Principal: campanha/playlist (ou associacao) */
#pm-tv-tela .pm-tv-principal { position:absolute !important; top:0 !important; left:0 !important; bottom:0 !important; width:74% !important; overflow:hidden !important; text-align:center !important; }
#pm-tv-tela .pm-tv-palco { display:table !important; width:100% !important; height:100% !important; position:static !important; padding:0 !important; }
#pm-tv-tela .pm-tv-slide { display:table-cell !important; vertical-align:middle !important; padding:24px !important; max-width:none !important; max-height:none !important; overflow:hidden !important; }
#pm-tv-tela .pm-tv-slide img, #pm-tv-tela .pm-tv-slide video { max-width:100% !important; max-height:78% !important; border-radius:12px !important; }
#pm-tv-tela .pm-tv-slide-titulo { font-size:44px !important; font-size:3.6vw !important; font-weight:bold !important; line-height:1.15 !important; margin:0 0 14px !important; }
#pm-tv-tela .pm-tv-slide-texto { font-size:28px !important; font-size:2.2vw !important; line-height:1.35 !important; margin:12px 0 0 !important; white-space:pre-wrap !important; }
#pm-tv-tela .pm-tv-slide-saudacao { font-size:64px !important; font-size:5vw !important; font-weight:bold !important; line-height:1.1 !important; }
#pm-tv-tela .pm-tv-slide-empresa { font-size:34px !important; font-size:2.6vw !important; font-weight:bold !important; margin-top:14px !important; }
/* Lateral: hora/data + clima + info curta (widgets normalizados) */
#pm-tv-tela .pm-tv-lateral { position:absolute !important; top:0 !important; right:0 !important; bottom:0 !important; width:26% !important; overflow:hidden !important; background:rgba(0,0,0,.38) !important; border-left:1px solid rgba(255,255,255,.25) !important; padding:22px 20px !important; box-sizing:border-box !important; text-align:center !important; }
#pm-tv-tela .pm-tv-lateral-empresa { font-size:24px !important; font-size:1.8vw !important; font-weight:bold !important; line-height:1.2 !important; overflow:hidden !important; }
#pm-tv-tela .pm-tv-lateral-saudacao { font-size:20px !important; font-size:1.5vw !important; margin-top:6px !important; opacity:.92 !important; }
#pm-tv-tela .pm-tv-lateral-hora { font-size:68px !important; font-size:5.2vw !important; font-weight:bold !important; line-height:1.05 !important; margin-top:14px !important; }
#pm-tv-tela .pm-tv-lateral-data { font-size:20px !important; font-size:1.5vw !important; line-height:1.3 !important; text-transform:capitalize !important; }
#pm-tv-tela .pm-tv-lateral-clima { font-size:22px !important; font-size:1.7vw !important; font-weight:bold !important; line-height:1.35 !important; margin-top:16px !important; }
#pm-tv-tela .pm-tv-lateral-widgets { margin-top:18px !important; text-align:left !important; }
#pm-tv-tela .pm-tv-widget { border-top:1px solid rgba(255,255,255,.3) !important; padding:12px 2px !important; overflow:hidden !important; }
#pm-tv-tela .pm-tv-widget-titulo { font-size:20px !important; font-size:1.5vw !important; font-weight:bold !important; line-height:1.25 !important; }
#pm-tv-tela .pm-tv-widget-texto { font-size:18px !important; font-size:1.35vw !important; line-height:1.35 !important; white-space:pre-wrap !important; }
#pm-tv-tela .pm-tv-widget-preco { font-size:36px !important; font-size:2.8vw !important; font-weight:bold !important; line-height:1.15 !important; }
#pm-tv-tela .pm-tv-widget img, #pm-tv-tela .pm-tv-widget video { max-width:100% !important; max-height:170px !important; display:block !important; margin:0 auto !important; border-radius:8px !important; }
#pm-tv-tela .pm-tv-widget-lista { list-style:none !important; margin:6px 0 0 !important; padding:0 !important; font-size:17px !important; font-size:1.3vw !important; line-height:1.4 !important; }
#pm-tv-tela .pm-tv-widget-hora { opacity:.75 !important; }
/* Rodape fino unico */
#pm-tv-tela .pm-tv-rodape { position:absolute !important; left:0 !important; right:0 !important; bottom:0 !important; height:44px !important; line-height:44px !important; background:rgba(0,0,0,.55) !important; padding:0 18px !important; font-size:16px !important; overflow:hidden !important; display:block !important; opacity:1 !important; }
#pm-tv-tela .pm-tv-rodape-sistema { float:left !important; max-width:38% !important; font-weight:bold !important; white-space:nowrap !important; overflow:hidden !important; text-overflow:ellipsis !important; }
#pm-tv-tela .pm-tv-rodape-clima { float:right !important; max-width:38% !important; white-space:nowrap !important; overflow:hidden !important; text-overflow:ellipsis !important; text-align:right !important; }
#pm-tv-tela .pm-tv-rodape-datahora { display:block !important; text-align:center !important; white-space:nowrap !important; overflow:hidden !important; text-transform:capitalize !important; }
#pm-tv-tela .pm-tv-progresso { position:absolute !important; left:0 !important; top:0 !important; bottom:auto !important; height:4px !important; width:0; background:#ffffff !important; }
/* Associacao dentro da principal (sem overlay, sem login) */
#pm-tv-tela .pm-tv-vinculo { position:absolute !important; top:0 !important; left:0 !important; right:0 !important; bottom:0 !important; display:block !important; padding:18px !important; overflow:auto !important; box-sizing:border-box !important; }
#pm-tv-tela .pm-tv-vinculo-card { width:auto !important; max-width:540px !important; max-height:none !important; margin:0 auto !important; overflow:visible !important; background:#ffffff !important; color:#1f1633 !important; border:0 !important; border-radius:16px !important; padding:22px !important; text-align:center !important; box-sizing:border-box !important; }
#pm-tv-tela .pm-tv-vinculo-card h1 { font-size:28px !important; margin:0 0 8px !important; }
#pm-tv-tela .pm-tv-vinculo-card p { font-size:16px !important; line-height:1.45 !important; margin:0 0 10px !important; }
#pm-tv-tela .pm-tv-assoc-qr { display:block !important; width:240px !important; max-width:65% !important; height:auto !important; margin:8px auto !important; background:#ffffff !important; padding:6px !important; border:2px solid #1f1633 !important; border-radius:10px !important; }
#pm-tv-tela .pm-tv-assoc-codigo-grande { display:block !important; font-size:56px !important; font-size:4.4vw !important; font-weight:bold !important; letter-spacing:.18em !important; line-height:1.1 !important; margin:6px 0 !important; }
#pm-tv-tela .pm-tv-assoc-url { display:block !important; font-size:18px !important; font-weight:bold !important; margin:4px 0 10px !important; word-wrap:break-word !important; }
#pm-tv-tela .pm-tv-vinculo-card label { display:block !important; text-align:left !important; font-size:15px !important; font-weight:bold !important; margin:12px 0 6px !important; }
#pm-tv-tela .pm-tv-vinculo-card input { display:block !important; width:100% !important; padding:13px !important; margin:0 !important; border:1px solid #8a849c !important; border-radius:10px !important; background:#ffffff !important; color:#1f1633 !important; font-size:20px !important; box-sizing:border-box !important; text-transform:uppercase !important; }
#pm-tv-tela .pm-tv-vinculo-card input.pm-tv-pin-input { font-size:28px !important; letter-spacing:.3em !important; text-align:center !important; }
#pm-tv-tela .pm-tv-vinculo-btn { display:block !important; width:100% !important; margin-top:14px !important; padding:15px !important; border:0 !important; border-radius:10px !important; background:#F37338 !important; color:#1f1633 !important; font-size:18px !important; font-weight:bold !important; cursor:pointer !important; }
#pm-tv-tela .pm-tv-vinculo-alt { display:block !important; width:100% !important; margin-top:10px !important; padding:11px !important; border:1px solid #8a849c !important; border-radius:10px !important; background:#ffffff !important; color:#1f1633 !important; font-size:15px !important; font-weight:bold !important; cursor:pointer !important; }
#pm-tv-tela .pm-tv-vinculo-erro { background:#f8d2d2 !important; color:#b31818 !important; border-radius:10px !important; padding:12px !important; font-weight:bold !important; margin:10px 0 !important; }
#pm-tv-tela .pm-tv-vinculo-card details { text-align:left !important; margin-top:14px !important; }
#pm-tv-tela .pm-tv-vinculo-card summary { cursor:pointer !important; font-weight:bold !important; padding:8px 0 !important; }
/* Comunicacao: overlay SO com chamada/mensagem ativa */
#pm-tv-tela .pm-tv-comunicacao { position:absolute !important; top:0 !important; left:0 !important; right:0 !important; bottom:0 !important; z-index:40 !important; display:block !important; padding:0 !important; text-align:center !important; background:rgba(10,6,24,.9) !important; overflow:auto !important; }
#pm-tv-tela .pm-tv-comunicacao-caixa { width:82% !important; max-width:1100px !important; max-height:none !important; margin:5% auto !important; overflow:visible !important; border-radius:18px !important; padding:36px !important; box-sizing:border-box !important; color:#ffffff !important; background-color:#b91c1c !important; background-image:linear-gradient(135deg,#7c2d12 0%,#dc2626 55%,#db2777 130%) !important; }
#pm-tv-tela .pm-tv-comunicacao[data-tipo="mensagem_admin"] .pm-tv-comunicacao-caixa { background-color:#3730a3 !important; background-image:linear-gradient(135deg,#1e1b4b 0%,#6d28d9 60%,#2563eb 130%) !important; }
#pm-tv-tela .pm-tv-comunicacao[data-tipo="solicitacao_caixa"] .pm-tv-comunicacao-caixa { text-align:left !important; }
#pm-tv-tela .pm-tv-comunicacao-rotulo { font-size:22px !important; font-size:1.8vw !important; font-weight:bold !important; letter-spacing:.12em !important; text-transform:uppercase !important; }
#pm-tv-tela .pm-tv-comunicacao-titulo { font-size:64px !important; font-size:5.4vw !important; font-weight:bold !important; line-height:1.1 !important; margin:16px 0 !important; }
#pm-tv-tela .pm-tv-comunicacao-texto { font-size:34px !important; font-size:2.8vw !important; line-height:1.3 !important; margin:0 0 14px !important; white-space:pre-wrap !important; }
#pm-tv-tela .pm-tv-comunicacao-detalhe { font-size:26px !important; font-size:2vw !important; line-height:1.4 !important; }
#pm-tv-tela .pm-tv-comunicacao-acoes { margin-top:28px !important; text-align:center !important; }
#pm-tv-tela .pm-tv-comunicacao-btn { display:inline-block !important; margin:0 8px 10px !important; padding:16px 34px !important; border:0 !important; border-radius:12px !important; background:#ffffff !important; color:#7c2d12 !important; font-size:28px !important; font-weight:bold !important; cursor:pointer !important; }
#pm-tv-tela .pm-tv-comunicacao-btn-sec { background:transparent !important; color:#ffffff !important; border:2px solid #ffffff !important; }
#pm-tv-tela .pm-tv-solicitacao-linha { padding:10px 0 !important; border-bottom:1px solid rgba(255,255,255,.3) !important; font-size:26px !important; line-height:1.35 !important; }
#pm-tv-tela .pm-tv-solicitacao-hora { opacity:.75 !important; font-size:20px !important; }
#pm-tv-tela .pm-tv-solicitacao-emergencia { background:rgba(0,0,0,.3) !important; border-radius:10px !important; padding:10px 12px !important; }
#pm-tv-tela .pm-tv-som-btn { position:absolute !important; left:16px !important; bottom:56px !important; z-index:41 !important; padding:11px 18px !important; border:1px solid #ffffff !important; border-radius:10px !important; background:rgba(0,0,0,.5) !important; color:#ffffff !important; font-size:15px !important; font-weight:bold !important; cursor:pointer !important; }
#pm-tv-tela .pm-tv-fullscreen { position:absolute !important; right:16px !important; bottom:56px !important; z-index:41 !important; padding:11px 18px !important; border:1px solid #ffffff !important; border-radius:10px !important; background:rgba(0,0,0,.5) !important; color:#ffffff !important; font-size:15px !important; font-weight:bold !important; cursor:pointer !important; }
@media (max-width:900px) {
  #pm-tv-tela .pm-tv-principal { width:64% !important; }
  #pm-tv-tela .pm-tv-lateral { width:36% !important; padding:16px 12px !important; }
  #pm-tv-tela .pm-tv-lateral-widgets { display:none !important; }
  #pm-tv-tela .pm-tv-assoc-codigo-grande { font-size:42px !important; }
}
@media (max-width:600px) {
  #pm-tv-tela .pm-tv-principal { width:100% !important; bottom:32% !important; }
  #pm-tv-tela .pm-tv-lateral { width:100% !important; top:auto !important; height:32% !important; border-left:0 !important; border-top:1px solid rgba(255,255,255,.25) !important; padding:10px !important; }
  #pm-tv-tela .pm-tv-lateral-hora { font-size:40px !important; margin-top:4px !important; }
  #pm-tv-tela .pm-tv-lateral-clima { margin-top:6px !important; }
  #pm-tv-tela .pm-tv-slide-saudacao { font-size:40px !important; }
  #pm-tv-tela .pm-tv-slide-titulo { font-size:30px !important; }
  #pm-tv-tela .pm-tv-rodape { font-size:13px !important; padding:0 10px !important; }
}
@media (max-height:520px) {
  #pm-tv-tela .pm-tv-lateral-widgets { display:none !important; }
  #pm-tv-tela .pm-tv-lateral-hora { font-size:44px !important; }
  #pm-tv-tela .pm-tv-assoc-qr { width:150px !important; }
  #pm-tv-tela .pm-tv-assoc-codigo-grande { font-size:38px !important; }
}
/* v1.0.1: hidden por ultimo e com especificidade maior (ID+classe+atributo)
 * p/ vencer o display !important acima: chamada do caixa/solicitacao/aviso
 * do sistema sem Confirmar/Recusar/Fechar; mensagem do administrador o JS
 * desoculta e as acoes voltam. */
#pm-tv-tela .pm-tv-comunicacao[hidden],
#pm-tv-tela .pm-tv-comunicacao-acoes[hidden],
#pm-tv-tela .pm-tv-comunicacao-btn[hidden] { display:none !important; }
</style>
</head>
<body>
<?php
/* Padrao renderizado no servidor: TV antiga/sem JS ja ve saudacao,
 * hora, data, clima (se o controller trouxe), QR+codigo de
 * associacao e rodape - nunca tela azul/vazia. O JS (ES5) assume
 * depois e remove o meta refresh. */
$pmDias = ['domingo', 'segunda-feira', 'terça-feira', 'quarta-feira', 'quinta-feira', 'sexta-feira', 'sábado'];
$pmMeses = ['janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'];
$pmHora = date('H:i');
$pmData = $pmDias[(int)date('w')] . ', ' . (int)date('j') . ' de ' . $pmMeses[(int)date('n') - 1];
$pmSaudacao = (int)date('G') < 12 ? 'Bom dia' : ((int)date('G') < 18 ? 'Boa tarde' : 'Boa noite');
$pmClima = trim((string)($climaTexto ?? '')) !== '' ? (string)$climaTexto : '--°C';
$pmAssoc = is_array($assoc ?? null) ? $assoc : [];
$pmAssocCodigo = preg_match('/^\d{6}$/', (string)($pmAssoc['codigo'] ?? '')) ? (string)$pmAssoc['codigo'] : '';
$pmVinculada = !empty($_COOKIE['pm_tv_vinculada']) || !empty($pmAssoc['associada']);
?>
<div id="pm-tv-tela" data-pm-layout="tv-1.0.1"
     data-modo="publico"
     data-csrf-name="<?= $h($csrfName) ?>" data-csrf-hash="<?= $h($csrfHash) ?>"
     data-base-url="<?= $h(base_url()) ?>"
     data-vinculo="<?= $h($vinculo ?? '') ?>"
     data-codigo="<?= $h($codigo ?? '') ?>"
     data-assoc-codigo="<?= $h($pmAssocCodigo) ?>"
     data-assoc-token="<?= $h($pmAssoc['token_associacao'] ?? '') ?>"
     data-assoc-qr-token="<?= $h($pmAssoc['qr_token'] ?? '') ?>"
     data-assoc-expira="<?= (int)($pmAssoc['expira_em_ms'] ?? 0) ?>"
     data-url-vincular="<?= base_url('tv/ajax_vincular') ?>"
     data-url-associacao-iniciar="<?= base_url('tv/ajax_associacao_iniciar') ?>"
     data-url-associacao-status="<?= base_url('tv/ajax_associacao_status') ?>"
     data-url-qr-associacao="<?= base_url('tv/ajax_qr_associacao') ?>"
     data-url-tv-basica="<?= $h(base_url('tv')) ?>"
     data-url-exibir="<?= base_url('tv/ajax_exibir') ?>"
     data-url-heartbeat="<?= base_url('tv/ajax_heartbeat') ?>"
     data-url-registrar="<?= base_url('tv/ajax_registrar') ?>"
     data-url-comunicacao-acao="<?= base_url('tv/ajax_acao') ?>"
     data-url-clima="<?= base_url('tv/ajax_clima') ?>">
  <div class="pm-tv-corpo" id="pm-tv-corpo">
    <div class="pm-tv-principal" id="pm-tv-principal">
      <main class="pm-tv-palco" id="pm-tv-palco" aria-live="off"<?= $pmVinculada ? '' : ' hidden' ?>><div class="pm-tv-slide"><div class="pm-tv-slide-saudacao"><?= $h($pmSaudacao) ?>!</div></div></main>

      <section class="pm-tv-vinculo" id="pm-tv-vinculo"<?= $pmVinculada ? ' hidden' : '' ?>>
        <div class="pm-tv-vinculo-card">
          <h1>Associar esta TV</h1>
          <p>QR pelo celular ou código abaixo em <strong>Extras → TV Corporativa → Dispositivos → Inserir</strong>.</p>
          <?php if (!empty($pmAssoc['qr_data_uri'])): ?>
          <img class="pm-tv-assoc-qr" id="pm-tv-assoc-qr" alt="QR Code de auto-associação desta TV" src="<?= $h($pmAssoc['qr_data_uri']) ?>">
          <?php else: ?>
          <img class="pm-tv-assoc-qr" id="pm-tv-assoc-qr" alt="QR Code de auto-associação desta TV" hidden>
          <?php endif; ?>
          <span class="pm-tv-assoc-codigo-grande" id="pm-tv-assoc-codigo" aria-live="polite"><?= $pmAssocCodigo !== '' ? $h($pmAssocCodigo) : '------' ?></span>
          <span class="pm-tv-assoc-url"><?= $h(base_url('tv')) ?></span>
          <p id="pm-tv-assoc-status"><?= $pmAssocCodigo !== '' ? !empty($pmAssoc['associada']) ? 'TV vinculada! Carregando a programação…' : 'Aponte a câmera do celular para o QR ou digite o código no admin. Aguardando associação…' : 'Gerando código de associação…' ?></p>
          <button type="button" class="pm-tv-vinculo-alt" id="pm-tv-btn-novo-codigo-assoc">Gerar novo código</button>
          <div class="pm-tv-vinculo-erro" id="pm-tv-vinculo-erro" hidden></div>
          <details><summary>Já tenho PIN ou código do admin</summary>
          <div id="pm-tv-vinculo-pin">
            <label for="pm-tv-codigo-dispositivo">Código do dispositivo</label>
            <input id="pm-tv-codigo-dispositivo" maxlength="20" autocomplete="off"
                   placeholder="Ex.: 1-K7QX2M" value="<?= $h($codigo ?? '') ?>">
            <label for="pm-tv-pin">PIN numérico</label>
            <input id="pm-tv-pin" class="pm-tv-pin-input" maxlength="8" inputmode="numeric"
                   autocomplete="off" placeholder="••••••">
            <button type="button" class="pm-tv-vinculo-btn" id="pm-tv-btn-vincular-pin">Vincular com PIN</button>
            <button type="button" class="pm-tv-vinculo-alt" id="pm-tv-btn-mostrar-codigo">Tenho um código de vínculo</button>
          </div>
          <div id="pm-tv-vinculo-codigo" hidden>
            <label for="pm-tv-codigo-vinculo">Código de vínculo (do admin/QR)</label>
            <input id="pm-tv-codigo-vinculo" maxlength="24" autocomplete="off" placeholder="Ex.: 1-AB3K9Q7X">
            <button type="button" class="pm-tv-vinculo-btn" id="pm-tv-btn-vincular-codigo">Vincular com código</button>
            <button type="button" class="pm-tv-vinculo-alt" id="pm-tv-btn-mostrar-pin">Voltar para código + PIN</button>
          </div>
          </details>
        </div>
      </section>

    </div>
    <aside class="pm-tv-lateral" id="pm-tv-lateral">
      <div class="pm-tv-lateral-empresa" id="pm-tv-lateral-empresa" hidden></div>
      <div class="pm-tv-lateral-saudacao" id="pm-tv-lateral-saudacao"><?= $h($pmSaudacao) ?></div>
      <div class="pm-tv-lateral-hora" id="pm-tv-lateral-hora"><?= $h($pmHora) ?></div>
      <div class="pm-tv-lateral-data" id="pm-tv-lateral-data"><?= $h($pmData) ?></div>
      <div class="pm-tv-lateral-clima" id="pm-tv-lateral-clima"><?= $h($pmClima) ?></div>
      <div class="pm-tv-lateral-widgets" id="pm-tv-lateral-widgets"></div>
    </aside>
  </div>
  <footer class="pm-tv-rodape" id="pm-tv-rodape">
    <span class="pm-tv-rodape-sistema" id="pm-tv-rodape-sistema">TV Corporativa</span>
    <span class="pm-tv-rodape-clima" id="pm-tv-rodape-clima"><?= $h($pmClima) ?></span>
    <span class="pm-tv-rodape-datahora" id="pm-tv-rodape-datahora"><?= $h($pmData) ?> · <?= $h($pmHora) ?></span>
    <div class="pm-tv-progresso" id="pm-tv-progresso"></div>
  </footer>

  <section class="pm-tv-comunicacao" id="pm-tv-comunicacao" data-tipo="chamada_caixa" hidden
           role="alertdialog" aria-modal="true" aria-labelledby="pm-tv-comunicacao-titulo">
    <div class="pm-tv-comunicacao-caixa" id="pm-tv-comunicacao-caixa" tabindex="-1">
      <div class="pm-tv-comunicacao-rotulo" id="pm-tv-comunicacao-rotulo">Chamada</div>
      <h1 class="pm-tv-comunicacao-titulo" id="pm-tv-comunicacao-titulo"></h1>
      <p class="pm-tv-comunicacao-texto" id="pm-tv-comunicacao-texto" hidden></p>
      <div class="pm-tv-comunicacao-detalhe" id="pm-tv-comunicacao-detalhe"></div>
      <div class="pm-tv-comunicacao-acoes" id="pm-tv-comunicacao-acoes" hidden>
        <button type="button" class="pm-tv-comunicacao-btn" id="pm-tv-comunicacao-confirmar" hidden>Confirmar</button>
        <button type="button" class="pm-tv-comunicacao-btn pm-tv-comunicacao-btn-sec" id="pm-tv-comunicacao-recusar" hidden>Recusar</button>
        <button type="button" class="pm-tv-comunicacao-btn pm-tv-comunicacao-btn-sec" id="pm-tv-comunicacao-fechar" hidden>Fechar</button>
      </div>
    </div>
  </section>
  <button type="button" class="pm-tv-som-btn" id="pm-tv-btn-som" hidden>Ativar som e voz</button>
  <button type="button" class="pm-tv-fullscreen" id="pm-tv-btn-fullscreen">Tela cheia</button>
</div>
</body>
</html>
