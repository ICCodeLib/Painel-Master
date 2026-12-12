<?php
defined('BASEPATH') or exit('No direct script access allowed');
/**
 * Leitor de QR em tela cheia (botão QR da barra de pesquisa): câmera
 * liberada só nesta página (controller), leitor de código ou
 * digitar/colar. OS abre direto na visualização; pedido abre na lista
 * de Pedidos; lote abre o balanço no Inventário. CSS embutido com
 * nonce + @layer shell; JS só pelo asset do módulo; zero style=/JS
 * inline. Tema da base via variáveis --mapos-*.
 */
$h = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
$csrfName = $this->security->get_csrf_token_name();
$csrfHash = $this->security->get_csrf_hash();
$pmJsFile = APPPATH . '../assets/js/pm_etiquetas_contexto.js';
$pmJsV = is_file($pmJsFile) ? (string)filemtime($pmJsFile) : '1';
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Ler QR — OS, pedido ou lote do balanço</title>
<style nonce="<?= $h($nonce ?? '') ?>">
  * { box-sizing: border-box; }
  body { margin: 0; font-family: Rubik,-apple-system,system-ui,'Segoe UI',Helvetica,Arial,sans-serif;
    background: var(--mapos-background,#f6f5f9); color: var(--mapos-text,#1f1633); }
  .pm-etq-leitor { max-width: 560px; margin: 0 auto; padding: 16px 14px 40px; }
  .pm-etq-leitor h1 { font-size: 22px; margin: 8px 0 6px; }
  .pm-etq-leitor p { color: var(--mapos-muted,#5b5470); line-height: 1.5; margin: 0 0 14px; }
  .pm-etq-leitor video { width: 100%; max-height: 52dvh; object-fit: cover;
    border: 1px solid var(--mapos-border,#e5e7eb); border-radius: 14px; background: #000; }
  .pm-etq-leitor label { display: block; font-size: 13px; font-weight: 600; margin: 14px 0 4px; }
  .pm-etq-leitor input { width: 100%; padding: 12px; border: 1px solid var(--mapos-input,#8a849c);
    border-radius: 12px; background: var(--mapos-field,#fff); color: inherit; font: inherit; font-size: 16px; }
  .pm-etq-leitor-acoes { display: flex; flex-wrap: wrap; gap: 10px; margin-top: 14px; }
  .pm-etq-btn { display: inline-flex; align-items: center; justify-content: center; gap: 8px;
    padding: 12px 18px; border: 1px solid var(--mapos-border,#e5e7eb); border-radius: 12px;
    background: var(--mapos-surface,#fff); color: inherit; font: inherit; font-size: 15px;
    font-weight: 600; cursor: pointer; text-decoration: none; flex: 1 1 auto; }
  .pm-etq-btn-primary { background: var(--mapos-primary,#F37338); font-weight: 800; }
  .pm-etq-leitor-erro { margin-top: 14px; padding: 12px 14px; border-radius: 12px;
    background: var(--mapos-danger-soft,#f8d2d2); color: var(--mapos-danger-ink,#b31818);
    font-weight: 600; overflow-wrap: anywhere; }
  @layer shell {
    .pm-etq-leitor { max-width: 560px !important; margin: 0 auto !important; padding: 16px 14px 40px !important; }
    .pm-etq-leitor input { display: block !important; width: 100% !important; padding: 12px !important;
      border: 1px solid var(--mapos-input,#8a849c) !important; border-radius: 12px !important; appearance: none !important; }
    .pm-etq-leitor button.pm-etq-btn, .pm-etq-leitor a.pm-etq-btn {
      display: inline-flex !important; margin: 0 !important; padding: 12px 18px !important;
      border: 1px solid var(--mapos-border,#e5e7eb) !important; border-radius: 12px !important;
      cursor: pointer !important; appearance: none !important; }
    .pm-etq-leitor button.pm-etq-btn-primary { background: var(--mapos-primary,#F37338) !important; }
  }
</style>
</head>
<body>
<main class="pm-etq-leitor" id="pm-etiquetas-leitor"
  data-csrf-name="<?= $h($csrfName) ?>" data-csrf-hash="<?= $h($csrfHash) ?>"
  data-url-qr="<?= $h(site_url('etiquetas/ajax_qr')) ?>"
  data-url-estado="<?= $h(site_url('etiquetas/ajax_estado')) ?>"
  data-url-base="<?= $h(rtrim(site_url(), '/')) ?>">
  <h1>Ler QR da etiqueta</h1>
  <p>OS, pedido ou lote do balanço. Número puro = OS.</p>
  <video id="pm-etq-leitor-video" playsinline muted hidden></video>
  <label for="pm-etq-leitor-conteudo">Conteúdo do QR</label>
  <input id="pm-etq-leitor-conteudo" type="text" autocomplete="off"
    placeholder="PMOS1:os=123 · PMPEDIDO1:pedido=45 · PMLOTE1:lote=7">
  <div class="pm-etq-leitor-acoes">
    <button type="button" class="pm-etq-btn pm-etq-btn-primary" id="pm-etq-leitor-abrir">Abrir registro</button>
    <button type="button" class="pm-etq-btn" id="pm-etq-leitor-camera">Câmera</button>
    <a class="pm-etq-btn" href="<?= $h(site_url()) ?>">Voltar</a>
  </div>
  <div class="pm-etq-leitor-erro" id="pm-etq-leitor-erro" role="alert" hidden></div>
</main>
<script defer src="<?= site_url('etiquetas/asset_js_contexto') ?>?v=<?= $h($pmJsV) ?>"></script>
<script defer src="<?= base_url('assets/js/pm_etiquetas_contexto.js') ?>?v=<?= $h($pmJsV) ?>"></script>
</body>
</html>
