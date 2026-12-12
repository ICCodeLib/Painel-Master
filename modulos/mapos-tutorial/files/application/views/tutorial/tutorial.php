<?php
defined('BASEPATH') or exit('No direct script access allowed');
$csrfName = $this->security->get_csrf_token_name();
$csrfHash = $this->security->get_csrf_hash();
$h = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
$tours = is_array($tours ?? null) ? $tours : [];
$rotuloEstado = ['concluido' => 'Feito', 'pulado' => 'Pulado', 'ofertado' => 'Novo',
    'novo' => 'Novo', 'lembrar_depois' => 'Lembrar depois', 'nao_mostrar' => 'Não mostrar'];
$equipe = is_array($equipe ?? null) ? $equipe : null;
$titulosTour = [];
foreach (($equipe['tours'] ?? []) as $tourInfo) {
    $titulosTour[(string)($tourInfo['id'] ?? '')] = (string)($tourInfo['titulo'] ?? '');
}
?>
<link rel="stylesheet" href="<?= base_url('assets/css/pm_ajuda.css') ?>?v=<?= is_file(APPPATH . '../assets/css/pm_ajuda.css') ? (string)filemtime(APPPATH . '../assets/css/pm_ajuda.css') : '1' ?>" />
<link rel="stylesheet" href="<?= base_url('assets/css/pm_tutorial.css') ?>?v=<?= is_file(APPPATH . '../assets/css/pm_tutorial.css') ? (string)filemtime(APPPATH . '../assets/css/pm_tutorial.css') : '1' ?>" />
<style nonce="<?= function_exists('segurancaNonceAtual') ? e(segurancaNonceAtual()) : '' ?>">
/* Tutorial — lista resumida, tema da base (--mapos-*), PC + celular. */
#pm-tutorial-app{color:var(--mapos-text,#18181b);max-width:820px;margin:0 auto;padding:8px 4px 24px;box-sizing:border-box}
#pm-tutorial-app *{box-sizing:border-box}
#pm-tutorial-app .pm-tu-title{font-size:22px;margin:0 0 4px;display:flex;align-items:center;gap:8px;flex-wrap:wrap}
#pm-tutorial-app .pm-tu-selo{font-size:12px;font-weight:700;color:var(--mapos-muted,#52525b)}
#pm-tutorial-app .pm-tu-sub{margin:0 0 16px;color:var(--mapos-muted,#52525b);font-size:14px}
#pm-tutorial-app .pm-tu-lista{display:grid;gap:10px;margin:0;padding:0;list-style:none}
#pm-tutorial-app .pm-tu-item{display:flex;align-items:center;gap:12px;flex-wrap:wrap;padding:14px 16px;border:1px solid var(--mapos-border,#e5e7eb);border-radius:14px;background:var(--mapos-surface,#fff)}
#pm-tutorial-app .pm-tu-nome{flex:1 1 200px;min-width:0;font-weight:700;overflow-wrap:anywhere}
#pm-tutorial-app .pm-tu-meta{display:block;font-weight:400;font-size:13px;color:var(--mapos-muted,#52525b);margin-top:2px}
#pm-tutorial-app .pm-tu-estado{flex:0 0 auto;font-size:12px;font-weight:700;padding:4px 10px;border-radius:999px;border:1px solid var(--mapos-border,#e5e7eb);color:var(--mapos-muted,#52525b)}
#pm-tutorial-app .pm-tu-ver{flex:0 0 auto;padding:9px 18px;border-radius:999px;border:1px solid var(--mapos-primary,#F37338);background:var(--mapos-primary,#F37338);color:var(--mapos-on-primary,#fff);font-weight:700;font-size:14px;text-decoration:none;min-height:40px;display:inline-flex;align-items:center}
#pm-tutorial-app .pm-tu-alerta{padding:12px 14px;border-radius:12px;border:1px solid var(--mapos-border,#e5e7eb);margin:0 0 14px;font-size:14px}
#pm-tutorial-app .pm-tu-rodape{margin:22px 0 0;font-size:12px;color:var(--mapos-muted,#52525b);text-align:center}
#pm-tutorial-app .pm-tu-equipe{margin-top:26px}
#pm-tutorial-app .pm-tu-equipe h3{font-size:17px;margin:0 0 4px}
#pm-tutorial-app .pm-tu-btn{padding:7px 14px;border-radius:999px;border:1px solid var(--mapos-border,#e5e7eb);background:var(--mapos-surface,#fff);color:inherit;font-weight:600;font-size:13px;cursor:pointer;min-height:36px}
#pm-tutorial-app .pm-tu-equipe form{display:inline}
#pm-tutorial-app .pm-tu-resumo{display:flex;flex-wrap:wrap;gap:8px;margin:10px 0}
@media (max-width:640px){#pm-tutorial-app .pm-tu-ver{flex:1 1 100%;justify-content:center}}
</style>
<script defer src="<?= base_url('assets/js/pm_ajuda.js') ?>?v=<?= is_file(APPPATH . '../assets/js/pm_ajuda.js') ? (string)filemtime(APPPATH . '../assets/js/pm_ajuda.js') : '1' ?>"></script>
<script defer src="<?= site_url('tutorial/asset_js') ?>?v=1.0.1"></script>
<script defer src="<?= base_url('assets/js/pm_tutorial.js') ?>?v=<?= is_file(APPPATH . '../assets/js/pm_tutorial.js') ? (string)filemtime(APPPATH . '../assets/js/pm_tutorial.js') : '1' ?>"></script>
<div id="pm-tutorial-app" data-pm-tutorial-tela="tutorial-lista" data-pm-tutorial-url="<?= site_url('tutorial') ?>" data-pm-layout="mapos-tutorial-1.0.1"
     data-csrf-name="<?= $h($csrfName) ?>" data-csrf-hash="<?= $h($csrfHash) ?>">
  <h2 class="pm-tu-title">Tutorial <span class="pm-tu-selo">v1.0.1</span>
    <?php if (!empty($pmAjuda) && (!empty($pmAjuda['objetivo']) || !empty($pmAjuda['secoes']))): ?><button type="button" class="pm-ajuda-btn" data-pm-ajuda data-pm-ajuda-json="<?= htmlspecialchars(json_encode($pmAjuda, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), ENT_QUOTES, 'UTF-8') ?>" title="Ajuda — como funciona o Tutorial" aria-label="Ajuda — como funciona o Tutorial">?</button><?php endif; ?>
  </h2>
  <p class="pm-tu-sub">Escolha um tutorial. Ele mostra na tela de verdade, passo a passo.</p>
  <?php if (!empty($erroPainel)): ?><p class="pm-tu-alerta"><?= $h($erroPainel) ?></p><?php endif; ?>
  <?php if (!$tours && empty($erroPainel)): ?>
    <p class="pm-tu-alerta">Nenhum tutorial para o seu acesso ainda.</p>
  <?php endif; ?>
  <ul class="pm-tu-lista" data-pm-tour="tu-lista">
    <?php foreach ($tours as $tour): ?>
      <li class="pm-tu-item">
        <span class="pm-tu-nome"><?= $h($tour['titulo'] ?? '') ?>
          <span class="pm-tu-meta"><?= (int)($tour['passos'] ?? 0) ?> passos</span>
        </span>
        <span class="pm-tu-estado"><?= $h($rotuloEstado[$tour['estado'] ?? 'novo'] ?? 'Novo') ?></span>
        <a class="pm-tu-ver" href="<?= site_url(($tour['rota'] ?? '') . '?pm_tutorial=' . urlencode((string)($tour['id'] ?? ''))) ?>"><?= ($tour['estado'] ?? '') === 'concluido' ? 'Ver de novo' : 'Ver tutorial' ?></a>
      </li>
    <?php endforeach; ?>
  </ul>
  <?php if (!empty($ehAdmin) && $equipe !== null): ?>
  <section class="pm-tu-equipe" data-pm-tour="tu-equipe">
    <h3>Andamento da equipe</h3>
    <p class="pm-tu-sub">Quem já fez cada tutorial. Resetar faz a oferta aparecer de novo.</p>
    <?php if (!empty($feedbackEquipe)): ?><p class="pm-tu-alerta"><?= $h($feedbackEquipe) ?></p><?php endif; ?>
    <div class="pm-tu-resumo">
      <?php foreach (($equipe['resumo'] ?? []) as $tourId => $resumoTour): ?>
        <span class="pm-tu-estado"><?= $h($titulosTour[$tourId] ?? $tourId) ?>:
          <?= (int)($resumoTour['concluido'] ?? 0) ?> feito(s) ·
          <?= (int)($resumoTour['nao_mostrar'] ?? 0) ?> não mostrar ·
          <?= (int)($resumoTour['lembrar_depois'] ?? 0) ?> lembrar depois</span>
      <?php endforeach; ?>
    </div>
    <ul class="pm-tu-lista">
      <?php foreach (($equipe['usuarios'] ?? []) as $membro): ?>
        <li class="pm-tu-item">
          <span class="pm-tu-nome"><?= $h($membro['nome'] ?? ('Usuário #' . (int)($membro['usuario_id'] ?? 0))) ?>
            <span class="pm-tu-meta">
              <?php $feitos = 0; foreach (($membro['tours'] ?? []) as $infoTour) { if (($infoTour['estado'] ?? '') === 'concluido') $feitos++; } ?>
              <?= $feitos ?> tutorial(is) feito(s)
              <?php foreach (($membro['tours'] ?? []) as $tourId => $infoTour): ?>
                · <?= $h($titulosTour[$tourId] ?? $tourId) ?>: <?= $h($rotuloEstado[$infoTour['estado'] ?? ''] ?? ($infoTour['estado'] ?? '')) ?>
              <?php endforeach; ?>
            </span>
          </span>
          <form method="post" action="<?= site_url('tutorial/equipe_resetar') ?>">
            <input type="hidden" name="<?= $h($csrfName) ?>" value="<?= $h($csrfHash) ?>" />
            <input type="hidden" name="usuario_id_alvo" value="<?= (int)($membro['usuario_id'] ?? 0) ?>" />
            <button type="submit" class="pm-tu-btn">Resetar desta pessoa</button>
          </form>
        </li>
      <?php endforeach; ?>
    </ul>
    <div class="pm-tu-resumo">
      <form method="post" action="<?= site_url('tutorial/equipe_resetar') ?>">
        <input type="hidden" name="<?= $h($csrfName) ?>" value="<?= $h($csrfHash) ?>" />
        <button type="submit" class="pm-tu-btn">Resetar todos os tutoriais de toda a equipe</button>
      </form>
      <?php foreach (($equipe['resumo'] ?? []) as $tourId => $resumoTour): ?>
        <form method="post" action="<?= site_url('tutorial/equipe_resetar') ?>">
          <input type="hidden" name="<?= $h($csrfName) ?>" value="<?= $h($csrfHash) ?>" />
          <input type="hidden" name="tour" value="<?= $h($tourId) ?>" />
          <button type="submit" class="pm-tu-btn">Resetar “<?= $h($titulosTour[$tourId] ?? $tourId) ?>” p/ todos</button>
        </form>
      <?php endforeach; ?>
    </div>
  </section>
  <?php endif; ?>
  <p class="pm-tu-rodape">
    <?php if (!empty($pmInfo['conectado'])): ?>Integração extra via Painel Master · Painel v<?= $h($pmInfo['painel_versao']) ?> · Tutorial v<?= $h($pmInfo['modulo_versao']) ?><?php else: ?>Sem conexão com o Painel · Integração extra via Painel Master · Tutorial v<?= $h($pmInfo['modulo_versao'] ?? '1.0.1') ?><?php endif; ?>
    · © <?= date('Y') ?> Edgar Meireles · <a href="https://github.com/ICCodeLib/-Map-OS---Painel-Extra" target="_blank" rel="noopener">GitHub</a>
  </p>
</div>
