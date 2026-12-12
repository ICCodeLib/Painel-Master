<?php
defined('BASEPATH') or exit('No direct script access allowed');
$csrfName = $this->security->get_csrf_token_name();
$csrfHash = $this->security->get_csrf_hash();
$h = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
$dadosJson = json_encode(['devolucoes' => $devolucoes ?? [], 'usuario' => $usuario ?? []], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP);
$pmCssFile = APPPATH . '../assets/css/pm_compras.css';
$pmCss = is_file($pmCssFile) ? (string)file_get_contents($pmCssFile) : '';
$pmCssV = is_file($pmCssFile) ? (string)filemtime($pmCssFile) : '1';
$pmJsFile = APPPATH . '../assets/js/pm_compras.js';
$pmJsV = is_file($pmJsFile) ? (string)filemtime($pmJsFile) : '1';
?>
<link rel="stylesheet" href="<?= base_url('assets/css/pm_compras.css') ?>?v=<?= $h($pmCssV) ?>" />
<style nonce="<?= function_exists('segurancaNonceAtual') ? e(segurancaNonceAtual()) : '' ?>"><?= $pmCss ?></style>
<link rel="stylesheet" href="<?= base_url('assets/css/pm_ajuda.css') ?>?v=<?= is_file(APPPATH . '../assets/css/pm_ajuda.css') ? (string)filemtime(APPPATH . '../assets/css/pm_ajuda.css') : '1' ?>" />
<script defer src="<?= base_url('assets/js/pm_ajuda.js') ?>?v=<?= is_file(APPPATH . '../assets/js/pm_ajuda.js') ? (string)filemtime(APPPATH . '../assets/js/pm_ajuda.js') : '1' ?>"></script>
<script defer src="<?= site_url('compras/asset_js') ?>?v=<?= $h($pmJsV) ?>"></script>
<script defer src="<?= base_url('assets/js/pm_compras.js') ?>?v=<?= $h($pmJsV) ?>"></script>
<div id="pm-compras-app" data-pagina="devolucoes" data-pm-layout="mapos-compras-1.0.1"
     data-csrf-name="<?= $h($csrfName) ?>" data-csrf-hash="<?= $h($csrfHash) ?>"
     data-url-estado="<?= site_url('compras/ajax_estado') ?>"
     data-url-listar="<?= site_url('compras/ajax_listar') ?>"
     data-url-detalhe="<?= site_url('compras/detalhe') ?>"
     data-url-nfe-previa="<?= site_url('compras/ajax_nfe_previa') ?>"
     data-url-texto-previa="<?= site_url('compras/ajax_texto_previa') ?>"
     data-url-confirmar="<?= site_url('compras/ajax_confirmar') ?>"
     data-url-manual="<?= site_url('compras/ajax_manual') ?>"
     data-url-aplicar-estoque="<?= site_url('compras/ajax_aplicar_estoque') ?>"
     data-url-financeiro-gerar="<?= site_url('compras/ajax_financeiro_gerar') ?>"
     data-url-fornecedores="<?= site_url('compras/ajax_fornecedores') ?>"
     data-url-produtos="<?= site_url('compras/ajax_produtos') ?>"
     data-url-fornecedor-cadastrar="<?= site_url('compras/ajax_fornecedor_cadastrar') ?>"
     data-url-produto-cadastrar="<?= site_url('compras/ajax_produto_cadastrar') ?>"
     data-url-devolucoes-listar="<?= site_url('compras/ajax_devolucoes_listar') ?>"
     data-url-devolucoes-detalhe="<?= site_url('compras/ajax_devolucoes_detalhe') ?>"
     data-url-devolucoes-criar="<?= site_url('compras/ajax_devolucoes_criar') ?>"
     data-url-devolucoes-confirmar="<?= site_url('compras/ajax_devolucoes_confirmar') ?>"
     data-url-devolucoes-cancelar="<?= site_url('compras/ajax_devolucoes_cancelar') ?>"
     data-url-relatorios="<?= site_url('compras/ajax_relatorios') ?>">
  <div class="pm-cp-js-alerta" id="pm-cp-js-alerta">⚠ Os botões desta tela não responderam: o JavaScript do módulo não carregou nesta base. No Painel Master, importe Compras v1.0.1 e clique em "Aplicar nas bases marcadas" (não "Só no catálogo"); depois recarregue com Ctrl+F5.</div>
  <script type="application/json" id="pm-compras-dados" nonce="<?= function_exists('segurancaNonceAtual') ? e(segurancaNonceAtual()) : '' ?>"><?= $dadosJson ?></script>

  <div class="pm-cp-header">
    <div>
      <h2 class="pm-cp-title">Devoluções ao fornecedor <span class="pm-cp-selo">v1.0.1</span> <?php if (!empty($pmAjuda) && (!empty($pmAjuda['objetivo']) || !empty($pmAjuda['secoes']))): ?><button type="button" class="pm-ajuda-btn" data-pm-ajuda data-pm-ajuda-json="<?= htmlspecialchars(json_encode($pmAjuda, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), ENT_QUOTES, 'UTF-8') ?>" title="Ajuda — como funciona Compras" aria-label="Ajuda — como funciona Compras">?</button><?php endif; ?></h2>
    </div>
  </div>
  <nav class="pm-cp-tabs" aria-label="Compras">
    <a class="pm-cp-tab" href="<?= site_url('compras') ?>">Compras</a>
    <a class="pm-cp-tab active" href="<?= site_url('compras/devolucoes') ?>">Devoluções ao fornecedor</a>
    <?php if (empty($relatoriosCentralizadosOcultar)): ?><a class="pm-cp-tab<?= 'compras/relatorios' === 'compras/devolucoes' ? ' active' : '' ?>" href="<?= site_url('compras/relatorios') ?>">Relatórios</a><?php endif; ?>
  </nav>
  <?php if (!empty($erroPainel)): ?><div class="pm-cp-alert pm-cp-alert-err"><?= $h($erroPainel) ?></div><?php endif; ?>
  <div class="pm-cp-alert" id="pm-cp-feedback" hidden></div>

  <section class="pm-cp-card">
    <h3>Últimas devoluções</h3>
    <div id="pm-cp-dev-lista"><div class="pm-cp-vazio">Carregando devoluções…</div></div>
  </section>
  <section class="pm-cp-card">
    <h3>Nova troca/devolução</h3>
    <div id="pm-cp-dev-form"></div>
  </section>
  <div id="pm-cp-dev-detalhe"></div>

  <?php if (!empty($pmInfo)): ?>
  <div class="pm-info-rodape">
    <?= !empty($pmInfo['conectado']) ? 'Integração extra via Painel Master' : 'Sem conexão com o Painel · Integração extra via Painel Master' ?>
    · Painel v<?= $h($pmInfo['painel_versao'] ?? '—') ?> · Compras v<?= $h($pmInfo['modulo_versao']) ?>
  · © <?= date('Y') ?> Edgar Meireles · <a href="https://github.com/ICCodeLib/-Map-OS---Painel-Extra" target="_blank" rel="noopener">GitHub</a>
  </div>
  <?php endif; ?>
</div>
