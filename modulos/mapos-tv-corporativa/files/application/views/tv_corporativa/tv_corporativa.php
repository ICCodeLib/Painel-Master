<?php
defined('BASEPATH') or exit('No direct script access allowed');
$csrfName = $this->security->get_csrf_token_name();
$csrfHash = $this->security->get_csrf_hash();
$h = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
$dadosJson = json_encode($estado ?? [], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP);
$pmAjudaLayout = ['titulo' => 'Layout da TV',
  'objetivo' => 'Monte a tela da TV arrastando widgets dentro do modelo.',
  'secoes' => [['titulo' => 'Como funciona', 'itens' => [
    'O modelo tem área principal, coluna lateral e rodapé fino. Arraste um widget da paleta para o modelo, arraste widgets entre as regiões e reordene dentro da região (mouse ou toque).',
    'No celular ou pelo teclado: selecione o widget e use Subir/Descer e os botões de região nas propriedades.',
    'Toque num widget para editar título, texto, preço, imagem, cores, tamanho da fonte e o espaço que ele ocupa na região. A prévia mostra empresa, hora e clima reais.',
    'Salvar grava o layout; aplicar liga o layout salvo a uma campanha, grupo ou dispositivo. Prioridade na TV: dispositivo, depois grupo, depois campanha, depois o layout padrão (geral).',
    'Só pode existir uma área principal. Layout antigo fora do modelo é encaixado nas regiões ao abrir e passa a valer no modelo ao salvar.',
  ]]]];
