<?php
defined('BASEPATH') or exit('No direct script access allowed');
$h = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
$base = rtrim((string)base_url(), '/');
$csrfName = $this->security->get_csrf_token_name();
$csrfHash = $this->security->get_csrf_hash();
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="utf-8" />
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover" />
<title>Entregador</title>
<link rel="manifest" href="<?= $h($base) ?>/entregador/manifest.webmanifest" />
<meta name="theme-color" content="#1f1633" />
<link rel="icon" href="<?= $h($base) ?>/assets/img/favicon.png" />
<link rel="stylesheet" href="<?= $h(site_url('entregador_app/asset_css')) ?>" />
<link rel="stylesheet" href="<?= $h($base) ?>/assets/css/pm_entregador_app.css" />
</head>
<body>
<div id="pm-entregador-app"
     data-csrf-name="<?= $h($csrfName) ?>" data-csrf-hash="<?= $h($csrfHash) ?>"
     data-url-estado="<?= $h(site_url('entregador_app/ajax_estado')) ?>"
     data-url-login="<?= $h(site_url('entregador_app/ajax_login')) ?>"
     data-url-logout="<?= $h(site_url('entregador_app/ajax_logout')) ?>"
     data-url-fila="<?= $h(site_url('entregador_app/ajax_fila')) ?>"
     data-url-aceitar="<?= $h(site_url('entregador_app/ajax_aceitar')) ?>"
     data-url-iniciar="<?= $h(site_url('entregador_app/ajax_iniciar')) ?>"
     data-url-concluir="<?= $h(site_url('entregador_app/ajax_concluir')) ?>"
     data-url-selecionar="<?= $h(site_url('entregador_app/ajax_selecionar')) ?>"
     data-url-rota-sugerida="<?= $h(site_url('entregador_app/ajax_rota_sugerida')) ?>"
     data-url-rota-sugestao-decidir="<?= $h(site_url('entregador_app/ajax_rota_sugestao_decidir')) ?>"
     data-url-troco-confirmar="<?= $h(site_url('entregador_app/ajax_troco_confirmar')) ?>"
     data-url-vale="<?= $h(site_url('entregador_app/ajax_vale')) ?>"
     data-url-vale-aceitar="<?= $h(site_url('entregador_app/ajax_vale_aceitar')) ?>"
     data-url-vale-recusar="<?= $h(site_url('entregador_app/ajax_vale_recusar')) ?>"
     data-url-valores="<?= $h(site_url('entregador_app/ajax_valores')) ?>"
     data-url-perfil="<?= $h(site_url('entregador_app/ajax_perfil')) ?>"
     data-url-historico="<?= $h(site_url('entregador_app/ajax_historico')) ?>"
     data-url-posicao="<?= $h(site_url('entregador_app/ajax_posicao')) ?>"
     data-url-alertas="<?= $h(site_url('entregador_app/ajax_alertas')) ?>"
     data-url-alerta-responder="<?= $h(site_url('entregador_app/ajax_alerta_responder')) ?>"
     data-url-sw="<?= $h($base) ?>/entregador/sw.js"
     data-url-escopo="<?= $h($base) ?>/entregador/">
  <header class="pm-app-topo">
    <strong>Entregador</strong>
    <span id="pm-app-quem"></span>
    <button type="button" class="pm-app-btn pm-app-btn-ghost" id="pm-app-sair" hidden>Sair</button>
  </header>
  <div class="pm-app-alerta" id="pm-app-feedback" hidden></div>

  <section id="pm-app-login" class="pm-app-card">
    <h1>Entrar</h1>
    <div><label for="pm-app-login-usuario">Login</label>
      <input id="pm-app-login-usuario" type="text" autocomplete="username" autocapitalize="none" /></div>
    <div><label for="pm-app-login-senha">Senha</label>
      <input id="pm-app-login-senha" type="password" autocomplete="current-password" /></div>
    <button type="button" class="pm-app-btn pm-app-btn-primary pm-app-btn-grande" id="pm-app-btn-entrar">Entrar</button>
    <button type="button" class="pm-app-btn" id="pm-app-btn-instalar" hidden>Instalar aplicativo</button>
  </section>

  <main id="pm-app-main" hidden>
    <nav class="pm-app-abas" aria-label="App do entregador">
      <button type="button" class="pm-app-aba active" data-aba="fila">Fila do dia</button>
      <button type="button" class="pm-app-aba" data-aba="valores">Valores</button>
      <button type="button" class="pm-app-aba" data-aba="historico">Histórico</button>
      <button type="button" class="pm-app-aba" data-aba="perfil">Perfil</button>
    </nav>
    <section data-secao="fila">
      <button type="button" class="pm-app-localizacao" id="pm-app-localizacao" hidden></button>
      <div class="pm-app-acoes">
        <button type="button" class="pm-app-btn" id="pm-app-btn-atualizar">Atualizar</button>
        <span id="pm-app-rota-links"></span>
      </div>
      <div id="pm-app-alertas"></div>
      <div id="pm-app-fila"><div class="pm-app-vazia">Carregando…</div></div>
    </section>
    <section data-secao="valores" hidden><div id="pm-app-valores"></div></section>
    <section data-secao="historico" hidden><div id="pm-app-historico"></div></section>
    <section data-secao="perfil" hidden><div id="pm-app-perfil"></div></section>
  </main>

  <div id="pm-app-modal-raiz"></div>
  <footer class="pm-app-rodape">
    Integração extra via Painel Master · Entregas e Delivery v<?= $h($pmInfo['modulo_versao'] ?? '1.0.2') ?>
    · © <?= date('Y') ?> Edgar Meireles
  </footer>
</div>
<script defer src="<?= $h(site_url('entregador_app/asset_js')) ?>"></script>
<script defer src="<?= $h($base) ?>/assets/js/pm_entregador_app.js"></script>
</body>
</html>
