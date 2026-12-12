<?php
defined('BASEPATH') or exit('No direct script access allowed');
$csrfName = $this->security->get_csrf_token_name();
$csrfHash = $this->security->get_csrf_hash();
$h = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
$dadosJson = json_encode(['estado' => $estado ?? [], 'usuario' => $usuario ?? []],
    JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP);
$pmCssFile = APPPATH . '../assets/css/pm_site.css';
$pmCss = is_file($pmCssFile) ? (string)file_get_contents($pmCssFile) : '';
$pmCssV = is_file($pmCssFile) ? (string)filemtime($pmCssFile) : '1';
$pmJsFile = APPPATH . '../assets/js/pm_site.js';
$pmJsV = is_file($pmJsFile) ? (string)filemtime($pmJsFile) : '1';
?>
<link rel="stylesheet" href="<?= base_url('assets/css/pm_site.css') ?>?v=<?= $h($pmCssV) ?>" />
<style nonce="<?= function_exists('segurancaNonceAtual') ? e(segurancaNonceAtual()) : '' ?>"><?= $pmCss ?></style>
<link rel="stylesheet" href="<?= base_url('assets/css/pm_ajuda.css') ?>?v=<?= is_file(APPPATH . '../assets/css/pm_ajuda.css') ? (string)filemtime(APPPATH . '../assets/css/pm_ajuda.css') : '1' ?>" />
<script defer src="<?= base_url('assets/js/pm_ajuda.js') ?>?v=<?= is_file(APPPATH . '../assets/js/pm_ajuda.js') ? (string)filemtime(APPPATH . '../assets/js/pm_ajuda.js') : '1' ?>"></script>
<link rel="stylesheet" href="<?= base_url('assets/css/pm_tutorial.css') ?>?v=<?= is_file(APPPATH . '../assets/css/pm_tutorial.css') ? (string)filemtime(APPPATH . '../assets/css/pm_tutorial.css') : '1' ?>" />
<script defer src="<?= base_url('assets/js/pm_tutorial.js') ?>?v=<?= is_file(APPPATH . '../assets/js/pm_tutorial.js') ? (string)filemtime(APPPATH . '../assets/js/pm_tutorial.js') : '1' ?>"></script>
<script defer src="<?= site_url('site/asset_js') ?>?v=<?= $h($pmJsV) ?>"></script>
<script defer src="<?= base_url('assets/js/pm_site.js') ?>?v=<?= $h($pmJsV) ?>"></script>
<div id="pm-site-app" data-pm-tutorial-tela="site" data-pm-tutorial-url="<?= site_url('tutorial') ?>" data-pm-layout="mapos-site-1.0.1"
     data-csrf-name="<?= $h($csrfName) ?>" data-csrf-hash="<?= $h($csrfHash) ?>"
     data-url-estado="<?= site_url('site/ajax_estado') ?>"
     data-url-configurar="<?= site_url('site/ajax_configurar') ?>"
     data-url-orcamento-status="<?= site_url('site/ajax_orcamento_status') ?>"
     data-url-relatorios="<?= site_url('site/ajax_relatorios') ?>"
     data-url-midia-upload="<?= site_url('site/ajax_midia_upload') ?>"
     data-url-midia-excluir="<?= site_url('site/ajax_midia_excluir') ?>"
     data-url-orcamentos="<?= site_url('site/ajax_orcamentos') ?>"
     data-url-orcamentos-exportar="<?= site_url('site/ajax_orcamentos_exportar') ?>"
     data-url-orcamento-converter="<?= site_url('site/ajax_orcamento_converter') ?>"
     data-url-chave-gerar="<?= site_url('site/ajax_chave_gerar') ?>"
     data-url-dominio-conferir="<?= site_url('site/ajax_dominio_conferir') ?>"
     data-url-pacote="<?= site_url('site/ajax_pacote') ?>">
  <div class="pm-st-js-alerta" id="pm-st-js-alerta">⚠ Os botões desta tela não responderam: o JavaScript do módulo não carregou nesta base. No Painel Master, importe Site v1.0.1 e clique em "Aplicar nas bases marcadas" (não "Só no catálogo"); depois recarregue com Ctrl+F5.</div>
  <script type="application/json" id="pm-site-dados" nonce="<?= function_exists('segurancaNonceAtual') ? e(segurancaNonceAtual()) : '' ?>"><?= $dadosJson ?></script>

  <div class="pm-st-header">
    <h2 class="pm-st-title">Site <span class="pm-st-selo">v1.0.1</span> <?php if (!empty($pmAjuda) && (!empty($pmAjuda['objetivo']) || !empty($pmAjuda['secoes']))): ?><button type="button" class="pm-ajuda-btn" data-pm-ajuda data-pm-ajuda-json="<?= htmlspecialchars(json_encode($pmAjuda, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), ENT_QUOTES, 'UTF-8') ?>" title="Ajuda — como funciona o Site" aria-label="Ajuda — como funciona o Site">?</button><?php endif; ?></h2>
    <span class="pm-st-header-acoes" id="pm-st-header-acoes"></span>
  </div>
  <p class="pm-st-sub">O site da sua empresa: você monta aqui, o cliente vê e pede orçamento.</p>
  <?php if (!empty($erroPainel)): ?><div class="pm-st-alert pm-st-alert-err"><?= $h($erroPainel) ?></div><?php endif; ?>
  <div class="pm-st-alert" id="pm-st-feedback" hidden></div>

  <div id="pm-st-conteudo"><div class="pm-st-vazio">Carregando…</div></div>

  <p class="pm-st-rodape">
    <?php if (!empty($pmInfo['conectado'])): ?>Integração extra via Painel Master · Painel v<?= $h($pmInfo['painel_versao']) ?> · Site v<?= $h($pmInfo['modulo_versao']) ?><?php else: ?>Sem conexão com o Painel · Integração extra via Painel Master · Site v<?= $h($pmInfo['modulo_versao'] ?? '1.0.1') ?><?php endif; ?>
    · © <?= date('Y') ?> Edgar Meireles · <a href="https://github.com/ICCodeLib/-Map-OS---Painel-Extra" target="_blank" rel="noopener">GitHub</a>
  </p>
</div>
