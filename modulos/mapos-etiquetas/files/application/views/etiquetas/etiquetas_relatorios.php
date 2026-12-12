<?php
defined('BASEPATH') or exit('No direct script access allowed');
/* Casca fina de relatórios (1.0.1): a tela é o renderizador comum
   do Core (pm_relatorios_comum), o mesmo da área central de
   Relatórios. Definição uma vez só no manifesto (reports[]); dados
   pela rota ajax do módulo. Com a centralização ligada, o botão
   some do módulo e esta rota redireciona p/ Relatórios. */
$h = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
$pmRcV = is_file(APPPATH . '../assets/js/pm_relatorios_comum.js')
    ? (string)filemtime(APPPATH . '../assets/js/pm_relatorios_comum.js') : '1';
?>
<link rel="stylesheet" href="<?= base_url('assets/css/pm_relatorios_comum.css') ?>?v=<?= $h($pmRcV) ?>" />
<link rel="stylesheet" href="<?= base_url('assets/css/pm_ajuda.css') ?>?v=<?= is_file(APPPATH . '../assets/css/pm_ajuda.css') ? (string)filemtime(APPPATH . '../assets/css/pm_ajuda.css') : '1' ?>" />
<script defer src="<?= base_url('assets/js/pm_ajuda.js') ?>?v=<?= is_file(APPPATH . '../assets/js/pm_ajuda.js') ? (string)filemtime(APPPATH . '../assets/js/pm_ajuda.js') : '1' ?>"></script>
<script defer src="<?= base_url('assets/js/pm_relatorios_comum.js') ?>?v=<?= $h($pmRcV) ?>"></script>
<style nonce="<?= function_exists('segurancaNonceAtual') ? e(segurancaNonceAtual()) : '' ?>">.pm-rc-pagina .pm-info-rodape{margin-top:18px;text-align:right;font-size:11px;opacity:.55}</style>
<div class="pm-rc-pagina">
  <p><a href="<?= site_url('painel_configuracoes?modulo=mapos-etiquetas') ?>">← Gerenciador de Impressões</a></p>
  <h2>Relatórios de Impressões e Etiquetas<?php if (!empty($pmInfo['modulo_versao'])): ?> <small>v<?= $h($pmInfo['modulo_versao']) ?></small><?php endif; ?>
  <?php if (!empty($pmAjuda) && (!empty($pmAjuda['objetivo']) || !empty($pmAjuda['secoes']))): ?><button type="button" class="pm-ajuda-btn" data-pm-ajuda data-pm-ajuda-json="<?= htmlspecialchars(json_encode($pmAjuda, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), ENT_QUOTES, 'UTF-8') ?>" title="Ajuda" aria-label="Ajuda">?</button><?php endif; ?></h2>
  <?php if (!empty($erroPainel)): ?><div class="pm-rc-erro"><?= $h($erroPainel) ?></div><?php endif; ?>
  <div data-pm-rel-comum data-url="<?= site_url('etiquetas/ajax_relatorios') ?>" data-titulo="Relatórios de Impressões e Etiquetas"></div>
  <?php if (!empty($pmInfo)): ?>
  <div class="pm-info-rodape">
    <?= !empty($pmInfo['conectado']) ? 'Integração extra via Painel Master' : 'Sem conexão com o Painel · Integração extra via Painel Master' ?>
    · Painel v<?= $h($pmInfo['painel_versao'] ?? '—') ?> · Gerenciador de Impressões v<?= $h($pmInfo['modulo_versao'] ?? '') ?>
    · © <?= date('Y') ?> Edgar Meireles · <a href="https://github.com/ICCodeLib/-Map-OS---Painel-Extra" target="_blank" rel="noopener">GitHub</a>
  </div>
  <?php endif; ?>
</div>