?>
<link rel="stylesheet" href="<?= base_url('assets/css/pm_tv_corporativa.css') ?>?v=<?= is_file(APPPATH . '../assets/css/pm_tv_corporativa.css') ? (string)filemtime(APPPATH . '../assets/css/pm_tv_corporativa.css') : '215' ?>" />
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
<link rel="stylesheet" href="<?= base_url('assets/css/pm_ajuda.css') ?>?v=<?= is_file(APPPATH . '../assets/css/pm_ajuda.css') ? (string)filemtime(APPPATH . '../assets/css/pm_ajuda.css') : '1' ?>" />
<script defer src="<?= base_url('assets/js/pm_ajuda.js') ?>?v=<?= is_file(APPPATH . '../assets/js/pm_ajuda.js') ? (string)filemtime(APPPATH . '../assets/js/pm_ajuda.js') : '1' ?>"></script>
<link rel="stylesheet" href="<?= base_url('assets/css/pm_tutorial.css') ?>?v=<?= is_file(APPPATH . '../assets/css/pm_tutorial.css') ? (string)filemtime(APPPATH . '../assets/css/pm_tutorial.css') : '1' ?>" />
<script defer src="<?= base_url('assets/js/pm_tutorial.js') ?>?v=<?= is_file(APPPATH . '../assets/js/pm_tutorial.js') ? (string)filemtime(APPPATH . '../assets/js/pm_tutorial.js') : '1' ?>"></script>
<script defer src="<?= site_url('tv_corporativa/asset_js') ?>?v=<?= is_file(APPPATH . '../assets/js/pm_tv_corporativa.js') ? (string)filemtime(APPPATH . '../assets/js/pm_tv_corporativa.js') : '215' ?>"></script>
<script defer src="<?= base_url('assets/js/pm_tv_corporativa.js') ?>?v=<?= is_file(APPPATH . '../assets/js/pm_tv_corporativa.js') ? (string)filemtime(APPPATH . '../assets/js/pm_tv_corporativa.js') : '215' ?>"></script>
<div id="pm-tv-app" data-pm-tutorial-tela="tv" data-pm-tutorial-url="<?= site_url('tutorial') ?>" data-pm-layout="tv-1.0.1" data-modo="admin"
     data-csrf-name="<?= $h($csrfName) ?>" data-csrf-hash="<?= $h($csrfHash) ?>"
     data-base-url="<?= $h(base_url()) ?>"
     data-url-estado="<?= site_url('tv_corporativa/ajax_estado') ?>"
     data-url-playlist-salvar="<?= site_url('tv_corporativa/ajax_playlist_salvar') ?>"
     data-url-playlist-excluir="<?= site_url('tv_corporativa/ajax_playlist_excluir') ?>"
     data-url-item-salvar="<?= site_url('tv_corporativa/ajax_item_salvar') ?>"
     data-url-item-excluir="<?= site_url('tv_corporativa/ajax_item_excluir') ?>"
     data-url-upload="<?= site_url('tv_corporativa/ajax_upload') ?>"
     data-url-campanha-salvar="<?= site_url('tv_corporativa/ajax_campanha_salvar') ?>"
     data-url-campanha-excluir="<?= site_url('tv_corporativa/ajax_campanha_excluir') ?>"
     data-url-campanha-item-salvar="<?= site_url('tv_corporativa/ajax_campanha_item_salvar') ?>"
     data-url-campanha-item-excluir="<?= site_url('tv_corporativa/ajax_campanha_item_excluir') ?>"
     data-url-grupo-salvar="<?= site_url('tv_corporativa/ajax_grupo_salvar') ?>"
     data-url-grupo-excluir="<?= site_url('tv_corporativa/ajax_grupo_excluir') ?>"
     data-url-dispositivo-salvar="<?= site_url('tv_corporativa/ajax_dispositivo_salvar') ?>"
     data-url-dispositivo-associar-codigo="<?= site_url('tv_corporativa/ajax_dispositivo_associar_codigo') ?>"
     data-url-associacao-qr="<?= site_url('tv_corporativa/ajax_associacao_qr') ?>"
     data-url-dispositivo-excluir="<?= site_url('tv_corporativa/ajax_dispositivo_excluir') ?>"
     data-url-dispositivo-pin="<?= site_url('tv_corporativa/ajax_dispositivo_pin') ?>"
     data-url-dispositivo-vinculo="<?= site_url('tv_corporativa/ajax_dispositivo_vinculo') ?>"
     data-url-dispositivo-revogar="<?= site_url('tv_corporativa/ajax_dispositivo_revogar') ?>"
     data-url-qr="<?= site_url('tv_corporativa/ajax_qr') ?>"
     data-url-previa="<?= site_url('tv_corporativa/ajax_previa') ?>"
     data-url-biblioteca="<?= site_url('tv_corporativa/ajax_biblioteca') ?>"
     data-url-midia-url="<?= site_url('tv_corporativa/ajax_midia_url') ?>"
     data-url-midia-padrao="<?= site_url('tv_corporativa/ajax_midia_padrao') ?>"
     data-url-midia-excluir="<?= site_url('tv_corporativa/ajax_midia_excluir') ?>"
     data-url-midia-renomear="<?= site_url('tv_corporativa/ajax_midia_renomear') ?>"
     data-url-midia-conferir="<?= site_url('tv_corporativa/ajax_midia_conferir') ?>"
     data-url-midia-limpar-orfas="<?= site_url('tv_corporativa/ajax_midia_limpar_orfas') ?>"
     data-url-relatorios-exportar="<?= site_url('tv_corporativa/ajax_relatorios_exportar') ?>"
     data-url-destinos="<?= site_url('tv_corporativa/ajax_destinos') ?>"
     data-url-layout-salvar="<?= site_url('tv_corporativa/ajax_layout_salvar') ?>"
     data-url-layout-excluir="<?= site_url('tv_corporativa/ajax_layout_excluir') ?>"
     data-url-layout-aplicar="<?= site_url('tv_corporativa/ajax_layout_aplicar') ?>"
     data-url-clima="<?= site_url('tv_corporativa/ajax_clima') ?>"
     data-url-mensagem-enviar="<?= site_url('tv_corporativa/ajax_mensagem_enviar') ?>"
     data-url-mensagens-historico="<?= site_url('tv_corporativa/ajax_mensagens_historico') ?>"
     data-url-tv-amigavel="<?= $h(base_url('tv')) ?>"
     data-url-tv-garantida="<?= $h(base_url('tv')) ?>">
  <script type="application/json" id="pm-tv-dados" nonce="<?= function_exists('segurancaNonceAtual') ? e(segurancaNonceAtual()) : '' ?>"><?= $dadosJson ?></script>

  <div class="pm-tv-header">
    <div>
      <h2 class="pm-tv-title">TV Corporativa <?php if (!empty($pmAjuda) && (!empty($pmAjuda['objetivo']) || !empty($pmAjuda['secoes']))): ?><button type="button" class="pm-ajuda-btn" data-pm-ajuda data-pm-ajuda-json="<?= htmlspecialchars(json_encode($pmAjuda, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), ENT_QUOTES, 'UTF-8') ?>" title="Ajuda — como funciona a TV Corporativa" aria-label="Ajuda — como funciona a TV Corporativa">?</button><?php endif; ?></h2>
    </div>
    <div class="pm-tv-header-acoes">
      <a class="pm-tv-btn" href="<?= site_url('tv_exibir') ?>" target="_blank" rel="noopener">Página só-TV (PIN/QR)</a>
      <a class="pm-tv-btn" href="<?= site_url('tv_corporativa/tela') ?>" target="_blank" rel="noopener">Tela da TV (logado)</a>
    </div>
  </div>

  <?php if (!empty($erroPainel)): ?><div class="pm-tv-alert pm-tv-alert-err"><?= $h($erroPainel) ?></div><?php endif; ?>
  <div class="pm-tv-alert" id="pm-tv-feedback" hidden></div>
  <div class="pm-tv-js-alerta" id="pm-tv-js-alerta">⚠ JavaScript do módulo não carregou. No Painel Master, importe a TV v1.0.1, aplique nas bases marcadas e recarregue (Ctrl+F5).</div>
  <div class="pm-tv-resumo-linha" id="pm-tv-resumo-linha" data-pm-tour="tv-resumo"></div>

  <nav class="pm-tv-abas" role="tablist" aria-label="Seções da TV Corporativa">
    <button type="button" class="pm-tv-aba" role="tab" aria-selected="true" data-aba="campanhas">Campanhas <span class="pm-tv-aba-cont" data-cont="campanhas"></span></button>
    <button type="button" class="pm-tv-aba" role="tab" aria-selected="false" data-aba="mensagem-rapida">Mensagem rápida</button>
    <button type="button" class="pm-tv-aba" role="tab" aria-selected="false" data-aba="avisos-pdv">Avisos do PDV</button>
    <button type="button" class="pm-tv-aba" role="tab" aria-selected="false" data-aba="dispositivos">Dispositivos <span class="pm-tv-aba-cont" data-cont="dispositivos"></span></button>
    <button type="button" class="pm-tv-aba" role="tab" aria-selected="false" data-aba="grupos">Grupos <span class="pm-tv-aba-cont" data-cont="grupos"></span></button>
    <button type="button" class="pm-tv-aba" role="tab" aria-selected="false" data-aba="playlists">Playlists <span class="pm-tv-aba-cont" data-cont="playlists"></span></button>
    <button type="button" class="pm-tv-aba" role="tab" aria-selected="false" data-aba="midia">Mídia</button>
    <button type="button" class="pm-tv-aba" role="tab" aria-selected="false" data-aba="layout">Layout <span class="pm-tv-aba-cont" data-cont="layouts"></span></button>
    <?php if (empty($relatoriosCentralizadosOcultar)): ?><button type="button" class="pm-tv-aba" role="tab" aria-selected="false" data-aba="relatorios">Relatórios</button><?php endif; ?>
  </nav>

  <div class="pm-tv-secao" data-secao="dispositivos" hidden>
  <section class="pm-tv-card" id="pm-tv-inserir-card">
    <div class="pm-tv-inserir-topo">
      <div><h3>Dispositivos</h3>
      <p class="pm-tv-muted">Abra <strong><?= $h(base_url('tv')) ?></strong> na TV e digite aqui o código de 6 dígitos dela.</p></div>
      <button type="button" class="pm-tv-btn pm-tv-btn-primary" id="pm-tv-btn-inserir-dispositivo" data-pm-tour="tv-inserir" aria-expanded="false">Inserir</button>
    </div>
    <div id="pm-tv-inserir-form" hidden>
      <div class="pm-tv-grid">
        <div><label for="pm-tv-assoc-nome">Nome</label>
          <input id="pm-tv-assoc-nome" maxlength="180" placeholder="Ex.: TV da vitrine"></div>
        <div><label for="pm-tv-assoc-grupo">Grupo</label>
          <select id="pm-tv-assoc-grupo"></select></div>
        <div><label for="pm-tv-assoc-tipo">Tipo</label>
          <select id="pm-tv-assoc-tipo">
            <option value="tv">TV (tela da loja)</option>
            <option value="pdv">PDV (tela do caixa)</option>
          </select></div>
        <div><label for="pm-tv-assoc-codigo">Código de 6 dígitos mostrado na TV</label>
          <input id="pm-tv-assoc-codigo" class="pm-tv-assoc-codigo" maxlength="6" inputmode="numeric" autocomplete="off" placeholder="000000"></div>
      </div>
      <div class="pm-tv-actions">
        <button type="button" class="pm-tv-btn pm-tv-btn-primary" id="pm-tv-btn-associar-codigo">Associar dispositivo</button>
        <button type="button" class="pm-tv-btn" id="pm-tv-btn-cancelar-inserir">Cancelar</button>
      </div>
    </div>
  </section>
  <section class="pm-tv-card">
    <h3>Ver o que a TV exibe</h3>
    <div class="pm-tv-visualizar-linha">
      <div><label for="pm-tv-ver-dispositivo">Terminal/dispositivo</label>
        <select id="pm-tv-ver-dispositivo"></select></div>
      <div><button type="button" class="pm-tv-btn pm-tv-btn-primary" id="pm-tv-btn-ver-dispositivo">▶ Visualizar terminal</button></div>
      <div><label for="pm-tv-ver-grupo">Grupo de terminais</label>
        <select id="pm-tv-ver-grupo"></select></div>
      <div><button type="button" class="pm-tv-btn pm-tv-btn-primary" id="pm-tv-btn-ver-grupo">▶ Visualizar grupo</button></div>
    </div>
  </section>
  <details class="pm-tv-legado"><summary>Associação avançada e cadastro manual (PIN/QR do admin)</summary>
  <section class="pm-tv-card pm-tv-wizard" id="pm-tv-wizard">
    <h3>Associar uma TV — passo a passo</h3>
    <ol class="pm-tv-passos" aria-label="Passos para associar uma TV">
      <li class="pm-tv-passo-chip atual" data-passo-chip="1"><span class="pm-tv-passo-num">1</span> Nomear a TV</li>
      <li class="pm-tv-passo-chip" data-passo-chip="2"><span class="pm-tv-passo-num">2</span> Abrir o endereço na TV</li>
      <li class="pm-tv-passo-chip" data-passo-chip="3"><span class="pm-tv-passo-num">3</span> Digitar PIN ou ler o QR</li>
      <li class="pm-tv-passo-chip" data-passo-chip="4"><span class="pm-tv-passo-num">4</span> Grupo e campanha</li>
    </ol>

    <div class="pm-tv-passo-corpo" data-passo="1">
      <div class="pm-tv-grid">
        <div><label for="pm-tv-wiz-nome">Nome da TV</label>
          <input id="pm-tv-wiz-nome" maxlength="180" placeholder="Ex.: TV da vitrine"></div>
        <div><label for="pm-tv-wiz-local">Local (opcional)</label>
          <input id="pm-tv-wiz-local" maxlength="180" placeholder="Ex.: Loja 1 — entrada"></div>
        <div><label for="pm-tv-wiz-tipo">Tipo do aparelho</label>
          <select id="pm-tv-wiz-tipo">
            <option value="tv">TV (tela da loja)</option>
            <option value="pdv">PDV (tela do caixa)</option>
          </select></div>
        <div><label for="pm-tv-wiz-existente">Ou continuar uma TV já cadastrada e ainda não associada</label>
          <select id="pm-tv-wiz-existente"><option value="">— nova TV —</option></select></div>
      </div>
      <div class="pm-tv-actions">
        <button type="button" class="pm-tv-btn pm-tv-btn-primary" id="pm-tv-wiz-btn-1">Continuar</button>
      </div>
    </div>

    <div class="pm-tv-passo-corpo" data-passo="2" hidden>
      <div class="pm-tv-qr">
        <img id="pm-tv-url-qr" data-pm-tour="tv-qr" alt="QR Code do endereço da TV" hidden>
        <div class="pm-tv-qr-info">
          <div class="pm-tv-url-grande"><?= $h(base_url('tv')) ?></div>
          <p class="pm-tv-muted" hidden>Aparelho desta TV: <strong id="pm-tv-wiz-url-disp"><?= $h(base_url('tv')) ?></strong></p>
          <div class="pm-tv-editor-botoes">
            <button type="button" class="pm-tv-btn pm-tv-btn-sm" data-copiar="<?= $h(base_url('tv')) ?>">Copiar endereço</button>
            <a class="pm-tv-btn pm-tv-btn-sm" href="<?= $h(base_url('tv')) ?>" target="_blank" rel="noopener">Abrir aqui para testar</a>
          </div>
        </div>
      </div>
      <div class="pm-tv-actions">
        <button type="button" class="pm-tv-btn" data-wiz-voltar="1">Voltar</button>
        <button type="button" class="pm-tv-btn pm-tv-btn-primary" id="pm-tv-wiz-btn-2">Abri na TV, continuar</button>
      </div>
    </div>

    <div class="pm-tv-passo-corpo" data-passo="3" hidden>
      <div class="pm-tv-actions pm-tv-sem-margem-topo">
        <button type="button" class="pm-tv-btn pm-tv-btn-primary" id="pm-tv-wiz-btn-pin">Gerar PIN para digitar na TV</button>
        <button type="button" class="pm-tv-btn" id="pm-tv-wiz-btn-qr">Gerar código/QR de vínculo</button>
      </div>
      <div id="pm-tv-wiz-segredo"></div>
      <div class="pm-tv-aguardando" id="pm-tv-wiz-aguardando" hidden>
        <span class="pm-tv-pulso" aria-hidden="true"></span>
        <span>Aguardando a TV conectar…</span>
      </div>
      <div class="pm-tv-conectado" id="pm-tv-wiz-conectado" hidden>
        <span>TV conectada!</span><span id="pm-tv-wiz-conectado-info"></span>
      </div>
      <div class="pm-tv-actions">
        <button type="button" class="pm-tv-btn" data-wiz-voltar="2">Voltar</button>
        <button type="button" class="pm-tv-btn" id="pm-tv-wiz-btn-pular">Associar depois, continuar</button>
      </div>
    </div>

    <div class="pm-tv-passo-corpo" data-passo="4" hidden>
      <div class="pm-tv-grid">
        <div><label for="pm-tv-wiz-grupo">Grupo</label><select id="pm-tv-wiz-grupo"></select></div>
        <div><label for="pm-tv-wiz-campanha">Campanha desta TV (opcional)</label><select id="pm-tv-wiz-campanha"></select></div>
      </div>
      <div class="pm-tv-actions">
        <button type="button" class="pm-tv-btn" data-wiz-voltar="3">Voltar</button>
        <button type="button" class="pm-tv-btn pm-tv-btn-primary" id="pm-tv-wiz-btn-4">Salvar e concluir</button>
        <button type="button" class="pm-tv-btn" id="pm-tv-wiz-btn-previa" hidden>Ver prévia da TV</button>
      </div>
      <div id="pm-tv-wiz-fim"></div>
    </div>
  </section>
  <div class="pm-tv-duas">
  <section class="pm-tv-card">
    <h3>Dispositivo de exibição</h3>
    <input type="hidden" id="pm-tv-disp-id" value="">
    <p class="pm-tv-muted pm-tv-identidade" id="pm-tv-disp-identidade" hidden></p>
    <div class="pm-tv-grid">
      <div><label for="pm-tv-disp-nome">Nome do dispositivo</label>
        <input id="pm-tv-disp-nome" maxlength="180" placeholder="Ex.: TV da vitrine"></div>
      <div><label for="pm-tv-disp-local">Local</label>
        <input id="pm-tv-disp-local" maxlength="180" placeholder="Ex.: Loja 1 — entrada"></div>
      <div><label for="pm-tv-disp-tipo">Tipo do dispositivo</label>
        <select id="pm-tv-disp-tipo">
          <option value="tv">TV (tela da loja)</option>
          <option value="pdv">PDV (tela do caixa)</option>
        </select></div>
      <div><label for="pm-tv-disp-grupo">Grupo</label>
        <select id="pm-tv-disp-grupo"></select></div>
      <div><label for="pm-tv-disp-playlist">Playlist vinculada (sem campanha)</label>
        <select id="pm-tv-disp-playlist"></select></div>
      <div><label for="pm-tv-disp-campanha">Campanha vinculada</label>
        <select id="pm-tv-disp-campanha"></select></div>
      <div><label class="pm-tv-check" for="pm-tv-disp-ativo">
        <input type="checkbox" id="pm-tv-disp-ativo" checked> Dispositivo ativo</label></div>
      <div><label for="pm-tv-disp-layout">Layout (aba Layout)</label>
        <select id="pm-tv-disp-layout"></select></div>
    </div>
    <div class="pm-tv-actions">
      <button type="button" class="pm-tv-btn pm-tv-btn-primary" id="pm-tv-btn-salvar-dispositivo">Salvar dispositivo</button>
      <button type="button" class="pm-tv-btn" id="pm-tv-btn-novo-dispositivo">Novo dispositivo</button>
      <a class="pm-tv-btn" href="<?= site_url('tv_exibir') ?>" target="_blank" rel="noopener">Abrir página só-TV</a>
    </div>
    <div id="pm-tv-disp-segredo"></div>
  </section>

  <section class="pm-tv-card">
    <h3>Dispositivos cadastrados</h3>
    <div class="pm-tv-lista" id="pm-tv-lista-dispositivos"></div>
  </section>
  </div>
  </details>
  </div>
  <div class="pm-tv-secao" data-secao="grupos" hidden>
  <section class="pm-tv-card">
    <h3>Grupo de dispositivos</h3>
    <input type="hidden" id="pm-tv-grupo-id" value="">
    <div class="pm-tv-grid">
      <div><label for="pm-tv-grupo-nome">Nome do grupo</label>
        <input id="pm-tv-grupo-nome" maxlength="180" placeholder="Ex.: Vitrines"></div>
      <div><label for="pm-tv-grupo-descricao">Descrição</label>
        <input id="pm-tv-grupo-descricao" maxlength="500"></div>
      <div><label for="pm-tv-grupo-tipo">Tipo do grupo</label>
        <select id="pm-tv-grupo-tipo">
          <option value="tv">Grupo de TV (telas da loja)</option>
          <option value="pdv">Grupo de PDV (telas dos caixas)</option>
        </select></div>
      <div><label class="pm-tv-check" for="pm-tv-grupo-ativo">
        <input type="checkbox" id="pm-tv-grupo-ativo" checked> Grupo ativo</label></div>
      <div><label for="pm-tv-grupo-layout">Layout (aba Layout)</label>
        <select id="pm-tv-grupo-layout"></select></div>
    </div>
    <div class="pm-tv-actions">
      <button type="button" class="pm-tv-btn pm-tv-btn-primary" id="pm-tv-btn-salvar-grupo">Salvar grupo</button>
      <button type="button" class="pm-tv-btn" id="pm-tv-btn-novo-grupo">Novo grupo</button>
    </div>
    <div class="pm-tv-lista" id="pm-tv-lista-grupos"></div>
  </section>

  </div>
  <div class="pm-tv-secao" data-secao="campanhas">
  <section class="pm-tv-card">
    <h3>Campanha</h3>
    <input type="hidden" id="pm-tv-cp-id" value="">
    <div class="pm-tv-grid">
      <div><label for="pm-tv-cp-nome">Nome da campanha</label>
        <input id="pm-tv-cp-nome" maxlength="180" placeholder="Ex.: Natal — ofertas da vitrine"></div>
      <div><label for="pm-tv-cp-descricao">Descrição</label>
        <input id="pm-tv-cp-descricao" maxlength="500" placeholder="Uso interno"></div>
      <div><label for="pm-tv-cp-prioridade">Prioridade (maior vence)</label>
        <input id="pm-tv-cp-prioridade" type="number" min="-100" max="1000" inputmode="numeric" value="0"></div>
      <div><label for="pm-tv-cp-inicio">Vigência — início</label>
        <input id="pm-tv-cp-inicio" type="date"></div>
      <div><label for="pm-tv-cp-fim">Vigência — fim</label>
        <input id="pm-tv-cp-fim" type="date"></div>
      <div><label class="pm-tv-check" for="pm-tv-cp-ativa">
        <input type="checkbox" id="pm-tv-cp-ativa" checked> Campanha ativa</label></div>
      <div><label class="pm-tv-check" for="pm-tv-cp-destino-site">
        <input type="checkbox" id="pm-tv-cp-destino-site"> Mostrar também no site</label></div>
      <div><label for="pm-tv-cp-layout">Layout (aba Layout)</label>
        <select id="pm-tv-cp-layout"></select></div>
    </div>
    <h3>Agenda (opcional)</h3>
    <div class="pm-tv-grid">
      <div><label>Dias da semana (nenhum = todos)</label>
        <div class="pm-tv-dias" id="pm-tv-cp-dias">
          <?php foreach (['Dom', 'Seg', 'Ter', 'Qua', 'Qui', 'Sex', 'Sáb'] as $i => $dia): ?>
          <label class="pm-tv-dia"><input type="checkbox" value="<?= $i ?>"> <?= $h($dia) ?></label>
          <?php endforeach; ?>
        </div></div>
      <div><label for="pm-tv-cp-hora-inicio">Hora inicial</label>
        <input id="pm-tv-cp-hora-inicio" type="time"></div>
      <div><label for="pm-tv-cp-hora-fim">Hora final</label>
        <input id="pm-tv-cp-hora-fim" type="time"></div>
    </div>
    <h3>Fundo</h3>
    <div class="pm-tv-grid">
      <div><label for="pm-tv-cp-fundo-tipo">Tipo de fundo</label>
        <select id="pm-tv-cp-fundo-tipo">
          <option value="gradiente">Gradiente (2 cores)</option>
          <option value="cor">Cor sólida</option>
          <option value="imagem">Imagem</option>
          <option value="padrao">Padrão do módulo</option>
        </select></div>
      <div><label for="pm-tv-cp-cor">Cor</label>
        <input id="pm-tv-cp-cor" type="color" value="#1e1b4b"></div>
      <div><label for="pm-tv-cp-cor2">Segunda cor (gradiente)</label>
        <input id="pm-tv-cp-cor2" type="color" value="#db2777"></div>
      <div><label for="pm-tv-cp-imagem">Imagem de fundo (URL)</label>
        <input id="pm-tv-cp-imagem" maxlength="500" placeholder="https://…"></div>
      <div><label for="pm-tv-cp-imagem-file">Enviar imagem de fundo (até 15 MB)</label>
        <input id="pm-tv-cp-imagem-file" type="file" accept="image/jpeg,image/png,image/gif,image/webp" data-alvo="pm-tv-cp-imagem"></div>
    </div>
    <h3>Destino da campanha</h3>
    <div class="pm-tv-grid">
      <div><label for="pm-tv-cp-destino-tipo">Exibir em</label>
        <select id="pm-tv-cp-destino-tipo">
          <option value="todos">Todos os dispositivos (campanha geral)</option>
          <option value="grupo">Um grupo de dispositivos</option>
          <option value="dispositivo">Um único dispositivo</option>
        </select></div>
      <div id="pm-tv-cp-destino-grupo-box" hidden><label for="pm-tv-cp-destino-grupo">Grupo</label>
        <select id="pm-tv-cp-destino-grupo"></select></div>
      <div id="pm-tv-cp-destino-dispositivo-box" hidden><label for="pm-tv-cp-destino-dispositivo">Dispositivo</label>
        <select id="pm-tv-cp-destino-dispositivo"></select></div>
    </div>

    <div class="pm-tv-actions">
      <button type="button" class="pm-tv-btn pm-tv-btn-primary" id="pm-tv-btn-salvar-campanha">Salvar campanha</button>
      <button type="button" class="pm-tv-btn" id="pm-tv-btn-nova-campanha">Nova campanha</button>
    </div>
  </section>

  <section class="pm-tv-card">
    <details class="pm-tv-recolhivel" id="pm-tv-details-citem">
    <summary>Item da campanha</summary>
    <input type="hidden" id="pm-tv-citem-id" value="">
    <div class="pm-tv-grid">
      <div><label for="pm-tv-citem-campanha">Campanha</label>
        <select id="pm-tv-citem-campanha"></select></div>
      <div><label for="pm-tv-citem-tipo">Tipo</label>
        <select id="pm-tv-citem-tipo">
          <option value="texto">Texto</option>
          <option value="imagem">Imagem</option>
          <option value="video">Vídeo</option>
          <option value="relogio">Relógio</option>
          <option value="promocao">Promoção</option>
        </select></div>
      <div><label for="pm-tv-citem-titulo">Título</label>
        <input id="pm-tv-citem-titulo" maxlength="180" placeholder="Ex.: Capinha com 30% OFF"></div>
      <div><label for="pm-tv-citem-duracao">Duração (segundos)</label>
        <input id="pm-tv-citem-duracao" type="number" min="3" max="3600" inputmode="numeric"></div>
      <div><label for="pm-tv-citem-ordem">Ordem</label>
        <input id="pm-tv-citem-ordem" type="number" min="0" inputmode="numeric"></div>
      <div><label class="pm-tv-check" for="pm-tv-citem-ativo">
        <input type="checkbox" id="pm-tv-citem-ativo" checked> Item ativo</label></div>
    </div>
    <div class="pm-tv-grid">
      <div><label for="pm-tv-citem-texto">Texto</label>
        <textarea id="pm-tv-citem-texto" rows="3" maxlength="2000" placeholder="Texto exibido na tela"></textarea></div>
      <div><label for="pm-tv-citem-midia">Mídia (URL da imagem/vídeo)</label>
        <input id="pm-tv-citem-midia" maxlength="500" placeholder="https://…"></div>
      <div><label for="pm-tv-citem-midia-file">Enviar imagem/vídeo (até 15 MB)</label>
        <input id="pm-tv-citem-midia-file" type="file" accept="image/jpeg,image/png,image/gif,image/webp,video/mp4,video/webm,video/quicktime" data-alvo="pm-tv-citem-midia"></div>
    </div>
    <div class="pm-tv-actions">
      <button type="button" class="pm-tv-btn pm-tv-btn-primary" id="pm-tv-btn-salvar-citem">Salvar item da campanha</button>
      <button type="button" class="pm-tv-btn" id="pm-tv-btn-novo-citem">Novo item</button>
    </div>
    </details>
  </section>

  <section class="pm-tv-card">
    <h3>Campanhas cadastradas</h3>
    <div class="pm-tv-lista" id="pm-tv-lista-campanhas"></div>
  </section>
  </div>

  <div class="pm-tv-secao" data-secao="playlists" hidden>
  <section class="pm-tv-card">
    <h3>Playlist</h3>
    <input type="hidden" id="pm-tv-pl-id" value="">
    <div class="pm-tv-grid">
      <div><label for="pm-tv-pl-nome">Nome da playlist</label>
        <input id="pm-tv-pl-nome" maxlength="180" placeholder="Ex.: Promoções da loja"></div>
      <div><label for="pm-tv-pl-destino">Destino</label>
        <select id="pm-tv-pl-destino">
          <option value="todos">Todos (TVs e PDVs)</option>
          <option value="caixa">Um caixa</option>
          <option value="terminal">Um terminal</option>
        </select></div>
      <div><label for="pm-tv-pl-caixa">Caixa nº (destino caixa/terminal)</label>
        <input id="pm-tv-pl-caixa" type="number" min="1" inputmode="numeric" placeholder="Ex.: 1"></div>
      <div><label for="pm-tv-pl-terminal">Terminal nº (destino terminal)</label>
        <input id="pm-tv-pl-terminal" type="number" min="1" inputmode="numeric" placeholder="Ex.: 2"></div>
      <div><label class="pm-tv-check" for="pm-tv-pl-ativa">
        <input type="checkbox" id="pm-tv-pl-ativa" checked> Playlist ativa</label></div>
    </div>
    <h3>Fundo</h3>
    <div class="pm-tv-grid">
      <div><label for="pm-tv-pl-fundo-tipo">Tipo de fundo</label>
        <select id="pm-tv-pl-fundo-tipo">
          <option value="gradiente">Gradiente (2 cores)</option>
          <option value="cor">Cor sólida</option>
          <option value="imagem">Imagem</option>
          <option value="padrao">Padrão do módulo</option>
        </select></div>
      <div><label for="pm-tv-pl-cor">Cor</label>
        <input id="pm-tv-pl-cor" type="color" value="#1e1b4b"></div>
      <div><label for="pm-tv-pl-cor2">Segunda cor (gradiente)</label>
        <input id="pm-tv-pl-cor2" type="color" value="#db2777"></div>
      <div><label for="pm-tv-pl-imagem">Imagem de fundo (URL)</label>
        <input id="pm-tv-pl-imagem" maxlength="500" placeholder="https://…"></div>
      <div><label for="pm-tv-pl-imagem-file">Enviar imagem de fundo (até 15 MB)</label>
        <input id="pm-tv-pl-imagem-file" type="file" accept="image/jpeg,image/png,image/gif,image/webp" data-alvo="pm-tv-pl-imagem"></div>
    </div>
    <h3>Agenda (opcional)</h3>
    <div class="pm-tv-grid">
      <div><label>Dias da semana (nenhum = todos)</label>
        <div class="pm-tv-dias" id="pm-tv-pl-dias">
          <?php foreach (['Dom', 'Seg', 'Ter', 'Qua', 'Qui', 'Sex', 'Sáb'] as $i => $dia): ?>
          <label class="pm-tv-dia"><input type="checkbox" value="<?= $i ?>"> <?= $h($dia) ?></label>
          <?php endforeach; ?>
        </div></div>
      <div><label for="pm-tv-pl-hora-inicio">Hora inicial</label>
        <input id="pm-tv-pl-hora-inicio" type="time"></div>
      <div><label for="pm-tv-pl-hora-fim">Hora final</label>
        <input id="pm-tv-pl-hora-fim" type="time"></div>
    </div>
    <div class="pm-tv-actions">
      <button type="button" class="pm-tv-btn pm-tv-btn-primary" id="pm-tv-btn-salvar-playlist">Salvar playlist</button>
      <button type="button" class="pm-tv-btn" id="pm-tv-btn-nova-playlist">Nova playlist</button>
    </div>
  </section>

  <section class="pm-tv-card">
    <details class="pm-tv-recolhivel" id="pm-tv-details-item">
    <summary>Item da playlist</summary>
    <input type="hidden" id="pm-tv-item-id" value="">
    <div class="pm-tv-grid">
      <div><label for="pm-tv-item-playlist">Playlist</label>
        <select id="pm-tv-item-playlist"></select></div>
      <div><label for="pm-tv-item-tipo">Tipo</label>
        <select id="pm-tv-item-tipo">
          <option value="texto">Texto</option>
          <option value="imagem">Imagem</option>
          <option value="video">Vídeo</option>
          <option value="relogio">Relógio</option>
          <option value="promocao">Promoção</option>
        </select></div>
      <div><label for="pm-tv-item-titulo">Título</label>
        <input id="pm-tv-item-titulo" maxlength="180" placeholder="Ex.: Película com 20% OFF"></div>
      <div><label for="pm-tv-item-duracao">Duração (segundos)</label>
        <input id="pm-tv-item-duracao" type="number" min="3" max="3600" inputmode="numeric"></div>
      <div><label for="pm-tv-item-ordem">Ordem</label>
        <input id="pm-tv-item-ordem" type="number" min="0" inputmode="numeric"></div>
      <div><label class="pm-tv-check" for="pm-tv-item-ativo">
        <input type="checkbox" id="pm-tv-item-ativo" checked> Item ativo</label></div>
    </div>
    <div class="pm-tv-grid">
      <div><label for="pm-tv-item-texto">Texto</label>
        <textarea id="pm-tv-item-texto" rows="3" maxlength="2000" placeholder="Texto exibido na tela"></textarea></div>
      <div><label for="pm-tv-item-midia">Mídia (URL da imagem/vídeo)</label>
        <input id="pm-tv-item-midia" maxlength="500" placeholder="https://…"></div>
      <div><label for="pm-tv-item-midia-file">Enviar imagem/vídeo (até 15 MB)</label>
        <input id="pm-tv-item-midia-file" type="file" accept="image/jpeg,image/png,image/gif,image/webp,video/mp4,video/webm,video/quicktime" data-alvo="pm-tv-item-midia"></div>
    </div>
    <div class="pm-tv-actions">
      <button type="button" class="pm-tv-btn pm-tv-btn-primary" id="pm-tv-btn-salvar-item">Salvar item</button>
      <button type="button" class="pm-tv-btn" id="pm-tv-btn-novo-item">Novo item</button>
    </div>
    </details>
  </section>

  <section class="pm-tv-card">
    <h3>Playlists cadastradas</h3>
    <div class="pm-tv-lista" id="pm-tv-lista"></div>
  </section>
  </div>
  <div class="pm-tv-secao" data-secao="midia" hidden>
  <section class="pm-tv-card">
    <h3>Biblioteca de mídia</h3>
    <div class="pm-tv-grid">
      <div><label for="pm-tv-bib-busca">Buscar na biblioteca</label>
        <input id="pm-tv-bib-busca" maxlength="120" placeholder="Nome, URL, tipo ou origem"></div>
      <div><label for="pm-tv-bib-url">Adicionar por URL (imagem/vídeo)</label>
        <input id="pm-tv-bib-url" maxlength="500" placeholder="https://…/imagem.jpg"></div>
      <div><label for="pm-tv-bib-url-titulo">Título da URL (opcional)</label>
        <input id="pm-tv-bib-url-titulo" maxlength="180" placeholder="Ex.: Promoção da semana"></div>
    </div>
    <div class="pm-tv-actions">
      <button type="button" class="pm-tv-btn" id="pm-tv-bib-url-adicionar">Adicionar URL à biblioteca</button>
      <button type="button" class="pm-tv-btn" id="pm-ed-biblioteca-atualizar">Atualizar biblioteca</button>
      <button type="button" class="pm-tv-btn" id="pm-tv-bib-conferir">Conferir mídia quebrada</button>
      <button type="button" class="pm-tv-btn" id="pm-tv-bib-limpar-orfas">Limpar órfãs</button>
    </div>
    <div class="pm-tv-biblioteca" id="pm-ed-biblioteca"></div>
  </section>
  <section class="pm-tv-card">
    <h3>Imagem padrão</h3>
    <div class="pm-tv-grid">
      <div><label for="pm-tv-imagem-padrao">Imagem padrão (URL)</label>
        <input id="pm-tv-imagem-padrao" maxlength="500" placeholder="https://…"></div>
      <div><label for="pm-tv-imagem-padrao-file">Enviar imagem padrão (até 15 MB)</label>
        <input id="pm-tv-imagem-padrao-file" type="file" accept="image/jpeg,image/png,image/gif,image/webp" data-alvo="pm-tv-imagem-padrao"></div>
    </div>
    <div id="pm-tv-imagem-padrao-preview" class="pm-tv-midia-preview"></div>
    <div class="pm-tv-actions">
      <button type="button" class="pm-tv-btn pm-tv-btn-primary" id="pm-tv-imagem-padrao-salvar">Salvar imagem padrão</button>
      <button type="button" class="pm-tv-btn" id="pm-tv-imagem-padrao-limpar">Limpar</button>
    </div>
  </section>
  </div>

  <div class="pm-tv-secao" data-secao="mensagem-rapida" hidden>
  <section class="pm-tv-card">
    <h3>Mensagem rápida</h3>
    <div><label for="pm-tv-msg-texto">Mensagem</label>
      <textarea id="pm-tv-msg-texto" rows="3" maxlength="1000" placeholder="Ex.: Reunião da equipe às 18h no estoque."></textarea></div>
    <div class="pm-tv-grid pm-tv-margem-topo">
      <div><label for="pm-tv-msg-destino-tipo">Enviar para</label>
        <select id="pm-tv-msg-destino-tipo">
          <option value="todos">Todos (TVs e PDVs)</option>
          <option value="grupo_tv">Grupos de TV</option>
          <option value="grupo_pdv">Grupos de PDV</option>
          <option value="grupo">Um grupo específico</option>
          <option value="dispositivo">Um dispositivo</option>
          <option value="caixa">Um caixa</option>
          <option value="terminal">Um terminal</option>
        </select></div>
      <div id="pm-tv-msg-destino-box" hidden><label for="pm-tv-msg-destino-id" id="pm-tv-msg-destino-rotulo">Destino específico</label>
        <select id="pm-tv-msg-destino-id"></select></div>
    </div>
    <details class="pm-tv-recolhivel pm-tv-margem-topo">
    <summary>Opções (título, som e tempo)</summary>
    <div class="pm-tv-grid">
      <div><label for="pm-tv-msg-titulo">Título (opcional)</label>
        <input id="pm-tv-msg-titulo" maxlength="180" placeholder="Ex.: Aviso da gerência"></div>
      <div><label for="pm-tv-msg-som">Som na tela</label>
        <select id="pm-tv-msg-som">
          <option value="">Padrão do Painel</option>
          <option value="sino">Sino</option>
          <option value="campainha">Campainha</option>
          <option value="alerta">Alerta</option>
          <option value="suave">Suave</option>
          <option value="nenhum">Sem som</option>
        </select></div>
      <div><label for="pm-tv-msg-duracao">Ficar na tela (segundos)</label>
        <input id="pm-tv-msg-duracao" type="number" min="5" max="3600" inputmode="numeric" placeholder="Padrão"></div>
      <div><label for="pm-tv-msg-expira">Expirar sem confirmar (segundos)</label>
        <input id="pm-tv-msg-expira" type="number" min="5" max="86400" inputmode="numeric" placeholder="Padrão"></div>
    </div>
    <div class="pm-tv-actions pm-tv-som-previa">
      <span class="pm-tv-muted"><strong>Ouvir os sons:</strong></span>
      <button type="button" class="pm-tv-btn pm-tv-btn-sm" data-pm-msg-som-previa="sino" aria-pressed="false" aria-label="Ouvir o som Sino">▶ Sino</button>
      <button type="button" class="pm-tv-btn pm-tv-btn-sm" data-pm-msg-som-previa="campainha" aria-pressed="false" aria-label="Ouvir o som Campainha">▶ Campainha</button>
      <button type="button" class="pm-tv-btn pm-tv-btn-sm" data-pm-msg-som-previa="alerta" aria-pressed="false" aria-label="Ouvir o som Alerta">▶ Alerta</button>
      <button type="button" class="pm-tv-btn pm-tv-btn-sm" data-pm-msg-som-previa="suave" aria-pressed="false" aria-label="Ouvir o som Suave">▶ Suave</button>
      <span class="pm-tv-muted" id="pm-tv-msg-som-status" aria-live="polite"></span>
    </div>
    </details>
    <div class="pm-tv-actions">
      <button type="button" class="pm-tv-btn pm-tv-btn-primary" id="pm-tv-btn-enviar-mensagem">Enviar mensagem</button>
      <span class="pm-tv-muted" id="pm-tv-msg-destinos-info"></span>
    </div>
  </section>
  </div>

  <div class="pm-tv-secao" data-secao="avisos-pdv" hidden>
  <section class="pm-tv-card">
    <h3>Avisos do PDV — chamadas do caixa</h3>
    <p class="pm-tv-muted" id="pm-tv-chamadas-destinos-atual"></p>
    <div class="pm-tv-config-chamada" id="pm-tv-comunicacao-diagnostico">
      <strong>Diagnóstico de entrega</strong>
      <p class="pm-tv-muted pm-tv-muted-margem">Carregando destino, TVs online e a última chamada…</p>
    </div>
    <p class="pm-tv-muted pm-tv-margem-topo" id="pm-tv-notificacoes-sistema-atual"></p>
    <p class="pm-tv-muted" id="pm-tv-chamada-config-atual">Destino atual: consultando…</p>
  </section>
  <section class="pm-tv-card">
    <h3>Voz da TV</h3>
    <div class="pm-tv-grid">
      <div><label for="pm-tv-voz-lista">Vozes pt-BR deste navegador</label>
        <select id="pm-tv-voz-lista"><option value="">Carregando vozes…</option></select></div>
      <div><label for="pm-tv-voz-frase">Frase de exemplo</label>
        <input id="pm-tv-voz-frase" maxlength="300" value="Maria, por favor, dirija-se ao Caixa 2. Obrigado!"></div>
    </div>
    <div class="pm-tv-actions">
      <button type="button" class="pm-tv-btn pm-tv-btn-primary" id="pm-tv-voz-testar">▶ Ouvir a voz</button>
      <button type="button" class="pm-tv-btn" id="pm-tv-voz-parar">Parar</button>
      <button type="button" class="pm-tv-btn" id="pm-tv-voz-copiar">Copiar nome da voz</button>
      <span class="pm-tv-muted" id="pm-tv-voz-status" aria-live="polite"></span>
    </div>
  </section>
  <section class="pm-tv-card">
    <h3>Histórico</h3>
    <div class="pm-tv-grid">
      <div><label for="pm-tv-msg-busca">Buscar</label>
        <input id="pm-tv-msg-busca" placeholder="Texto, caixa, destino, usuário…"></div>
      <div><label for="pm-tv-msg-limite">Quantidade</label>
        <select id="pm-tv-msg-limite">
          <option value="50">Últimas 50</option>
          <option value="100" selected>Últimas 100</option>
          <option value="200">Últimas 200</option>
        </select></div>
      <div><button type="button" class="pm-tv-btn" id="pm-tv-btn-msg-atualizar">Atualizar</button></div>
    </div>
    <div class="pm-tv-msg-historico" id="pm-tv-msg-historico">
      <p class="pm-tv-muted">Carregando histórico…</p>
    </div>
  </section>
  </div>

  <div class="pm-tv-secao" data-secao="layout" hidden>
  <section class="pm-tv-card">
    <h3>Layout <button type="button" class="pm-ajuda-btn" data-pm-ajuda data-pm-ajuda-json="<?= htmlspecialchars(json_encode($pmAjudaLayout, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), ENT_QUOTES, 'UTF-8') ?>" title="Ajuda — editor de layout" aria-label="Ajuda — editor de layout">?</button></h3>
    <input type="hidden" id="pm-tv-lay-id" value="">
    <div class="pm-tv-grid">
      <div><label for="pm-tv-lay-nome">Nome do layout</label>
        <input id="pm-tv-lay-nome" maxlength="180" placeholder="Ex.: Vitrine com relógio e clima"></div>
      <div><label for="pm-tv-lay-descricao">Descrição</label>
        <input id="pm-tv-lay-descricao" maxlength="500" placeholder="Uso interno"></div>
      <div><label class="pm-tv-check" for="pm-tv-lay-ativo">
        <input type="checkbox" id="pm-tv-lay-ativo" checked> Layout ativo</label></div>
      <div><label class="pm-tv-check" for="pm-tv-lay-padrao">
        <input type="checkbox" id="pm-tv-lay-padrao"> Padrão geral (todas as TVs)</label></div>
    </div>
    <div class="pm-tv-lay-paleta" id="pm-tv-lay-paleta" aria-label="Widgets para arrastar ao modelo"></div>
    <div class="pm-tv-lay-grade">
      <div class="pm-tv-layout-palco pm-tv-lay-palco" id="pm-tv-lay-palco" aria-label="Modelo da tela: área principal, coluna lateral e rodapé"></div>
      <div class="pm-tv-lay-props" id="pm-tv-lay-props"></div>
    </div>
    <div class="pm-tv-actions">
      <button type="button" class="pm-tv-btn pm-tv-btn-primary" id="pm-tv-btn-salvar-layout">Salvar layout</button>
      <button type="button" class="pm-tv-btn" id="pm-tv-btn-novo-layout">Novo layout</button>
    </div>
    <h3>Aplicar layout salvo</h3>
    <div class="pm-tv-grid">
      <div><label for="pm-tv-lay-alvo-tipo">Aplicar em</label>
        <select id="pm-tv-lay-alvo-tipo">
          <option value="campanha">Campanha</option>
          <option value="grupo">Grupo</option>
          <option value="dispositivo">Dispositivo</option>
        </select></div>
      <div><label for="pm-tv-lay-alvo-id">Destino</label>
        <select id="pm-tv-lay-alvo-id"></select></div>
    </div>
    <div class="pm-tv-actions">
      <button type="button" class="pm-tv-btn pm-tv-btn-primary" id="pm-tv-btn-aplicar-layout">Aplicar</button>
      <button type="button" class="pm-tv-btn" id="pm-tv-btn-remover-layout-alvo">Remover do destino</button>
    </div>
    <h3>Layouts salvos</h3>
    <div class="pm-tv-lista" id="pm-tv-lista-layouts"></div>
  </section>
  </div>

  <?php if (empty($relatoriosCentralizadosOcultar)): ?><div class="pm-tv-secao" data-secao="relatorios" hidden>
  <section class="pm-tv-card">
    <h3>Relatórios da TV Corporativa</h3>
    <div class="pm-tv-kpis" id="pm-tv-rel-kpis"></div>
    <div class="pm-tv-actions">
      <a class="pm-tv-btn pm-tv-btn-primary" href="<?= site_url('tv_corporativa/relatorios') ?>">Abrir relatórios completos</a>
      <button type="button" class="pm-tv-btn" id="pm-tv-rel-exportar-csv">Exportar CSV</button>
      <button type="button" class="pm-tv-btn" id="pm-tv-rel-exportar-xls">Exportar XLS</button>
    </div>
  </section>
  </div><?php endif; ?>
  <div class="pm-tv-modal-fundo" id="pm-tv-previa-fundo" hidden>
    <div class="pm-tv-modal" role="dialog" aria-modal="true" aria-label="Prévia ao vivo">
      <div class="pm-tv-playlist-topo">
        <div><span class="pm-tv-playlist-nome" id="pm-tv-previa-nome">Prévia</span>
        <br><span class="pm-tv-muted" id="pm-tv-previa-origem"></span></div>
        <button type="button" class="pm-tv-btn pm-tv-btn-sm" id="pm-tv-previa-fechar">Fechar</button>
      </div>
      <div class="pm-tv-previa-caixa"><div class="pm-tv-previa-palco" id="pm-tv-previa-palco"></div></div>
      <div class="pm-tv-previa-barra"><div id="pm-tv-previa-progresso"></div></div>
      <p class="pm-tv-muted" id="pm-tv-previa-info"></p>
      <div id="pm-tv-previa-membros"></div>
    </div>
  </div>

  <?php if (!empty($pmInfo)): ?>
  <div class="pm-info-rodape">
    <?= !empty($pmInfo['conectado']) ? 'Integração extra via Painel Master' : 'Sem conexão com o Painel · Integração extra via Painel Master' ?>
    · Painel v<?= $h($pmInfo['painel_versao'] ?? '—') ?> · TV Corporativa v<?= $h($pmInfo['modulo_versao']) ?>
  · © <?= date('Y') ?> Edgar Meireles · <a href="https://github.com/ICCodeLib/-Map-OS---Painel-Extra" target="_blank" rel="noopener">GitHub</a>
  </div>
  <?php endif; ?>
</div>
