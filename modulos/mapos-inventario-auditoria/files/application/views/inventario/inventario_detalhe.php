<?php
defined('BASEPATH') or exit('No direct script access allowed');
$csrfName = $this->security->get_csrf_token_name();
$csrfHash = $this->security->get_csrf_hash();
$h = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
$dadosJson = json_encode(['balanco' => $balanco ?? [], 'balancoId' => $balancoId ?? 0, 'config' => $config ?? [], 'usuario' => $usuario ?? [], 'usuarioPainel' => $usuarioPainel ?? [], 'etiquetasDisponivel' => !empty($etiquetasDisponivel)], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP);
$pmCssFile = APPPATH . '../assets/css/pm_inventario.css';
$pmCss = is_file($pmCssFile) ? (string)file_get_contents($pmCssFile) : '';
$pmCssV = is_file($pmCssFile) ? (string)filemtime($pmCssFile) : '1';
$pmJsFile = APPPATH . '../assets/js/pm_inventario.js';
$pmJsV = is_file($pmJsFile) ? (string)filemtime($pmJsFile) : '1';
?>
<link rel="stylesheet" href="<?= base_url('assets/css/pm_inventario.css') ?>?v=<?= $h($pmCssV) ?>" />
<style nonce="<?= function_exists('segurancaNonceAtual') ? e(segurancaNonceAtual()) : '' ?>"><?= $pmCss ?></style>
<link rel="stylesheet" href="<?= base_url('assets/css/pm_ajuda.css') ?>?v=<?= is_file(APPPATH . '../assets/css/pm_ajuda.css') ? (string)filemtime(APPPATH . '../assets/css/pm_ajuda.css') : '1' ?>" />
<script defer src="<?= base_url('assets/js/pm_ajuda.js') ?>?v=<?= is_file(APPPATH . '../assets/js/pm_ajuda.js') ? (string)filemtime(APPPATH . '../assets/js/pm_ajuda.js') : '1' ?>"></script>
<script defer src="<?= site_url('inventario/asset_js') ?>?v=<?= $h($pmJsV) ?>"></script>
<script defer src="<?= base_url('assets/js/pm_inventario.js') ?>?v=<?= $h($pmJsV) ?>"></script>
<div id="pm-inventario-app" data-pagina="detalhe" data-pm-layout="mapos-inventario-auditoria-1.0.1"
     data-csrf-name="<?= $h($csrfName) ?>" data-csrf-hash="<?= $h($csrfHash) ?>"
     data-url-estado="<?= site_url('inventario/ajax_estado') ?>"
     data-url-listar="<?= site_url('inventario/ajax_listar') ?>"
     data-url-detalhe="<?= site_url('inventario/detalhe') ?>"
     data-url-produtos="<?= site_url('inventario/ajax_produtos') ?>"
     data-url-criar="<?= site_url('inventario/ajax_criar') ?>"
     data-url-contar="<?= site_url('inventario/ajax_contar') ?>"
     data-url-item-remover="<?= site_url('inventario/ajax_item_remover') ?>"
     data-url-fechar="<?= site_url('inventario/ajax_fechar_contagem') ?>"
     data-url-reabrir="<?= site_url('inventario/ajax_reabrir') ?>"
     data-url-aprovar="<?= site_url('inventario/ajax_aprovar') ?>"
     data-url-recusar="<?= site_url('inventario/ajax_recusar') ?>"
     data-url-cancelar="<?= site_url('inventario/ajax_cancelar') ?>"
     data-url-aplicar="<?= site_url('inventario/ajax_aplicar') ?>"
     data-url-exportar="<?= site_url('inventario/ajax_exportar') ?>"
     data-url-importar-previa="<?= site_url('inventario/ajax_importar_previa') ?>"
     data-url-importar-aplicar="<?= site_url('inventario/ajax_importar_aplicar') ?>"
     data-url-relatorios="<?= site_url('inventario/ajax_relatorios') ?>"
     data-url-desfazer="<?= site_url('inventario/ajax_desfazer') ?>"
     data-url-recontagem="<?= site_url('inventario/ajax_recontagem') ?>"
     data-url-equipamento-alerta="<?= site_url('inventario/ajax_equipamento_alerta') ?>"
     data-url-produto-cadastrar="<?= site_url('inventario/ajax_produto_cadastrar') ?>"
     data-url-etiqueta="<?= site_url('etiquetas/imprimir') ?>">
  <div class="pm-inv-js-alerta" id="pm-inv-js-alerta">⚠ Os botões desta tela não responderam: o JavaScript do módulo não carregou nesta base. No Painel Master, importe Inventário e Auditoria v1.0.1 e clique em "Aplicar nas bases marcadas" (não "Só no catálogo"); depois recarregue com Ctrl+F5.</div>
  <script type="application/json" id="pm-inventario-dados" nonce="<?= function_exists('segurancaNonceAtual') ? e(segurancaNonceAtual()) : '' ?>"><?= $dadosJson ?></script>

  <div class="pm-inv-header">
    <div>
      <h2 class="pm-inv-title">Inventário e Auditoria <span class="pm-inv-selo">v1.0.1</span> <?php if (!empty($pmAjuda) && (!empty($pmAjuda['objetivo']) || !empty($pmAjuda['secoes']))): ?><button type="button" class="pm-ajuda-btn" data-pm-ajuda data-pm-ajuda-json="<?= htmlspecialchars(json_encode($pmAjuda, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), ENT_QUOTES, 'UTF-8') ?>" title="Ajuda — como funciona Inventário e Auditoria" aria-label="Ajuda — como funciona Inventário e Auditoria">?</button><?php endif; ?></h2>
    </div>
    <?php if (!empty($balancoId) && !empty($etiquetasDisponivel)): ?>
    <div>
      <a class="pm-inv-btn" target="_blank" rel="noopener"
         href="<?= site_url('etiquetas/imprimir') ?>?tipo=lote&amp;ids=<?= (int)$balancoId ?>&amp;situacao=lote_balanco&amp;origem=inventario">Etiqueta do lote (QR)</a>
    </div>
    <?php endif; ?>
  </div>
  <nav class="pm-inv-tabs" aria-label="Inventário e Auditoria">
    <a class="pm-inv-tab active" href="<?= site_url('inventario') ?>">Balanços</a>
    <?php if (empty($relatoriosCentralizadosOcultar)): ?><a class="pm-inv-tab" href="<?= site_url('inventario/relatorios') ?>">Relatórios</a><?php endif; ?>
  </nav>
  <?php if (!empty($erroPainel)): ?><div class="pm-inv-alert pm-inv-alert-err"><?= $h($erroPainel) ?></div><?php endif; ?>
  <div class="pm-inv-alert" id="pm-inv-feedback" hidden></div>

  <div id="pm-inv-detalhe"><div class="pm-inv-vazio">Carregando balanço…</div></div>

  <?php if (!empty($pmInfo)): ?>
  <div class="pm-info-rodape">
    <?= !empty($pmInfo['conectado']) ? 'Integração extra via Painel Master' : 'Sem conexão com o Painel · Integração extra via Painel Master' ?>
    · Painel v<?= $h($pmInfo['painel_versao'] ?? '—') ?> · Inventário e Auditoria v<?= $h($pmInfo['modulo_versao']) ?>
  · © <?= date('Y') ?> Edgar Meireles · <a href="https://github.com/ICCodeLib/-Map-OS---Painel-Extra" target="_blank" rel="noopener">GitHub</a>
  </div>
  <?php endif; ?>
</div>
