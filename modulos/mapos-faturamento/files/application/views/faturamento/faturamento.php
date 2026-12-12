<?php
defined('BASEPATH') or exit('No direct script access allowed');
$csrfName = $this->security->get_csrf_token_name();
$csrfHash = $this->security->get_csrf_hash();
$h = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
$dadosJson = json_encode(['estado' => $estado ?? [], 'usuario' => $usuario ?? [],
    'pagina' => $pagina ?? 'faturar',
    'relatorios_ocultos' => !empty($relatoriosCentralizadosOcultar)],
    JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP);
$pmCssFile = APPPATH . '../assets/css/pm_faturamento.css';
$pmCss = is_file($pmCssFile) ? (string)file_get_contents($pmCssFile) : '';
$pmCssV = is_file($pmCssFile) ? (string)filemtime($pmCssFile) : '1';
$pmJsFile = APPPATH . '../assets/js/pm_faturamento.js';
$pmJsV = is_file($pmJsFile) ? (string)filemtime($pmJsFile) : '1';
$podeRelatorios = !empty($estado['usuario']['pode_relatorios']);
$podeFinanceiro = !empty($estado['usuario']['pode_financeiro']) || !empty($usuario['usuario_admin']);
$ehAdminBase = !empty($usuario['usuario_admin']);
?>
<link rel="stylesheet" href="<?= base_url('assets/css/pm_faturamento.css') ?>?v=<?= $h($pmCssV) ?>" />
<style nonce="<?= function_exists('segurancaNonceAtual') ? e(segurancaNonceAtual()) : '' ?>"><?= $pmCss ?></style>
<link rel="stylesheet" href="<?= base_url('assets/css/pm_ajuda.css') ?>?v=<?= is_file(APPPATH . '../assets/css/pm_ajuda.css') ? (string)filemtime(APPPATH . '../assets/css/pm_ajuda.css') : '1' ?>" />
<link rel="stylesheet" href="<?= base_url('assets/css/pm_relatorios_comum.css') ?>?v=<?= is_file(APPPATH . '../assets/css/pm_relatorios_comum.css') ? (string)filemtime(APPPATH . '../assets/css/pm_relatorios_comum.css') : '1' ?>" />
<script defer src="<?= base_url('assets/js/pm_relatorios_comum.js') ?>?v=<?= is_file(APPPATH . '../assets/js/pm_relatorios_comum.js') ? (string)filemtime(APPPATH . '../assets/js/pm_relatorios_comum.js') : '1' ?>"></script>
<script defer src="<?= base_url('assets/js/pm_ajuda.js') ?>?v=<?= is_file(APPPATH . '../assets/js/pm_ajuda.js') ? (string)filemtime(APPPATH . '../assets/js/pm_ajuda.js') : '1' ?>"></script>
<link rel="stylesheet" href="<?= base_url('assets/css/pm_tutorial.css') ?>?v=<?= is_file(APPPATH . '../assets/css/pm_tutorial.css') ? (string)filemtime(APPPATH . '../assets/css/pm_tutorial.css') : '1' ?>" />
<script defer src="<?= base_url('assets/js/pm_tutorial.js') ?>?v=<?= is_file(APPPATH . '../assets/js/pm_tutorial.js') ? (string)filemtime(APPPATH . '../assets/js/pm_tutorial.js') : '1' ?>"></script>
<script defer src="<?= site_url('faturamento/asset_js') ?>?v=<?= $h($pmJsV) ?>"></script>
<script defer src="<?= base_url('assets/js/pm_faturamento.js') ?>?v=<?= $h($pmJsV) ?>"></script>
<div id="pm-faturamento-app" data-pm-tutorial-tela="faturamento" data-pm-tutorial-url="<?= site_url('tutorial') ?>" data-pagina="<?= $h($pagina ?? 'faturar') ?>" data-pm-layout="mapos-faturamento-1.0.1"
     data-csrf-name="<?= $h($csrfName) ?>" data-csrf-hash="<?= $h($csrfHash) ?>"
     data-url-estado="<?= site_url('faturamento/ajax_estado') ?>"
     data-url-listar="<?= site_url('faturamento/ajax_listar') ?>"
     data-url-clientes="<?= site_url('faturamento/ajax_clientes') ?>"
     data-url-faturar="<?= site_url('faturamento/ajax_faturar') ?>"
     data-url-historico="<?= site_url('faturamento/ajax_historico') ?>"
     data-url-parciais="<?= site_url('faturamento/ajax_parciais') ?>"
     data-url-parcial-criar="<?= site_url('faturamento/ajax_parcial_criar') ?>"
     data-url-parcial-restante="<?= site_url('faturamento/ajax_parcial_restante') ?>"
     data-url-parcial-baixar="<?= site_url('faturamento/ajax_parcial_baixar') ?>"
     data-url-financeiro-config="<?= site_url('faturamento/ajax_financeiro_config') ?>"
     data-url-relatorios="<?= site_url('faturamento/ajax_relatorios') ?>"
     data-url-funcionarios="<?= site_url('faturamento/ajax_funcionarios') ?>"
     data-url-funcionario-salvar="<?= site_url('faturamento/ajax_funcionario_salvar') ?>"
     data-url-usuarios-vinculo="<?= site_url('faturamento/ajax_usuarios_vinculo') ?>"
     data-url-funcionario-comissao="<?= site_url('faturamento/ajax_funcionario_comissao') ?>"
     data-url-holerites="<?= site_url('faturamento/ajax_holerites') ?>"
     data-url-holerite-detalhe="<?= site_url('faturamento/ajax_holerite_detalhe') ?>"
     data-url-holerite-gerar="<?= site_url('faturamento/ajax_holerite_gerar') ?>"
     data-url-holerite-financeiro="<?= site_url('faturamento/ajax_holerite_financeiro') ?>"
     data-url-holerite-cancelar="<?= site_url('faturamento/ajax_holerite_cancelar') ?>"
     data-url-terceirizados="<?= site_url('faturamento/ajax_terceirizados') ?>"
     data-url-terceirizado-salvar="<?= site_url('faturamento/ajax_terceirizado_salvar') ?>"
     data-url-terceirizado-pagar="<?= site_url('faturamento/ajax_terceirizado_pagar') ?>"
     data-url-terceirizado-pagamentos="<?= site_url('faturamento/ajax_terceirizado_pagamentos') ?>"
     data-url-terceirizado-financeiro="<?= site_url('faturamento/ajax_terceirizado_financeiro') ?>">
  <div class="pm-ft-js-alerta" id="pm-ft-js-alerta">⚠ Os botões desta tela não responderam: o JavaScript do módulo não carregou nesta base. No Painel Master, importe Faturamento v1.0.1 e clique em "Aplicar nas bases marcadas" (não "Só no catálogo"); depois recarregue com Ctrl+F5.</div>
  <script type="application/json" id="pm-faturamento-dados" nonce="<?= function_exists('segurancaNonceAtual') ? e(segurancaNonceAtual()) : '' ?>"><?= $dadosJson ?></script>

  <div class="pm-ft-header">
    <h2 class="pm-ft-title">Faturamento <span class="pm-ft-selo">v1.0.1</span> <?php if (!empty($pmAjuda) && (!empty($pmAjuda['objetivo']) || !empty($pmAjuda['secoes']))): ?><button type="button" class="pm-ajuda-btn" data-pm-ajuda data-pm-ajuda-json="<?= htmlspecialchars(json_encode($pmAjuda, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), ENT_QUOTES, 'UTF-8') ?>" title="Ajuda — como funciona Faturamento" aria-label="Ajuda — como funciona Faturamento">?</button><?php endif; ?></h2>
  </div>
  <nav class="pm-ft-tabs" aria-label="Faturamento">
    <a class="pm-ft-tab<?= ($pagina ?? 'faturar') === 'faturar' ? ' active' : '' ?>" data-pm-tour="ft-aba" href="<?= site_url('faturamento') ?>">Faturar em lote</a>
    <a class="pm-ft-tab<?= ($pagina ?? '') === 'parciais' ? ' active' : '' ?>" href="<?= site_url('faturamento/parciais') ?>">Parciais</a>
    <?php if ($podeFinanceiro): ?><a class="pm-ft-tab<?= ($pagina ?? '') === 'holerites' ? ' active' : '' ?>" href="<?= site_url('faturamento/holerites') ?>">Holerites</a>
    <a class="pm-ft-tab<?= ($pagina ?? '') === 'terceirizados' ? ' active' : '' ?>" href="<?= site_url('faturamento/terceirizados') ?>">Terceirizados</a><?php endif; ?>
    <?php if ($ehAdminBase): ?><a class="pm-ft-tab<?= ($pagina ?? '') === 'financeiro' ? ' active' : '' ?>" href="<?= site_url('faturamento/financeiro') ?>">Financeiro</a><?php endif; ?>
    <?php if ($podeRelatorios && empty($relatoriosCentralizadosOcultar)): ?><a class="pm-ft-tab<?= ($pagina ?? '') === 'relatorios' ? ' active' : '' ?>" href="<?= site_url('faturamento/relatorios') ?>">Relatórios</a><?php endif; ?>
  </nav>
  <?php if (!empty($erroPainel)): ?><div class="pm-ft-alert pm-ft-alert-err"><?= $h($erroPainel) ?></div><?php endif; ?>
  <div class="pm-ft-alert" id="pm-ft-feedback" hidden></div>

  <?php if (($pagina ?? '') === 'parciais'): ?>
  <section class="pm-ft-card">
    <h3>Nova fatura parcial</h3>
    <div class="pm-ft-grid">
      <div><label for="pm-ft-pc-origem">Origem</label>
        <select id="pm-ft-pc-origem">
          <option value="venda">Venda</option><option value="os">OS</option>
          <option value="pedido">Pedido</option><option value="despesa">Despesa / conta a pagar</option>
        </select></div>
      <div id="pm-ft-pc-numero-box"><label for="pm-ft-pc-numero">Número</label>
        <input id="pm-ft-pc-numero" type="number" min="1" inputmode="numeric" /></div>
      <div id="pm-ft-pc-despesa-box" hidden><label for="pm-ft-pc-descricao">Descrição da despesa</label>
        <input id="pm-ft-pc-descricao" type="text" maxlength="180" /></div>
      <div id="pm-ft-pc-fornecedor-box" hidden><label for="pm-ft-pc-fornecedor">Fornecedor</label>
        <input id="pm-ft-pc-fornecedor" type="text" maxlength="180" /></div>
      <div id="pm-ft-pc-total-box" hidden><label for="pm-ft-pc-total">Total (R$)</label>
        <input id="pm-ft-pc-total" type="number" min="0" step="0.01" inputmode="decimal" /></div>
      <div><label for="pm-ft-pc-adiantamento">Adiantamento (R$)</label>
        <input id="pm-ft-pc-adiantamento" type="number" min="0" step="0.01" inputmode="decimal" value="0" /></div>
      <div><label for="pm-ft-pc-forma-adiantamento">Forma do adiantamento</label>
        <select id="pm-ft-pc-forma-adiantamento"></select></div>
      <div><label for="pm-ft-pc-data-adiantamento">Data do adiantamento</label>
        <input id="pm-ft-pc-data-adiantamento" type="date" /></div>
      <div><label for="pm-ft-pc-forma-restante">Restante em</label>
        <select id="pm-ft-pc-forma-restante"></select></div>
      <div><label for="pm-ft-pc-parcelas">Parcelas do restante</label>
        <input id="pm-ft-pc-parcelas" type="number" min="0" max="12" step="1" value="1" /></div>
      <div><label for="pm-ft-pc-vencimento">1º vencimento</label>
        <input id="pm-ft-pc-vencimento" type="date" /></div>
      <div><label for="pm-ft-pc-intervalo">Intervalo (dias)</label>
        <input id="pm-ft-pc-intervalo" type="number" min="1" max="365" step="1" value="30" /></div>
    </div>
    <div class="pm-ft-actions pm-ft-mais">
      <button type="button" class="pm-ft-btn pm-ft-btn-primary" id="pm-ft-btn-parcial-criar">Registrar parcial</button>
    </div>
  </section>
  <section class="pm-ft-card">
    <div class="pm-ft-lista-topo"><h3>Planos parciais</h3>
      <select id="pm-ft-pc-filtro-status" aria-label="Status">
        <option value="">Todos</option><option value="aberto">Aberto</option>
        <option value="parcial">Parcial</option><option value="faturado">Faturado</option>
        <option value="quitado">Quitado</option>
      </select></div>
    <div id="pm-ft-parciais"><div class="pm-ft-vazio">Carregando…</div></div>
  </section>
  <?php elseif (($pagina ?? '') === 'holerites'): ?>
  <section class="pm-ft-card">
    <div class="pm-ft-lista-topo"><h3>Funcionários</h3>
      <button type="button" class="pm-ft-btn pm-ft-btn-primary" id="pm-ft-btn-novo-funcionario">+ Novo funcionário</button></div>
    <div class="pm-ft-grid"><div><label for="pm-ft-func-busca">Buscar funcionário</label>
      <input id="pm-ft-func-busca" type="search" placeholder="Nome, cargo ou login" autocomplete="off" /></div></div>
    <div id="pm-ft-funcionarios"><div class="pm-ft-vazio">Carregando…</div></div>
  </section>
  <section class="pm-ft-card">
    <h3>Gerar holerite</h3>
    <div class="pm-ft-grid">
      <div><label for="pm-ft-hol-funcionario">Funcionário</label>
        <select id="pm-ft-hol-funcionario"><option value="">Selecione…</option></select></div>
      <div><label for="pm-ft-hol-competencia">Competência</label>
        <input id="pm-ft-hol-competencia" type="month" value="<?= date('Y-m') ?>" /></div>
      <div><label for="pm-ft-hol-forma">Forma</label>
        <select id="pm-ft-hol-forma"></select></div>
      <div><label for="pm-ft-hol-vencimento">Vencimento</label>
        <input id="pm-ft-hol-vencimento" type="date" /></div>
      <div><label><input id="pm-ft-hol-pago" type="checkbox" /> Já pago</label></div>
      <div><label><input id="pm-ft-hol-comissao" type="checkbox" checked /> Incluir comissão do PDV</label></div>
    </div>
    <h4>Proventos</h4>
    <div id="pm-ft-hol-proventos"></div>
    <button type="button" class="pm-ft-btn" id="pm-ft-btn-add-provento">+ Provento</button>
    <h4>Descontos</h4>
    <div id="pm-ft-hol-descontos"></div>
    <button type="button" class="pm-ft-btn" id="pm-ft-btn-add-desconto">+ Desconto</button>
    <p class="pm-ft-muted" id="pm-ft-hol-resumo"></p>
    <div class="pm-ft-actions pm-ft-mais">
      <button type="button" class="pm-ft-btn pm-ft-btn-primary" id="pm-ft-btn-holerite-gerar">Gerar holerite</button>
    </div>
  </section>
  <section class="pm-ft-card">
    <h3>Holerites gerados</h3>
    <div id="pm-ft-holerites"><div class="pm-ft-vazio">Carregando…</div></div>
  </section>
  <div id="pm-ft-holerite-impressao" class="pm-ft-impressao" hidden></div>
  <?php elseif (($pagina ?? '') === 'terceirizados'): ?>
  <section class="pm-ft-card">
    <div class="pm-ft-lista-topo"><h3>Terceirizados</h3>
      <button type="button" class="pm-ft-btn pm-ft-btn-primary" id="pm-ft-btn-novo-terceirizado">+ Novo terceirizado</button></div>
    <div id="pm-ft-terceirizados"><div class="pm-ft-vazio">Carregando…</div></div>
  </section>
  <section class="pm-ft-card">
    <h3>Pagar terceirizado</h3>
    <div class="pm-ft-grid">
      <div><label for="pm-ft-ter-terceirizado">Terceirizado</label>
        <select id="pm-ft-ter-terceirizado"><option value="">Selecione…</option></select></div>
      <div><label for="pm-ft-ter-descricao">Serviço / descrição</label>
        <input id="pm-ft-ter-descricao" type="text" maxlength="180" /></div>
      <div><label for="pm-ft-ter-valor">Valor (R$)</label>
        <input id="pm-ft-ter-valor" type="number" min="0" step="0.01" inputmode="decimal" /></div>
      <div><label for="pm-ft-ter-inicio">Período — início</label>
        <input id="pm-ft-ter-inicio" type="date" /></div>
      <div><label for="pm-ft-ter-fim">Período — fim</label>
        <input id="pm-ft-ter-fim" type="date" /></div>
      <div><label for="pm-ft-ter-forma">Forma</label>
        <select id="pm-ft-ter-forma"></select></div>
      <div><label for="pm-ft-ter-vencimento">Vencimento</label>
        <input id="pm-ft-ter-vencimento" type="date" /></div>
      <div><label><input id="pm-ft-ter-pago" type="checkbox" /> Já pago</label></div>
    </div>
    <div><label for="pm-ft-ter-obs">Observações (opcional)</label>
      <input id="pm-ft-ter-obs" type="text" maxlength="500" /></div>
    <div class="pm-ft-actions pm-ft-mais">
      <button type="button" class="pm-ft-btn pm-ft-btn-primary" id="pm-ft-btn-terceirizado-pagar">Gerar pagamento</button>
    </div>
  </section>
  <section class="pm-ft-card">
    <h3>Pagamentos gerados</h3>
    <div id="pm-ft-ter-pagamentos"><div class="pm-ft-vazio">Carregando…</div></div>
  </section>
  <?php elseif (($pagina ?? '') === 'financeiro'): ?>
  <div id="pm-ft-financeiro"><div class="pm-ft-vazio">Carregando configurações financeiras…</div></div>
  <?php elseif (($pagina ?? 'faturar') === 'relatorios'): ?>
  <div data-pm-rel-comum data-url="<?= site_url('faturamento/ajax_relatorios') ?>" data-titulo="Faturamento em Lote e Parciais"></div>
  <?php else: ?>
  <section class="pm-ft-card">
    <div class="pm-ft-tipos" role="tablist" aria-label="Tipo">
      <button type="button" class="pm-ft-tipo active" data-tipo="venda">Vendas</button>
      <button type="button" class="pm-ft-tipo" data-tipo="os">OS</button>
      <button type="button" class="pm-ft-tipo" data-tipo="pedido">Pedidos</button>
    </div>
    <div class="pm-ft-grid pm-ft-filtros">
      <div><label for="pm-ft-busca">Busca</label>
        <input id="pm-ft-busca" type="search" placeholder="Número ou cliente" autocomplete="off" /></div>
      <div class="pm-ft-busca-wrap"><label for="pm-ft-cliente">Cliente</label>
        <input id="pm-ft-cliente" type="search" placeholder="Digite 2 letras" autocomplete="off" />
        <div class="pm-ft-resultados" id="pm-ft-cliente-resultados" hidden></div>
        <div class="pm-ft-selecionado-box" id="pm-ft-cliente-selecionado" hidden></div></div>
      <div><label for="pm-ft-status">Status</label>
        <select id="pm-ft-status"><option value="">Todos faturáveis</option></select></div>
      <div><label for="pm-ft-de">De</label><input id="pm-ft-de" type="date" /></div>
      <div><label for="pm-ft-ate">Até</label><input id="pm-ft-ate" type="date" /></div>
    </div>
  </section>

  <section class="pm-ft-card">
    <div class="pm-ft-lista-topo">
      <label class="pm-ft-check"><input type="checkbox" id="pm-ft-sel-visiveis" data-pm-tour="ft-selecionar" /> Selecionar visíveis</label>
      <span class="pm-ft-muted" id="pm-ft-lista-info"></span>
    </div>
    <div id="pm-ft-lista"><div class="pm-ft-vazio">Carregando…</div></div>
    <div class="pm-ft-actions pm-ft-mais">
      <button type="button" class="pm-ft-btn" id="pm-ft-btn-mais" hidden>Mostrar mais</button>
    </div>
  </section>

  <div class="pm-ft-barra" id="pm-ft-barra">
    <div class="pm-ft-barra-info"><strong id="pm-ft-sel-total">0 selecionados · R$ 0,00</strong>
      <span class="pm-ft-muted" id="pm-ft-sel-detalhe"></span></div>
    <button type="button" class="pm-ft-btn pm-ft-btn-primary" id="pm-ft-btn-faturar" data-pm-tour="ft-faturar" disabled>Faturar selecionados</button>
  </div>

  <div id="pm-ft-resultado"></div>

  <details class="pm-ft-card pm-ft-detalhes" id="pm-ft-historico-box">
    <summary>Últimos lotes</summary>
    <div id="pm-ft-historico"><div class="pm-ft-vazio">Carregando…</div></div>
  </details>
  <?php endif; ?>

  <?php if (!empty($pmInfo)): ?>
  <div class="pm-info-rodape">
    <?= !empty($pmInfo['conectado']) ? 'Integração extra via Painel Master' : 'Sem conexão com o Painel · Integração extra via Painel Master' ?>
    · Painel v<?= $h($pmInfo['painel_versao'] ?? '—') ?> · Faturamento v<?= $h($pmInfo['modulo_versao']) ?>
  · © <?= date('Y') ?> Edgar Meireles · <a href="https://github.com/ICCodeLib/-Map-OS---Painel-Extra" target="_blank" rel="noopener">GitHub</a>
  </div>
  <?php endif; ?>
</div>
