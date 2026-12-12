<?php
defined('BASEPATH') or exit('No direct script access allowed');
/**
 * Imprimir avulso em lote (remarcação de prateleira etc.): tela
 * própria no menu Extras, sem depender de Configurações. Busca
 * produto/OS, monta a lista com quantidades, confere app/impressora
 * do terminal e imprime pela rota etiquetas/imprimir. Dados só pelo
 * Painel (ajax_* do controller).
 */
$csrfName = $this->security->get_csrf_token_name();
$csrfHash = $this->security->get_csrf_hash();
$h = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
$dadosJson = json_encode(['estado' => $estado ?? [], 'usuario' => $usuario ?? []],
    JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP);
$pmCss = '';
$pmCssV = '1';
foreach (['pm_etiquetas.css', 'pm_impressoes.css'] as $arquivoCss) {
    $f = APPPATH . '../assets/css/' . $arquivoCss;
    if (is_file($f)) {
        $pmCss .= (string)file_get_contents($f) . "\n";
        $pmCssV = (string)filemtime($f);
    }
}
$pmJsFile = APPPATH . '../assets/js/pm_etiquetas_avulso.js';
$pmJsV = is_file($pmJsFile) ? (string)filemtime($pmJsFile) : '1';
$nonce = function_exists('segurancaNonceAtual') ? (string)segurancaNonceAtual() : '';
?>
<link rel="stylesheet" href="<?= base_url('assets/css/pm_etiquetas.css') ?>?v=<?= $h($pmCssV) ?>" />
<link rel="stylesheet" href="<?= base_url('assets/css/pm_impressoes.css') ?>?v=<?= $h($pmCssV) ?>" />
<style nonce="<?= $h($nonce) ?>"><?= $pmCss ?></style>
<link rel="stylesheet" href="<?= base_url('assets/css/pm_ajuda.css') ?>?v=<?= is_file(APPPATH . '../assets/css/pm_ajuda.css') ? (string)filemtime(APPPATH . '../assets/css/pm_ajuda.css') : '1' ?>" />
<script defer src="<?= base_url('assets/js/pm_ajuda.js') ?>?v=<?= is_file(APPPATH . '../assets/js/pm_ajuda.js') ? (string)filemtime(APPPATH . '../assets/js/pm_ajuda.js') : '1' ?>"></script>
<link rel="stylesheet" href="<?= base_url('assets/css/pm_tutorial.css') ?>?v=<?= is_file(APPPATH . '../assets/css/pm_tutorial.css') ? (string)filemtime(APPPATH . '../assets/css/pm_tutorial.css') : '1' ?>" />
<script defer src="<?= base_url('assets/js/pm_tutorial.js') ?>?v=<?= is_file(APPPATH . '../assets/js/pm_tutorial.js') ? (string)filemtime(APPPATH . '../assets/js/pm_tutorial.js') : '1' ?>"></script>
<script defer src="<?= site_url('etiquetas/asset_js_impressao_local') ?>?v=<?= $h($pmJsV) ?>"></script>
<script defer src="<?= site_url('etiquetas/asset_js_avulso') ?>?v=<?= $h($pmJsV) ?>"></script>
<script defer src="<?= base_url('assets/js/pm_etiquetas_avulso.js') ?>?v=<?= $h($pmJsV) ?>"></script>
<div id="pm-etiquetas-app" data-pagina="avulso" data-pm-layout="mapos-etiquetas-1.0.1"
     data-pm-tutorial-tela="etiquetas-avulso" data-pm-tutorial-url="<?= $h(site_url('tutorial')) ?>"
     data-csrf-name="<?= $h($csrfName) ?>" data-csrf-hash="<?= $h($csrfHash) ?>"
     data-url-estado="<?= site_url('etiquetas/ajax_estado') ?>"
     data-url-produtos="<?= site_url('etiquetas/ajax_produtos') ?>"
     data-url-os="<?= site_url('etiquetas/ajax_os') ?>"
     data-url-imprimir="<?= site_url('etiquetas/imprimir') ?>"
     data-url-gerenciador="<?= site_url('etiquetas/gerenciador') ?>">
  <div class="pm-etq-js-alerta" id="pm-etq-js-alerta">⚠ Os botões desta tela não responderam: o JavaScript do módulo não carregou nesta base. Recarregue com Ctrl+F5; se continuar, reaplique o Gerenciador de Impressões nas bases pelo Painel Master.</div>
  <script type="application/json" id="pm-etiquetas-dados" nonce="<?= $h($nonce) ?>"><?= $dadosJson ?></script>
  <div class="pm-etq-header">
    <h2 class="pm-etq-title">Imprimir etiquetas <span class="pm-etq-selo">avulso em lote</span>
      <?php if (!empty($pmAjuda) && (!empty($pmAjuda['objetivo']) || !empty($pmAjuda['secoes']))): ?><button type="button" class="pm-ajuda-btn" data-pm-ajuda data-pm-ajuda-json="<?= htmlspecialchars(json_encode($pmAjuda, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), ENT_QUOTES, 'UTF-8') ?>" title="Ajuda — como funciona" aria-label="Ajuda — como funciona">?</button><?php endif; ?>
    </h2>
    <a class="pm-etq-btn pm-etq-btn-sm" href="<?= site_url('etiquetas/gerenciador') ?>">Gerenciador de Impressões</a>
  </div>
  <?php if (!empty($erroPainel)): ?><div class="pm-etq-alert pm-etq-alert-err"><?= $h($erroPainel) ?></div><?php endif; ?>
  <div class="pm-etq-alert" id="pm-av-feedback" hidden></div>

  <div class="pm-etq-card">
    <div class="pm-etq-grid">
      <div><label for="pm-av-situacao">Situação</label><select id="pm-av-situacao"></select></div>
      <div><label for="pm-av-modelo">Modelo</label><select id="pm-av-modelo"></select></div>
      <div><label for="pm-av-formato">Imprimir em</label>
        <select id="pm-av-formato"><option value="folha">Folha A4</option><option value="rolo">Rolo (uma por página)</option></select></div>
    </div>
    <div class="pm-etq-grid" data-pm-tour="etq-avulso-busca">
      <div><label for="pm-av-busca">Buscar (nome, código ou bipe)</label>
        <input id="pm-av-busca" type="search" autocomplete="off" placeholder="Digite e Enter, ou bipe o código" /></div>
      <div class="pm-etq-actions">
        <button type="button" class="pm-etq-btn" id="pm-av-btn-buscar">Buscar</button>
        <button type="button" class="pm-etq-btn" id="pm-av-btn-conferir">Conferir app/impressora</button>
      </div>
    </div>
    <p class="pm-etq-muted" id="pm-av-terminal">Terminal não conferido ainda.</p>
    <div id="pm-av-resultados"></div>
  </div>

  <div class="pm-etq-card" data-pm-tour="etq-avulso-lista">
    <h3>Lista para imprimir</h3>
    <div id="pm-av-lista"><div class="pm-etq-vazio">Nada na lista. Busque acima e adicione.</div></div>
    <div class="pm-etq-actions">
      <button type="button" class="pm-etq-btn" id="pm-av-limpar">Limpar lista</button>
      <span class="pm-etq-muted" id="pm-av-total"></span>
      <button type="button" class="pm-etq-btn pm-etq-btn-primary" id="pm-av-imprimir" data-pm-tour="etq-avulso-imprimir">Imprimir lote</button>
    </div>
  </div>

  <?php if (!empty($pmInfo)): ?>
  <div class="pm-info-rodape">
    <?= !empty($pmInfo['conectado']) ? 'Integração extra via Painel Master' : 'Sem conexão com o Painel · Integração extra via Painel Master' ?>
    · Painel v<?= $h($pmInfo['painel_versao'] ?? '—') ?> · Gerenciador de Impressões v<?= $h($pmInfo['modulo_versao']) ?>
  · © <?= date('Y') ?> Edgar Meireles · <a href="https://github.com/ICCodeLib/-Map-OS---Painel-Extra" target="_blank" rel="noopener">GitHub</a>
  </div>
  <?php endif; ?>
</div>
