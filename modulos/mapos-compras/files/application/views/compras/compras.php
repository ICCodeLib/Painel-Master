<?php
defined('BASEPATH') or exit('No direct script access allowed');
$csrfName = $this->security->get_csrf_token_name();
$csrfHash = $this->security->get_csrf_hash();
$h = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
$dadosJson = json_encode(['compras' => $compras ?? [], 'config' => $config ?? [], 'usuario' => $usuario ?? []], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP);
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
<link rel="stylesheet" href="<?= base_url('assets/css/pm_tutorial.css') ?>?v=<?= is_file(APPPATH . '../assets/css/pm_tutorial.css') ? (string)filemtime(APPPATH . '../assets/css/pm_tutorial.css') : '1' ?>" />
<script defer src="<?= base_url('assets/js/pm_tutorial.js') ?>?v=<?= is_file(APPPATH . '../assets/js/pm_tutorial.js') ? (string)filemtime(APPPATH . '../assets/js/pm_tutorial.js') : '1' ?>"></script>
<script defer src="<?= site_url('compras/asset_js') ?>?v=<?= $h($pmJsV) ?>"></script>
<script defer src="<?= base_url('assets/js/pm_compras.js') ?>?v=<?= $h($pmJsV) ?>"></script>
<div id="pm-compras-app" data-pagina="lista" data-pm-tutorial-tela="compras" data-pm-tutorial-url="<?= site_url('tutorial') ?>" data-pm-layout="mapos-compras-1.0.1"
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
      <h2 class="pm-cp-title">Compras <span class="pm-cp-selo">v1.0.1</span> <?php if (!empty($pmAjuda) && (!empty($pmAjuda['objetivo']) || !empty($pmAjuda['secoes']))): ?><button type="button" class="pm-ajuda-btn" data-pm-ajuda data-pm-ajuda-json="<?= htmlspecialchars(json_encode($pmAjuda, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), ENT_QUOTES, 'UTF-8') ?>" title="Ajuda — como funciona Compras" aria-label="Ajuda — como funciona Compras">?</button><?php endif; ?></h2>
    </div>
  </div>
  <nav class="pm-cp-tabs" aria-label="Compras">
    <a class="pm-cp-tab active" href="<?= site_url('compras') ?>">Compras</a>
    <a class="pm-cp-tab" href="<?= site_url('compras/devolucoes') ?>">Devoluções ao fornecedor</a>
    <?php if (empty($relatoriosCentralizadosOcultar)): ?><a class="pm-cp-tab<?= 'compras/relatorios' === 'compras' ? ' active' : '' ?>" href="<?= site_url('compras/relatorios') ?>">Relatórios</a><?php endif; ?>
  </nav>
  <?php if (!empty($erroPainel)): ?><div class="pm-cp-alert pm-cp-alert-err"><?= $h($erroPainel) ?></div><?php endif; ?>
  <div class="pm-cp-alert" id="pm-cp-feedback" hidden></div>

  <section class="pm-cp-card">
    <h3>Últimas compras</h3>
    <div class="pm-cp-grid">
      <div>
        <label for="pm-cp-busca">Buscar (fornecedor, número, código ou chave)</label>
        <input id="pm-cp-busca" data-pm-tour="cmp-busca" type="search" autocomplete="off" placeholder="Digite para buscar…" />
      </div>
      <div>
        <label for="pm-cp-filtro-status">Status</label>
        <select id="pm-cp-filtro-status">
          <option value="">Todos</option>
          <option value="confirmada">Confirmada</option>
          <option value="pendente_estoque">Pendente de estoque</option>
        </select>
      </div>
      <div class="pm-cp-actions">
        <button type="button" class="pm-cp-btn" id="pm-cp-btn-buscar">Buscar</button>
      </div>
    </div>
    <div id="pm-cp-lista" data-pm-tour="cmp-lista"><div class="pm-cp-vazio">Carregando compras…</div></div>
  </section>

  <section class="pm-cp-card" data-pm-tour="cmp-nova">
    <h3>Nova compra</h3>
    <div class="pm-cp-tabs" role="tablist" aria-label="Origem da compra">
      <button type="button" class="pm-cp-tab active" data-pm-origem="xml">XML (NF-e/NFC-e/CT-e)</button>
      <button type="button" class="pm-cp-tab" data-pm-origem="texto">Texto do comprovante / foto</button>
      <button type="button" class="pm-cp-tab" data-pm-origem="manual">Manual</button>
    </div>

    <div data-pm-painel-origem="xml">
      <div class="pm-cp-form">
        <div class="pm-cp-grid">
          <div>
            <label for="pm-cp-xml-arquivo">Arquivo XML da nota</label>
            <input id="pm-cp-xml-arquivo" type="file" accept=".xml,text/xml,application/xml" />
          </div>
          <div>
            <label for="pm-cp-chave">Ou chave de acesso (44 dígitos)</label>
            <input id="pm-cp-chave" type="text" inputmode="numeric" autocomplete="off" placeholder="44 dígitos" />
          </div>
        </div>
        <div>
          <label for="pm-cp-xml-texto">Ou cole o XML em texto</label>
          <textarea id="pm-cp-xml-texto" placeholder="Cole o XML…"></textarea>
        </div>
        <div class="pm-cp-actions">
          <button type="button" class="pm-cp-btn pm-cp-btn-primary" id="pm-cp-btn-previa-xml">Ler XML e mostrar prévia</button>
        </div>
      </div>
    </div>

    <div data-pm-painel-origem="texto" hidden>
      <div class="pm-cp-form">
        <div>
          <label for="pm-cp-foto">Foto do comprovante</label>
          <input id="pm-cp-foto" type="file" accept="image/*" />
          <p class="pm-cp-muted" id="pm-cp-ocr-info" hidden></p>
        </div>
        <div>
          <label for="pm-cp-texto">Texto do comprovante / OCR</label>
          <textarea id="pm-cp-texto" placeholder="Ex.:&#10;2 x Tela LCD 6.1 R$ 159,90&#10;Cabo USB-C 1 UN 25,00 25,00&#10;TOTAL 184,90"></textarea>
        </div>
        <div class="pm-cp-actions">
          <button type="button" class="pm-cp-btn pm-cp-btn-primary" id="pm-cp-btn-previa-texto">Extrair itens do texto</button>
        </div>
      </div>
    </div>

    <div data-pm-painel-origem="manual" hidden>
      <div class="pm-cp-actions">
        <button type="button" class="pm-cp-btn pm-cp-btn-primary" id="pm-cp-btn-manual">Começar compra manual</button>
      </div>
    </div>

    <div id="pm-cp-previa" hidden></div>
  </section>

  <?php if (!empty($pmInfo)): ?>
  <div class="pm-info-rodape">
    <?= !empty($pmInfo['conectado']) ? 'Integração extra via Painel Master' : 'Sem conexão com o Painel · Integração extra via Painel Master' ?>
    · Painel v<?= $h($pmInfo['painel_versao'] ?? '—') ?> · Compras v<?= $h($pmInfo['modulo_versao']) ?>
  · © <?= date('Y') ?> Edgar Meireles · <a href="https://github.com/ICCodeLib/-Map-OS---Painel-Extra" target="_blank" rel="noopener">GitHub</a>
  </div>
  <?php endif; ?>
</div>
