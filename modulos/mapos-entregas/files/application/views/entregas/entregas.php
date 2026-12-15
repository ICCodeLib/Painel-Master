<?php
defined('BASEPATH') or exit('No direct script access allowed');
$csrfName = $this->security->get_csrf_token_name();
$csrfHash = $this->security->get_csrf_hash();
$h = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
$dadosJson = json_encode(['estado' => $estado ?? [], 'usuario' => $usuario ?? []], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP);
$pmCssFile = APPPATH . '../assets/css/pm_entregas.css';
$pmCss = is_file($pmCssFile) ? (string)file_get_contents($pmCssFile) : '';
$pmCssV = is_file($pmCssFile) ? (string)filemtime($pmCssFile) : '1';
$pmJsFile = APPPATH . '../assets/js/pm_entregas.js';
$pmJsV = is_file($pmJsFile) ? (string)filemtime($pmJsFile) : '1';
$hoje = date('Y-m-d');
?>
<link rel="stylesheet" href="<?= base_url('assets/css/pm_entregas.css') ?>?v=<?= $h($pmCssV) ?>" />
<style nonce="<?= function_exists('segurancaNonceAtual') ? e(segurancaNonceAtual()) : '' ?>"><?= $pmCss ?></style>
<link rel="stylesheet" href="<?= base_url('assets/css/pm_ajuda.css') ?>?v=<?= is_file(APPPATH . '../assets/css/pm_ajuda.css') ? (string)filemtime(APPPATH . '../assets/css/pm_ajuda.css') : '1' ?>" />
<link rel="stylesheet" href="<?= base_url('assets/css/pm_relatorios_comum.css') ?>?v=<?= is_file(APPPATH . '../assets/css/pm_relatorios_comum.css') ? (string)filemtime(APPPATH . '../assets/css/pm_relatorios_comum.css') : '1' ?>" />
<script defer src="<?= base_url('assets/js/pm_relatorios_comum.js') ?>?v=<?= is_file(APPPATH . '../assets/js/pm_relatorios_comum.js') ? (string)filemtime(APPPATH . '../assets/js/pm_relatorios_comum.js') : '1' ?>"></script>
<script defer src="<?= base_url('assets/js/pm_ajuda.js') ?>?v=<?= is_file(APPPATH . '../assets/js/pm_ajuda.js') ? (string)filemtime(APPPATH . '../assets/js/pm_ajuda.js') : '1' ?>"></script>
<link rel="stylesheet" href="<?= base_url('assets/css/pm_tutorial.css') ?>?v=<?= is_file(APPPATH . '../assets/css/pm_tutorial.css') ? (string)filemtime(APPPATH . '../assets/css/pm_tutorial.css') : '1' ?>" />
<script defer src="<?= base_url('assets/js/pm_tutorial.js') ?>?v=<?= is_file(APPPATH . '../assets/js/pm_tutorial.js') ? (string)filemtime(APPPATH . '../assets/js/pm_tutorial.js') : '1' ?>"></script>
<script defer src="<?= site_url('entregas/asset_js') ?>?v=<?= $h($pmJsV) ?>"></script>
<script defer src="<?= base_url('assets/js/pm_entregas.js') ?>?v=<?= $h($pmJsV) ?>"></script>
<div id="pm-entregas-app" data-pm-tutorial-tela="entregas" data-pm-tutorial-url="<?= site_url('tutorial') ?>" data-pm-layout="mapos-entregas-1.0.2"
     data-csrf-name="<?= $h($csrfName) ?>" data-csrf-hash="<?= $h($csrfHash) ?>"
     data-url-estado="<?= site_url('entregas/ajax_estado') ?>"
     data-url-quadro="<?= site_url('entregas/ajax_quadro') ?>"
     data-url-listar="<?= site_url('entregas/ajax_listar') ?>"
     data-url-viagens="<?= site_url('entregas/ajax_viagens') ?>"
     data-url-viagem-criar="<?= site_url('entregas/ajax_viagem_criar') ?>"
     data-url-viagem-vincular="<?= site_url('entregas/ajax_viagem_vincular') ?>"
     data-url-viagem-atribuir="<?= site_url('entregas/ajax_viagem_atribuir') ?>"
     data-url-viagem-status="<?= site_url('entregas/ajax_viagem_status') ?>"
     data-url-detalhe="<?= site_url('entregas/ajax_detalhe') ?>"
     data-url-resumo-externo="<?= site_url('entregas/ajax_resumo_externo') ?>"
     data-url-entregadores="<?= site_url('entregas/ajax_entregadores') ?>"
     data-url-rota="<?= site_url('entregas/ajax_rota') ?>"
     data-url-relatorios="<?= site_url('entregas/ajax_relatorios') ?>"
     data-url-clientes="<?= site_url('entregas/ajax_clientes') ?>"
     data-url-taxa="<?= site_url('entregas/ajax_taxa') ?>"
     data-url-whatsapp="<?= site_url('entregas/ajax_whatsapp') ?>"
     data-url-criar="<?= site_url('entregas/ajax_criar') ?>"
     data-url-editar="<?= site_url('entregas/ajax_editar') ?>"
     data-url-atribuir="<?= site_url('entregas/ajax_atribuir') ?>"
     data-url-status="<?= site_url('entregas/ajax_status') ?>"
     data-url-comprovante="<?= site_url('entregas/ajax_comprovante') ?>"
     data-url-confirmar="<?= site_url('entregas/ajax_confirmar') ?>"
     data-url-cancelar="<?= site_url('entregas/ajax_cancelar') ?>"
     data-url-regerar-codigo="<?= site_url('entregas/ajax_regerar_codigo') ?>"
     data-url-entregador-salvar="<?= site_url('entregas/ajax_entregador_salvar') ?>"
     data-url-entregador-disponibilidade="<?= site_url('entregas/ajax_entregador_disponibilidade') ?>"
     data-url-entregador-excluir="<?= site_url('entregas/ajax_entregador_excluir') ?>"
     data-url-rota-ordenar="<?= site_url('entregas/ajax_rota_ordenar') ?>"
     data-url-rota-sugerir="<?= site_url('entregas/ajax_rota_sugerir') ?>"
     data-url-rota-sugestao-decidir="<?= site_url('entregas/ajax_rota_sugestao_decidir') ?>"
     data-url-troco-confirmar="<?= site_url('entregas/ajax_troco_confirmar') ?>"
     data-url-origem="<?= site_url('entregas/ajax_origem') ?>"
     data-url-vincular-origem="<?= site_url('entregas/ajax_vincular_origem') ?>"
     data-url-acesso-status="<?= site_url('entregas/ajax_acesso_status') ?>"
     data-url-nova-tentativa="<?= site_url('entregas/ajax_nova_tentativa') ?>"
     data-url-geocodificar="<?= site_url('entregas/ajax_geocodificar') ?>"
     data-url-rastreio-gerar="<?= site_url('entregas/ajax_rastreio_gerar') ?>"
     data-url-exportar="<?= site_url('entregas/ajax_exportar') ?>"
     data-url-acesso-definir="<?= site_url('entregas/ajax_acesso_definir') ?>"
     data-url-acesso-codigo="<?= site_url('entregas/ajax_acesso_codigo') ?>"
     data-url-acesso-vincular="<?= site_url('entregas/ajax_acesso_vincular') ?>"
     data-url-usuarios="<?= site_url('entregas/ajax_usuarios') ?>"
     data-url-acesso-revogar="<?= site_url('entregas/ajax_acesso_revogar') ?>"
     data-url-mapa="<?= site_url('entregas/ajax_mapa') ?>"
     data-url-mapa-tile="<?= site_url('entregas/ajax_mapa_tile') ?>"
     data-url-alerta-enviar="<?= site_url('entregas/ajax_alerta_enviar') ?>"
     data-url-alertas="<?= site_url('entregas/ajax_alertas') ?>"
     data-url-mensagens="<?= site_url('entregas/ajax_mensagens') ?>"
     data-url-mensagens-contador="<?= site_url('entregas/ajax_mensagens_contador') ?>"
     data-url-mensagens-responder="<?= site_url('entregas/ajax_mensagens_responder') ?>"
     data-url-mensagens-lida="<?= site_url('entregas/ajax_mensagens_lida') ?>"
     data-url-rota-historico="<?= site_url('entregas/ajax_rota_historico') ?>"
     data-url-app-entregador="<?= rtrim((string)base_url(), '/') ?>/entregador/">
  <div class="pm-ent-js-alerta" id="pm-ent-js-alerta">⚠ Os botões desta tela não responderam: o JavaScript do módulo não carregou nesta base. No Painel Master, importe Entregas e Delivery v1.0.2 e clique em "Aplicar nas bases marcadas" (não "Só no catálogo"); depois recarregue com Ctrl+F5.</div>
  <script type="application/json" id="pm-entregas-dados" nonce="<?= function_exists('segurancaNonceAtual') ? e(segurancaNonceAtual()) : '' ?>"><?= $dadosJson ?></script>

  <div class="pm-ent-header">
    <div>
      <h2 class="pm-ent-title">Entregas e Delivery <span class="pm-ent-selo">v1.0.2</span> <?php if (!empty($pmAjuda) && (!empty($pmAjuda['objetivo']) || !empty($pmAjuda['secoes']))): ?><button type="button" class="pm-ajuda-btn" data-pm-ajuda data-pm-ajuda-json="<?= htmlspecialchars(json_encode($pmAjuda, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), ENT_QUOTES, 'UTF-8') ?>" title="Ajuda — como funciona Entregas e Delivery" aria-label="Ajuda — como funciona Entregas e Delivery">?</button><?php endif; ?></h2>
    </div>
    <div class="pm-ent-actions">
      <button type="button" class="pm-ent-btn pm-ent-btn-primary" id="pm-ent-btn-nova" data-pm-tour="ent-nova" data-requer="operar">+ Nova entrega</button>
      <button type="button" class="pm-ent-btn" id="pm-ent-btn-mapa" data-pm-tour="ent-mapa">Mapa ao vivo</button>
      <a class="pm-ent-btn" id="pm-ent-btn-baixar-app" href="<?= $h($apkUrl ?? (rtrim((string)base_url(), '/') . '/assets/instalador/Painel-Entregador.apk')) ?>" download="Painel-Entregador.apk">Baixar APK</a>
      <button type="button" class="pm-ent-btn pm-ent-btn-copiar-apk" data-apk-url="<?= $h($apkUrl ?? (rtrim((string)base_url(), '/') . '/assets/instalador/Painel-Entregador.apk')) ?>">Copiar link</button>
    </div>
  </div>

  <?php if (!empty($erroPainel)): ?><div class="pm-ent-alert pm-ent-alert-err"><?= $h($erroPainel) ?></div><?php endif; ?>
  <div class="pm-ent-alert pm-ent-alert-warn pm-ent-msg-aviso" id="pm-ent-msg-aviso" role="alert" hidden>
    <span id="pm-ent-msg-aviso-texto"></span>
    <button type="button" class="pm-ent-btn pm-ent-btn-sm" id="pm-ent-msg-aviso-abrir">Abrir mensagens</button>
  </div>
  <div class="pm-ent-alert" id="pm-ent-feedback" hidden></div>

  <section class="pm-ent-kanban-topo" aria-label="Quadro do dia">
    <div class="pm-ent-card pm-ent-kanban-card">
      <h3>Quadro do dia</h3>
      <div id="pm-ent-kanban-corpo">
      <div class="pm-ent-grid">
        <div>
          <label for="pm-ent-kanban-data">Dia</label>
          <input id="pm-ent-kanban-data" type="date" value="<?= $h($hoje) ?>" />
        </div>
        <div class="pm-ent-actions">
          <button type="button" class="pm-ent-btn" id="pm-ent-btn-kanban-atualizar">Atualizar</button>
        </div>
      </div>
        <div class="pm-ent-kanban" id="pm-ent-kanban" data-pm-tour="ent-kanban"><div class="pm-ent-vazia">Carregando entregas do dia…</div></div>
      </div>
    </div>
    <button type="button" class="pm-ent-kanban-seta" id="pm-ent-kanban-seta" aria-expanded="true" aria-controls="pm-ent-kanban-corpo" title="Ocultar quadro do dia" aria-label="Ocultar quadro do dia"><span aria-hidden="true">⌃</span></button>
  </section>

  <nav class="pm-ent-tabs" aria-label="Entregas e Delivery">
    <button type="button" class="pm-ent-tab active" data-aba="entregas">Entregas</button>
    <button type="button" class="pm-ent-tab" data-aba="mapa">Mapa ao vivo</button>
    <button type="button" class="pm-ent-tab" data-aba="viagens" data-requer="operar">Viagens</button>
    <button type="button" class="pm-ent-tab" data-aba="entregadores" data-requer="operar">Entregadores</button>
    <button type="button" class="pm-ent-tab" data-aba="mensagens" data-requer="operar">Mensagens <span class="pm-ent-msg-badge" id="pm-ent-msg-badge" hidden></span></button>
    <button type="button" class="pm-ent-tab" data-aba="rota">Rota do dia</button>
    <?php if (empty($relatoriosCentralizadosOcultar)): ?><button type="button" class="pm-ent-tab" data-aba="relatorios" data-requer="admin">Relatórios</button><?php endif; ?>
  </nav>

  <section class="pm-ent-secao" data-secao="entregas">
    <div class="pm-ent-card">
      <h3>Entregas</h3>
      <div class="pm-ent-grid">
        <div>
          <label for="pm-ent-busca">Buscar (código, cliente, bairro)</label>
          <input id="pm-ent-busca" data-pm-tour="ent-busca" type="search" autocomplete="off" placeholder="Digite para buscar…" />
        </div>
        <div>
          <label for="pm-ent-filtro-status">Status</label>
          <select id="pm-ent-filtro-status">
            <option value="">Todos</option>
            <option value="aguardando">Aguardando</option>
            <option value="atribuida">Atribuída</option>
            <option value="a_caminho">A caminho</option>
            <option value="entregue">Entregue</option>
            <option value="nao_entregue">Não entregue</option>
            <option value="cancelada">Cancelada</option>
          </select>
        </div>
        <div>
          <label for="pm-ent-filtro-modalidade">Modalidade</label>
          <select id="pm-ent-filtro-modalidade">
            <option value="">Todas</option>
            <option value="entrega">Entregar</option>
            <option value="retirada">Retirar</option>
            <option value="coleta">Coleta</option>
          </select>
        </div>
        <div>
          <label for="pm-ent-filtro-data">Dia (opcional)</label>
          <input id="pm-ent-filtro-data" type="date" />
        </div>
        <div class="pm-ent-actions">
          <button type="button" class="pm-ent-btn" id="pm-ent-btn-buscar">Buscar</button>
        </div>
      </div>
      <div id="pm-ent-lista" data-pm-tour="ent-lista"><div class="pm-ent-vazia">Carregando…</div></div>
      <button type="button" class="pm-enxuta-mais" id="pm-ent-btn-mais" hidden>Mostrar mais</button>
    </div>
  </section>

  <section class="pm-ent-secao" data-secao="viagens" hidden>
    <div class="pm-ent-card">
      <h3>Viagens</h3>
      <div class="pm-ent-actions">
        <button type="button" class="pm-ent-btn pm-ent-btn-primary" id="pm-ent-btn-nova-viagem" data-requer="operar">+ Nova viagem</button>
        <button type="button" class="pm-ent-btn" id="pm-ent-btn-viagens-atualizar">Atualizar</button>
      </div>
      <div id="pm-ent-viagens"><div class="pm-ent-vazia">Carregando…</div></div>
      <button type="button" class="pm-enxuta-mais" id="pm-ent-btn-viagens-mais" hidden>Mostrar mais</button>
    </div>
  </section>

  <section class="pm-ent-secao" data-secao="entregadores" hidden>
    <div class="pm-ent-card">
      <h3>Entregadores</h3>
      <div class="pm-ent-actions">
        <button type="button" class="pm-ent-btn pm-ent-btn-primary" id="pm-ent-btn-novo-entregador" data-requer="admin">+ Novo entregador</button>
        <a class="pm-ent-btn" href="<?= $h($apkUrl ?? (rtrim((string)base_url(), '/') . '/assets/instalador/Painel-Entregador.apk')) ?>" download="Painel-Entregador.apk">Baixar APK</a>
        <button type="button" class="pm-ent-btn pm-ent-btn-copiar-apk" data-apk-url="<?= $h($apkUrl ?? (rtrim((string)base_url(), '/') . '/assets/instalador/Painel-Entregador.apk')) ?>">Copiar link</button>
        <a class="pm-ent-btn" href="<?= rtrim((string)base_url(), '/') ?>/entregador/" target="_blank" rel="noopener">Abrir app do entregador</a>
      </div>
      <div id="pm-ent-entregadores"><div class="pm-ent-vazia">Carregando…</div></div>
      <h3>Alertar entregador</h3>
      <p class="pm-ent-ajuda">O alerta aparece na tela do entregador no app; ele confirma, recusa ou responde por lá.</p>
      <div class="pm-ent-grid">
        <div><label for="pm-ent-alerta-entregador">Entregador</label>
          <select id="pm-ent-alerta-entregador"><option value="">Selecione…</option></select></div>
        <div><label for="pm-ent-alerta-texto">Mensagem</label>
          <input id="pm-ent-alerta-texto" maxlength="500" placeholder="Ex.: voltar p/ loja, cliente ligou" /></div>
      </div>
      <div class="pm-ent-actions">
        <button type="button" class="pm-ent-btn pm-ent-btn-primary" id="pm-ent-btn-alerta" data-requer="operar">Enviar alerta</button>
        <button type="button" class="pm-ent-btn" id="pm-ent-btn-alertas-atualizar">Atualizar status</button>
      </div>
      <div id="pm-ent-alertas"></div>
    </div>
  </section>

  <section class="pm-ent-secao" data-secao="mensagens" hidden>
    <div class="pm-ent-card">
      <h3>Mensagens dos entregadores <span class="pm-ent-msg-badge" id="pm-ent-msg-badge-secao" hidden></span></h3>
      <div class="pm-ent-msg-grade">
        <div class="pm-ent-msg-lista-col">
          <label for="pm-ent-msg-busca">Buscar entregador</label>
          <input id="pm-ent-msg-busca" type="search" autocomplete="off" placeholder="Digite o nome…" />
          <div class="pm-ent-actions">
            <button type="button" class="pm-ent-btn pm-ent-btn-sm" id="pm-ent-msg-atualizar">Atualizar</button>
            <button type="button" class="pm-ent-btn pm-ent-btn-sm" id="pm-ent-msg-lida-todas">Marcar todas como lidas</button>
          </div>
          <div id="pm-ent-msg-lista"><div class="pm-ent-vazia">Carregando…</div></div>
        </div>
        <div class="pm-ent-msg-conversa-col" id="pm-ent-msg-conversa-col">
          <div id="pm-ent-msg-conversa"><div class="pm-ent-vazia">Escolha um entregador ao lado p/ ver a conversa e responder.</div></div>
          <div id="pm-ent-msg-responder" hidden>
            <label for="pm-ent-msg-texto">Responder</label>
            <textarea id="pm-ent-msg-texto" rows="3" maxlength="1000" placeholder="Escreva p/ o entregador (aparece no app dele)…"></textarea>
            <div class="pm-ent-actions">
              <button type="button" class="pm-ent-btn pm-ent-btn-primary" id="pm-ent-msg-enviar">Enviar resposta</button>
              <button type="button" class="pm-ent-btn" id="pm-ent-msg-lida">Marcar como lidas</button>
            </div>
          </div>
        </div>
      </div>
    </div>
  </section>

  <section class="pm-ent-secao" data-secao="rota" hidden>
    <div class="pm-ent-card">
      <h3>Rota do dia</h3>
      <div class="pm-ent-grid">
        <div>
          <label for="pm-ent-rota-entregador">Entregador</label>
          <select id="pm-ent-rota-entregador"><option value="">Selecione…</option></select>
        </div>
        <div>
          <label for="pm-ent-rota-data">Dia</label>
          <input id="pm-ent-rota-data" type="date" value="<?= $h($hoje) ?>" />
        </div>
        <div class="pm-ent-actions">
          <button type="button" class="pm-ent-btn" id="pm-ent-btn-rota">Ver rota</button>
          <span id="pm-ent-rota-links"></span>
        </div>
      </div>
      <div id="pm-ent-paradas"><div class="pm-ent-vazia">Escolha o entregador.</div></div>
    </div>
  </section>

  <section class="pm-ent-secao" data-secao="mapa" hidden>
    <div class="pm-ent-card">
      <h3>Mapa ao vivo</h3>
      <div class="pm-ent-actions">
        <button type="button" class="pm-ent-btn" id="pm-ent-btn-mapa-atualizar">Atualizar</button>
        <span class="pm-ent-muted" id="pm-ent-mapa-atualizado"></span>
      </div>
      <div id="pm-ent-mapa-desenho"></div>
      <div id="pm-ent-mapa-lista"><div class="pm-ent-vazia">Carregando…</div></div>
      <div id="pm-ent-mapa-detalhe"></div>
    </div>
  </section>



  <?php if (empty($relatoriosCentralizadosOcultar)): ?>
  <section class="pm-ent-secao" data-secao="relatorios" hidden>
    <div class="pm-ent-card">
      <h3>Relatórios</h3>
      <div data-pm-rel-comum data-url="<?= site_url('entregas/ajax_relatorios') ?>" data-titulo="Entregas e Delivery"></div>
    </div>
  </section>
  <?php endif; ?>

  <div id="pm-ent-modal-raiz"></div>

  <?php if (!empty($pmInfo)): ?>
  <div class="pm-info-rodape">
    <?= !empty($pmInfo['conectado']) ? 'Integração extra via Painel Master' : 'Sem conexão com o Painel · Integração extra via Painel Master' ?>
    · Painel v<?= $h($pmInfo['painel_versao'] ?? '—') ?> · Entregas e Delivery v<?= $h($pmInfo['modulo_versao']) ?>
  · © <?= date('Y') ?> Edgar Meireles · <a href="https://github.com/ICCodeLib/-Map-OS---Painel-Extra" target="_blank" rel="noopener">GitHub</a>
  </div>
  <?php endif; ?>
</div>
