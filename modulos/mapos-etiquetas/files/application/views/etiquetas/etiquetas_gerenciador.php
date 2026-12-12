<?php
defined('BASEPATH') or exit('No direct script access allowed');
/**
 * Gerenciador de Impressões v1.0.1 — tela própria grande (subitem/aba
 * dentro de Extras → Config. do Painel, sem item/grupo próprio no
 * menu; só quem tem acesso às configurações).
 * Modelos pré-definidos (select) com editor visual da etiqueta
 * (arrastar/redimensionar elementos, texto e imagem; layout em %),
 * impressora padrão por tipo com ícone, perfis de impressora,
 * servidor Windows e log. Dados só pelo
 * Painel (impressoes/estado); CSS embutido com nonce idêntico aos
 * arquivos externos (pm_etiquetas.css + pm_impressoes.css), JS pela
 * rota asset_js_impressoes + arquivo como reserva. Zero style=/JS
 * inline; tamanhos da prévia via CSSOM.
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
$pmJsFile = APPPATH . '../assets/js/pm_impressoes.js';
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
<script defer src="<?= site_url('etiquetas/asset_js_impressoes') ?>?v=<?= $h($pmJsV) ?>"></script>
<script defer src="<?= base_url('assets/js/pm_impressoes.js') ?>?v=<?= $h($pmJsV) ?>"></script>
<div id="pm-etiquetas-app" data-pagina="gerenciador" data-pm-tutorial-tela="impressoes-admin" data-pm-tutorial-url="<?= site_url('tutorial') ?>" data-pm-layout="mapos-etiquetas-1.0.1"
     data-csrf-name="<?= $h($csrfName) ?>" data-csrf-hash="<?= $h($csrfHash) ?>"
     data-url-estado="<?= site_url('etiquetas/ajax_estado') ?>"
     data-url-impressoes-estado="<?= site_url('etiquetas/ajax_impressoes_estado') ?>"
     data-url-modelo-salvar="<?= site_url('etiquetas/ajax_modelo_salvar') ?>"
     data-url-modelo-excluir="<?= site_url('etiquetas/ajax_modelo_excluir') ?>"
     data-url-modelo-padrao="<?= site_url('etiquetas/ajax_modelo_padrao') ?>"
     data-url-impressora-salvar="<?= site_url('etiquetas/ajax_impressora_salvar') ?>"
     data-url-impressora-excluir="<?= site_url('etiquetas/ajax_impressora_excluir') ?>"
     data-url-padroes-salvar="<?= site_url('etiquetas/ajax_padroes_salvar') ?>"
     data-url-log="<?= site_url('etiquetas/ajax_impressoes_log') ?>"
     data-url-servidor-token="<?= site_url('etiquetas/ajax_servidor_token') ?>"
     data-url-servidor-zip="<?= site_url('etiquetas/servidor_zip') ?>"
     data-url-codigo="<?= site_url('etiquetas/ajax_codigo') ?>"
     data-url-imprimir="<?= site_url('etiquetas/imprimir') ?>"
     data-url-relatorios="<?= site_url('etiquetas/relatorios') ?>"
     data-url-config-central="<?= site_url('painel_configuracoes') ?>?modulo=mapos-etiquetas">
  <div class="pm-etq-js-alerta" id="pm-etq-js-alerta">⚠ Os botões desta tela não responderam: o JavaScript do módulo não carregou nesta base. No Painel Master, importe o Gerenciador de Impressões v1.0.1 e clique em "Aplicar nas bases marcadas" (não "Só no catálogo"); depois recarregue com Ctrl+F5.</div>
  <script type="application/json" id="pm-etiquetas-dados" nonce="<?= $h($nonce) ?>"><?= $dadosJson ?></script>

  <div class="pm-etq-header">
    <div>
      <h2 class="pm-etq-title">Gerenciador de Impressões <span class="pm-etq-selo">v1.0.1</span>
        <?php if (!empty($pmAjuda) && (!empty($pmAjuda['objetivo']) || !empty($pmAjuda['secoes']))): ?><button type="button" class="pm-ajuda-btn" data-pm-ajuda data-pm-ajuda-json="<?= htmlspecialchars(json_encode($pmAjuda, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), ENT_QUOTES, 'UTF-8') ?>" title="Ajuda — como funciona o Gerenciador de Impressões" aria-label="Ajuda — como funciona o Gerenciador de Impressões">?</button><?php endif; ?>
      </h2>
    </div>
    <a class="pm-etq-btn pm-etq-btn-sm" href="<?= site_url('etiquetas/avulso') ?>">Imprimir avulso</a>
    <a class="pm-etq-btn pm-etq-btn-sm" href="<?= site_url('painel_configuracoes') ?>?modulo=mapos-etiquetas">← Config. do Painel</a>
  </div>
  <?php if (!empty($erroPainel)): ?><div class="pm-etq-alert pm-etq-alert-err"><?= $h($erroPainel) ?></div><?php endif; ?>
  <div class="pm-etq-alert" id="pm-etq-feedback" hidden></div>

  <nav class="pm-etq-tabs" aria-label="Seções do Gerenciador de Impressões" data-pm-tour="etq-abas">
    <button type="button" class="pm-etq-tab active" data-aba="modelos">Etiquetas</button>
    <button type="button" class="pm-etq-tab" data-aba="padroes">Impressora padrão</button>
    <button type="button" class="pm-etq-tab" data-aba="impressoras">Impressoras</button>
    <button type="button" class="pm-etq-tab" data-aba="servidor">Servidor</button>
  </nav>

  <section class="pm-imp-secao" data-secao="modelos">
    <div class="pm-etq-card">
      <h3>Editar etiqueta</h3>
      <div class="pm-etq-grid">
        <div data-pm-tour="etq-modelo"><label for="pm-imp-situacao">Situação</label><select id="pm-imp-situacao"></select></div>
        <div><label for="pm-imp-modelo">Modelo</label><select id="pm-imp-modelo"></select></div>
        <div class="pm-etq-actions pm-imp-acoes-modelo">
          <button type="button" class="pm-etq-btn" id="pm-imp-modelo-novo">Novo modelo</button>
          <button type="button" class="pm-etq-btn" id="pm-imp-modelo-padrao">Tornar padrão ★</button>
          <button type="button" class="pm-etq-btn" id="pm-imp-modelo-excluir">Excluir</button>
        </div>
      </div>
      <div class="pm-etq-grid-2 pm-imp-modelo-grade">
        <form class="pm-etq-form" id="pm-imp-modelo-form">
          <div><label for="pm-imp-nome">Nome do modelo</label><input id="pm-imp-nome" type="text" maxlength="120" /></div>
          <div class="pm-etq-grid">
            <div><label for="pm-imp-largura">Largura (mm)</label><input id="pm-imp-largura" type="number" min="20" max="210" step="0.5" /></div>
            <div><label for="pm-imp-altura">Altura (mm)</label><input id="pm-imp-altura" type="number" min="10" max="297" step="0.5" /></div>
            <div><label for="pm-imp-codigo-tipo">Código na etiqueta</label><select id="pm-imp-codigo-tipo"></select></div>
          </div>
          <details class="pm-imp-detalhes">
            <summary>Ajustes finos</summary>
            <div class="pm-etq-grid">
              <div><label for="pm-imp-fonte">Fonte</label><select id="pm-imp-fonte"></select></div>
              <div><label for="pm-imp-fonte-tamanho">Tamanho da fonte (pt)</label><input id="pm-imp-fonte-tamanho" type="number" min="6" max="72" step="0.5" /></div>
              <div><label for="pm-imp-codigo-fonte">Código do item</label><select id="pm-imp-codigo-fonte"></select></div>
            </div>
          </details>
          <label class="pm-etq-check"><input type="checkbox" id="pm-imp-modelo-eh-padrao" /> Modelo padrão desta situação</label>
          <div class="pm-etq-actions">
            <button type="submit" class="pm-etq-btn pm-etq-btn-primary" id="pm-imp-modelo-salvar">Salvar modelo</button>
            <span class="pm-etq-muted" id="pm-imp-modelo-info"></span>
          </div>
        </form>
        <div class="pm-imp-editor-coluna">
          <div class="pm-imp-editor-barra" aria-label="Adicionar elemento">
            <select id="pm-imp-add-campo" aria-label="Campo para adicionar"></select>
            <button type="button" class="pm-etq-btn pm-etq-btn-sm" id="pm-imp-add-campo-btn">+ Campo</button>
            <button type="button" class="pm-etq-btn pm-etq-btn-sm" id="pm-imp-add-texto">+ Texto</button>
            <button type="button" class="pm-etq-btn pm-etq-btn-sm" id="pm-imp-add-imagem">Imagem…</button>
            <input type="file" id="pm-imp-imagem-arquivo" accept="image/*" hidden />
            <input type="url" id="pm-imp-imagem-url" placeholder="URL https da imagem" aria-label="URL https da imagem" />
            <button type="button" class="pm-etq-btn pm-etq-btn-sm" id="pm-imp-add-imagem-url">+ URL</button>
          </div>
          <div class="pm-imp-editor-palco-wrap" id="pm-imp-editor-wrap">
            <div class="pm-imp-editor-palco" id="pm-imp-previa-palco" aria-label="Etiqueta — arraste os elementos"></div>
          </div>
          <div class="pm-imp-editor-selecionado" id="pm-imp-selecionado" hidden>
            <span class="pm-imp-sel-nome" id="pm-imp-sel-nome"></span>
            <input type="text" id="pm-imp-sel-texto" maxlength="255" placeholder="Texto" aria-label="Texto do elemento" hidden />
            <button type="button" class="pm-etq-btn pm-etq-btn-sm" data-sel-acao="alinhar-left" title="Alinhar à esquerda" aria-label="Alinhar à esquerda">⇤</button>
            <button type="button" class="pm-etq-btn pm-etq-btn-sm" data-sel-acao="alinhar-center" title="Centralizar o texto" aria-label="Centralizar o texto">↔</button>
            <button type="button" class="pm-etq-btn pm-etq-btn-sm" data-sel-acao="alinhar-right" title="Alinhar à direita" aria-label="Alinhar à direita">⇥</button>
            <button type="button" class="pm-etq-btn pm-etq-btn-sm" data-sel-acao="centralizar" title="Centralizar na etiqueta" aria-label="Centralizar na etiqueta">⊙</button>
            <button type="button" class="pm-etq-btn pm-etq-btn-sm" data-sel-acao="fonte-menos" title="Fonte menor" aria-label="Fonte menor">A−</button>
            <button type="button" class="pm-etq-btn pm-etq-btn-sm" data-sel-acao="fonte-mais" title="Fonte maior" aria-label="Fonte maior">A+</button>
            <button type="button" class="pm-etq-btn pm-etq-btn-sm" data-sel-acao="negrito" title="Negrito" aria-label="Negrito"><strong>N</strong></button>
            <button type="button" class="pm-etq-btn pm-etq-btn-sm" data-sel-acao="frente" title="Trazer para a frente" aria-label="Trazer para a frente">⬆</button>
            <button type="button" class="pm-etq-btn pm-etq-btn-sm" data-sel-acao="excluir" title="Excluir elemento" aria-label="Excluir elemento">✕</button>
          </div>
          <div class="pm-etq-grid">
            <div><label for="pm-imp-previa-impressora">Impressora da prévia</label>
            <select id="pm-imp-previa-impressora"></select></div>
          </div>
          <p class="pm-etq-muted" id="pm-imp-previa-info"></p>
        </div>
      </div>
    </div>
  </section>

  <section class="pm-imp-secao" data-secao="padroes" hidden>
    <div class="pm-etq-card">
      <h3>Botão da OS</h3>
      <div class="pm-imp-os-auto-previa" id="pm-imp-os-auto"></div>
    </div>
    <div class="pm-etq-card">
      <h3>Impressora padrão por tipo</h3>
      <div id="pm-imp-padroes"></div>
      <div class="pm-etq-actions pm-imp-salvar-fixo">
        <button type="button" class="pm-etq-btn pm-etq-btn-primary" id="pm-imp-padroes-salvar">Salvar padrões e ícones</button>
      </div>
    </div>
  </section>

  <section class="pm-imp-secao" data-secao="impressoras" hidden>
    <div class="pm-etq-card">
      <h3>Impressoras e perfis</h3>
      <div class="pm-etq-grid">
        <div><label for="pm-imp-impressora">Impressora cadastrada</label><select id="pm-imp-impressora"></select></div>
        <div class="pm-etq-actions pm-imp-acoes-modelo">
          <button type="button" class="pm-etq-btn" id="pm-imp-impressora-nova">Nova impressora</button>
          <button type="button" class="pm-etq-btn" id="pm-imp-impressora-excluir">Excluir</button>
        </div>
      </div>
      <form class="pm-etq-form pm-imp-modelo-grade" id="pm-imp-impressora-form">
        <div class="pm-etq-grid">
          <div><label for="pm-imp-imp-nome">Nome</label><input id="pm-imp-imp-nome" type="text" maxlength="120" placeholder="Ex.: Argox da bancada" /></div>
          <div><label for="pm-imp-imp-perfil">Perfil</label><select id="pm-imp-imp-perfil"></select></div>
          <div><label for="pm-imp-imp-tipo">Tipo</label>
            <select id="pm-imp-imp-tipo">
              <option value="etiqueta">Etiqueta (rolo)</option>
              <option value="termica">Térmica (bobina)</option>
              <option value="a4">Folha A4</option>
            </select></div>
        </div>
        <details class="pm-imp-detalhes">
          <summary>Ajuste de posição e colunas</summary>
          <div class="pm-etq-grid">
          <div><label for="pm-imp-imp-largura">Largura (mm)</label><input id="pm-imp-imp-largura" type="number" min="30" max="297" step="0.5" /></div>
          <div><label for="pm-imp-imp-colunas">Colunas (80 mm: 2 ou 3)</label>
            <select id="pm-imp-imp-colunas">
              <option value="1">1 coluna</option>
              <option value="2">2 colunas</option>
              <option value="3">3 colunas</option>
            </select></div>
          <div><label for="pm-imp-imp-offset-x">Posição X (mm, −20 a 20)</label><input id="pm-imp-imp-offset-x" type="number" min="-20" max="20" step="0.5" /></div>
          <div><label for="pm-imp-imp-offset-y">Posição Y (mm, −20 a 20)</label><input id="pm-imp-imp-offset-y" type="number" min="-20" max="20" step="0.5" /></div>
          </div>
        </details>
        <div><label for="pm-imp-imp-windows">Nome no Windows</label><input id="pm-imp-imp-windows" type="text" maxlength="190" placeholder="Nome exato no Windows" /></div>
        <label class="pm-etq-check"><input type="checkbox" id="pm-imp-imp-ativo" /> Impressora ativa</label>
        <div class="pm-etq-actions">
          <button type="submit" class="pm-etq-btn pm-etq-btn-primary">Salvar impressora</button>
          </div>
      </form>
    </div>
  </section>

  <section class="pm-imp-secao" data-secao="servidor" hidden>
    <div class="pm-etq-card">
      <h3>Servidor de impressões (Windows)</h3>
      <p class="pm-etq-muted" id="pm-imp-servidor-estado"></p>
      <div class="pm-etq-actions">
        <a class="pm-etq-btn pm-etq-btn-primary" id="pm-imp-servidor-zip" href="<?= site_url('etiquetas/servidor_zip') ?>">Baixar servidor (ZIP)</a>
        <button type="button" class="pm-etq-btn" id="pm-imp-servidor-token">Gerar token do servidor</button>
      </div>
      <div class="pm-etq-alert pm-etq-alert-warn" id="pm-imp-token-box" hidden></div>
    </div>
    <div class="pm-etq-card">
      <h3>Log de impressões</h3>
      <div class="pm-etq-actions" data-pm-tour="etq-log">
        <button type="button" class="pm-etq-btn" id="pm-imp-log-atualizar">Atualizar log</button>
        <button type="button" class="pm-etq-btn" id="pm-imp-conferir-app">Conferir app/impressora</button>
        <select id="pm-imp-log-status" aria-label="Filtrar por status">
          <option value="">Todos os status</option>
          <option value="ok">OK</option>
          <option value="erro">Erro</option>
          <option value="fila">Na fila</option>
          <option value="cancelada">Cancelada</option>
        </select>
        <input id="pm-imp-log-terminal" type="search" placeholder="Terminal" aria-label="Filtrar por terminal" />
        <a class="pm-etq-btn" href="<?= site_url('etiquetas/relatorios') ?>">Relatórios de impressões</a>
        <span class="pm-etq-muted" id="pm-imp-log-info"></span>
      </div>
      <p class="pm-etq-muted" id="pm-imp-terminal-estado"></p>
      <div id="pm-imp-log-resumo"></div>
      <div id="pm-imp-log"><div class="pm-etq-vazio">Abra esta aba para carregar o log.</div></div>
    </div>
  </section>

  <?php if (!empty($pmInfo)): ?>
  <div class="pm-info-rodape">
    <?= !empty($pmInfo['conectado']) ? 'Integração extra via Painel Master' : 'Sem conexão com o Painel · Integração extra via Painel Master' ?>
    · Painel v<?= $h($pmInfo['painel_versao'] ?? '—') ?> · Gerenciador de Impressões v<?= $h($pmInfo['modulo_versao']) ?>
  · © <?= date('Y') ?> Edgar Meireles · <a href="https://github.com/ICCodeLib/-Map-OS---Painel-Extra" target="_blank" rel="noopener">GitHub</a>
  </div>
  <?php endif; ?>
</div>
