<?php
defined('BASEPATH') or exit('No direct script access allowed');
$h = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
$nonce = function_exists('segurancaNonceAtual') ? segurancaNonceAtual() : '';
// URLs RELATIVAS a origem que abriu a tela (app instalado): a URL
// gravada no instalador pode divergir da base_url atual (http x
// https, www x sem www) e o POST/redirect absoluto caia em outra
// origem, sem os cookies de sessao/CSRF desta janela — no navegador
// (endereco digitado) funcionava, no app nao. Caminho+query bastam.
$caminho = static function (string $rota): string {
    return (string)(parse_url(site_url($rota), PHP_URL_PATH) ?: site_url($rota));
};
$manifestUrl = $caminho('pdv_caixa/manifest') . (!empty($terminalToken) ? '?terminal=' . urlencode($terminalToken) : '');
$destinoCaixaRel = (string)(parse_url((string)($destinoCaixa ?? ''), PHP_URL_PATH) ?: '');
$qDestino = (string)(parse_url((string)($destinoCaixa ?? ''), PHP_URL_QUERY) ?: '');
if ($qDestino !== '') $destinoCaixaRel .= '?' . $qDestino;
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1.0" />
<title>PDV Caixa — Entrar</title>
<link rel="manifest" href="<?= $h($manifestUrl) ?>" />
<meta name="theme-color" content="#17102b" />
<link rel="stylesheet" href="<?= base_url('assets/dist/layout.css') ?>" />
<style nonce="<?= $h($nonce) ?>">
body{margin:0;font-family:Rubik,-apple-system,system-ui,'Segoe UI',sans-serif;background:var(--mapos-bg,#f6f5f9);color:var(--mapos-text,#1f1633)}
.pm-entrada{max-width:420px;margin:8dvh auto;padding:16px;box-sizing:border-box}
.pm-entrada-card{background:var(--mapos-surface,#fff);border:1px solid var(--mapos-border,#e5e7eb) !important;border-radius:18px;padding:28px;box-shadow:0 10px 28px rgba(31,22,51,.12)}
.pm-entrada h1{font-size:26px;margin:0 0 6px}.pm-entrada p{color:var(--mapos-muted,#5b5470);margin:0 0 18px;line-height:1.5}
.pm-entrada label{display:block;font-weight:500;margin:0 0 6px}
.pm-entrada input{width:100%;box-sizing:border-box;padding:12px 13px;margin:0 0 14px;border:1px solid var(--mapos-input,#8a849c);border-radius:10px;background:var(--mapos-field,#fff);color:var(--mapos-text,#1f1633);font:inherit;font-size:16px}
.pm-entrada button{width:100%;padding:14px;border:0;border-radius:12px;background:var(--mapos-primary,#F37338);color:var(--mapos-on-primary,#1f1633);font:inherit;font-weight:800;cursor:pointer}
.pm-entrada .erro{background:var(--mapos-danger-soft,#f8d2d2);color:var(--mapos-danger-ink,#b31818);border:1px solid var(--mapos-border,#e5e7eb);border-radius:12px;padding:12px 14px;margin:0 0 14px;font-weight:600;overflow-wrap:anywhere;line-height:1.5}
.pm-entrada .rodape{margin-top:16px;text-align:right;font-size:11px;opacity:.55}
.pm-entrada .diag-link{display:block;text-align:center;margin-top:14px;padding:12px;border:2px dashed var(--mapos-border,#8a849c);border-radius:12px;color:var(--mapos-text,#1f1633);font-weight:700;text-decoration:none}
.pm-entrada .diag-link small{display:block;font-weight:400;opacity:.7;margin-top:3px}
.pm-entrada .aviso{background:var(--mapos-warning-soft,#f6e3bf);color:var(--mapos-warning-ink,#8a5207);border-radius:12px;padding:10px 12px;margin:-6px 0 14px;font-size:13px;font-weight:600;line-height:1.45}
.pm-entrada .senha-linha{display:flex;gap:8px;align-items:stretch;margin:0 0 14px}
.pm-entrada .senha-linha input{margin:0;flex:1;min-width:0}
.pm-entrada .senha-linha button{width:auto;flex:0 0 auto;padding:0 14px;background:transparent;border:2px solid var(--mapos-border,#8a849c);color:var(--mapos-text,#1f1633);font-size:13px}
.pm-entrada .btn-secundario{margin-top:10px;background:transparent;border:2px solid var(--mapos-border,#8a849c);color:var(--mapos-text,#1f1633)}
.pm-entrada .btn-secundario-destaque{margin-top:10px;background:transparent;border:1px solid var(--mapos-border,#e5e7eb);color:var(--mapos-text,#1f1633)}
.pm-entrada .nota{margin-top:12px;font-size:13px}
.pm-entrada .base-info{margin-top:14px;font-size:12px;opacity:.65}
/* Animação de abertura do PDV instalado (v1.6.17): splash curto só
   no aplicativo/terminal, qualquer tecla/clique pula, uma vez por
   abertura da janela e sem atrasar a operação. */
.pm-entrada-card{animation:pm-entrada-sobe .45s ease-out both}
@keyframes pm-entrada-sobe{from{opacity:0;transform:translateY(14px)}to{opacity:1;transform:none}}
.pm-splash{position:fixed;inset:0;z-index:9999;display:flex;align-items:center;justify-content:center;padding:24px;box-sizing:border-box;color:#fff;text-align:center;background:radial-gradient(120% 120% at 20% 0%,#6d28d9 0%,#17102b 55%,#100a1e 100%);opacity:1;transition:opacity .35s ease}
.pm-splash[hidden]{display:none}
.pm-splash.saindo{opacity:0;pointer-events:none}
.pm-splash-miolo{animation:pm-splash-entra .55s cubic-bezier(.2,.9,.25,1.2) both}
@keyframes pm-splash-entra{from{opacity:0;transform:translateY(18px) scale(.96)}to{opacity:1;transform:none}}
.pm-splash-logo{width:92px;height:92px;margin:0 auto 18px;border-radius:24px;display:flex;align-items:center;justify-content:center;gap:5px;background:linear-gradient(135deg,#c2410c 0%,#9d174d 38%,#6d28d9 68%,#1d4ed8 100%);box-shadow:0 18px 42px rgba(0,0,0,.45),inset 0 1px 0 rgba(255,255,255,.35);animation:pm-splash-logo 1.15s ease-in-out both}
@keyframes pm-splash-logo{0%{transform:scale(.82) rotate(-3deg)}55%{transform:scale(1.05) rotate(1deg)}100%{transform:scale(1) rotate(0)}}
.pm-splash-logo span{display:block;background:#fff;border-radius:3px;height:44px}
.pm-splash-logo span:nth-child(1){width:7px}.pm-splash-logo span:nth-child(2){width:4px}
.pm-splash-logo span:nth-child(3){width:10px}.pm-splash-logo span:nth-child(4){width:4px}
.pm-splash-logo span:nth-child(5){width:6px}
.pm-splash h2{font-size:34px;line-height:1.1;margin:0;letter-spacing:.3px}
.pm-splash .sub{margin:6px 0 0;font-size:16px;opacity:.85}
.pm-splash-barra{width:min(240px,70vw);height:6px;margin:26px auto 12px;border-radius:999px;background:rgba(255,255,255,.22);overflow:hidden}
.pm-splash-barra i{display:block;height:100%;width:40%;border-radius:999px;background:linear-gradient(90deg,#F37338,#db2777,#7c3aed);animation:pm-splash-barra 1.05s ease-in-out both}
@keyframes pm-splash-barra{from{transform:translateX(-110%)}to{transform:translateX(260%)}}
.pm-splash .preparando{margin:0;font-size:13px;opacity:.75}
@media (prefers-reduced-motion:reduce){
  .pm-entrada-card,.pm-splash-miolo,.pm-splash-logo,.pm-splash-barra i{animation:none}
  .pm-splash{transition:none}
}
.pm-entrada-card{padding:28px !important;border-radius:18px !important;background:var(--mapos-surface,#fff) !important}
.pm-entrada label{display:block !important;margin:0 0 6px !important}
.pm-entrada input{display:block !important;width:100% !important;padding:12px 13px !important;margin:0 0 14px !important;border:1px solid var(--mapos-input,#8a849c) !important;border-radius:10px !important;background:var(--mapos-field,#fff) !important;appearance:auto !important}
.pm-entrada .senha-linha input{margin:0 !important}
.pm-entrada button{display:block !important;width:100% !important;padding:14px !important;border-radius:12px !important;background:var(--mapos-primary,#F37338) !important;appearance:none !important}
.pm-entrada .senha-linha button{width:auto !important;padding:0 14px !important;background:transparent !important;border:2px solid var(--mapos-border,#8a849c) !important}
.pm-entrada .btn-secundario{background:transparent !important;border:2px solid var(--mapos-border,#8a849c) !important}
.pm-entrada .btn-secundario-destaque{background:transparent !important;border:1px solid var(--mapos-border,#e5e7eb) !important}
.pm-entrada .diag-link{padding:12px !important;border:1px dashed var(--mapos-border,#e5e7eb) !important;border-radius:12px !important}
</style>
</head>
<body>
<?php /* Splash de abertura (v1.6.17): só no PDV instalado no PC
         (terminal do instalador ou janela standalone), uma vez por
         abertura, ~1,1s e qualquer tecla/clique pula — sem atrasar
         a operação. No navegador comum não aparece. */ ?>
<div class="pm-splash" id="pm-splash" hidden aria-hidden="true"
     data-app="<?= (!empty($terminalToken) || !empty($appInstalado)) ? '1' : '0' ?>"
     data-modo="<?= $h($modo ?? 'login') ?>">
  <div class="pm-splash-miolo">
    <div class="pm-splash-logo" aria-hidden="true"><span></span><span></span><span></span><span></span><span></span></div>
    <h2>PDV</h2>
    <p class="sub">Frente de Caixa</p>
    <div class="pm-splash-barra" aria-hidden="true"><i></i></div>
    <p class="preparando">Preparando o caixa…</p>
  </div>
</div>
<?php /* JS EXTERNO (assets/js/pm_pdv_entrada.js): a CSP da base e
         script-src 'self' SEM nonce p/ script (nonce so no
         style-src) — inline aqui era bloqueado no app e no
         navegador. Sem defer p/ o splash rodar antes do form. */ ?>
<script src="<?= (string)(parse_url(base_url('assets/js/pm_pdv_entrada.js'), PHP_URL_PATH) ?: base_url('assets/js/pm_pdv_entrada.js')) . '?v=1640' ?>"></script>
<main class="pm-entrada">
  <div class="pm-entrada-card">
    <h1>PDV / Frente de Caixa</h1>
    <?php if (($modo ?? 'login') === 'escolha'): ?>
    <?php $local = ($origem ?? 'local') !== 'navegador'; ?>
    <?php if (($metodoLogin ?? '') === 'senha_pdv'): ?>
    <div class="aviso" role="status">Você entrou com a <strong>senha de acesso do PDV</strong>.</div>
    <?php endif; ?>
    <p>Olá, <strong><?= $h($nomeUsuario ?? '') ?></strong>.</p>
    <form id="pm-escolha-form" method="post" action="<?= $h($caminho('pdv_caixa/escolher')) ?>"
          data-app-instalado="<?= !empty($appInstalado) ? '1' : '0' ?>"
          data-csrf-name="<?= $h($this->security->get_csrf_token_name()) ?>"
          data-csrf-cookie="<?= $h((string)config_item('csrf_cookie_name')) ?>"
          data-url-token="<?= $h($caminho('pdv_caixa/token')) ?>">
      <input type="hidden" name="<?= $h($this->security->get_csrf_token_name()) ?>" value="<?= $h($this->security->get_csrf_hash()) ?>" />
      <?php if (!empty($terminalToken)): ?><input type="hidden" name="terminal" value="<?= $h($terminalToken) ?>" /><?php endif; ?>
      <button type="submit" name="escolha" value="caixa" autofocus><?= $local ? 'Abrir o PDV (abrir turno/caixa)' : 'Abrir o caixa' ?></button>
      <?php if ($local && !empty($podeAdmin)): ?>
      <button type="submit" name="escolha" value="retaguarda" class="btn-secundario-destaque">Somente configurações (Retaguarda)</button>
      <?php elseif ($local): ?>
      <?php else: ?>
      <button type="submit" name="escolha" value="agora_nao" class="btn-secundario">Agora não</button>
      <?php endif; ?>
      <button type="submit" name="escolha" value="sair" class="btn-secundario">Sair</button>
    </form>
    <?php else: ?>
    <p>ID, crachá, CPF ou e-mail + <strong>senha do operador</strong>.</p>
    <div class="erro" id="pm-entrada-erro" role="alert"<?= empty($erroLogin) ? ' hidden' : '' ?>><?= $h($erroLogin ?? '') ?></div>
    <form id="pm-entrada-form" method="post" autocomplete="off" accept-charset="UTF-8" action="<?= $h($caminho('pdv_caixa/entrar')) ?>"
          data-app-instalado="<?= !empty($appInstalado) ? '1' : '0' ?>"
          data-destino="<?= $h($destinoCaixaRel) ?>" data-url-entrar-id="<?= $h($caminho('pdv_caixa/entrar')) ?>"
          data-csrf-name="<?= $h($this->security->get_csrf_token_name()) ?>"
          data-csrf-cookie="<?= $h((string)config_item('csrf_cookie_name')) ?>"
          data-url-token="<?= $h($caminho('pdv_caixa/token')) ?>">
      <input type="hidden" name="<?= $h($this->security->get_csrf_token_name()) ?>" value="<?= $h($this->security->get_csrf_hash()) ?>" />
      <?php if (!empty($terminalToken)): ?><input type="hidden" name="terminal" value="<?= $h($terminalToken) ?>" /><?php endif; ?>
      <input type="hidden" name="cliente_app" id="pm-cliente-app" value="navegador" />
      <input type="hidden" name="senha_automatica" id="pm-senha-automatica" value="0" />
      <label for="pm-identificador">ID / crachá / CPF / e-mail</label>
      <?php /* autocomplete OFF nos dois campos (v1.6.15): caixa é
               terminal compartilhado e o login é por ID/crachá +
               senha digitada. Com username/current-password o
               Edge/Chrome do APLICATIVO INSTALADO preenchia a senha
               SALVA (antiga, de antes da troca) sem o operador
               perceber e o servidor recusava com senha_nao_confere,
               enquanto no navegador (digitando) entrava. O JS ainda
               detecta preenchimento automático (o navegador pode
               ignorar o off) e avisa na tela. */ ?>
      <input id="pm-identificador" name="identificador" type="text" required autocomplete="off"
             autocapitalize="none" autocorrect="off" spellcheck="false" autofocus
             value="<?= $h($identificadorLogin ?? '') ?>" placeholder="Ex.: 12 ou e-mail" />
      <label for="pm-senha">Senha do operador</label>
      <div class="senha-linha">
        <input id="pm-senha" name="senha" type="password" required autocomplete="off"
               autocapitalize="none" autocorrect="off" spellcheck="false" />
        <button type="button" id="pm-mostrar-senha" aria-pressed="false"
                title="Mostrar/ocultar a senha digitada para conferir">Mostrar</button>
      </div>
      <div class="aviso" id="pm-senha-aviso" role="status" hidden></div>
      <button type="submit" id="pm-entrar">Entrar no caixa</button>
    </form>
    <?php endif; ?>
    <?php /* Configurações locais SÓ no PDV instalado (app/terminal):
             na web comum o link nem aparece; PWA standalone sem
             pm_app é revelado pelo JS externo (display-mode). */ ?>
    <a class="diag-link" id="pm-diag-link"<?= (!empty($appInstalado) || !empty($terminalToken)) ? '' : ' hidden' ?> href="<?= $h($caminho('pdv_caixa/diagnostico') . '?' . http_build_query(array_filter([
      'terminal' => !empty($terminalToken) ? $terminalToken : null,
      'pm_app' => !empty($appInstalado) ? '1' : null]))) ?>">
      ⚙ Configurações locais
    </a>
    <p class="base-info"><?= $h($_SERVER['HTTP_HOST'] ?? '') ?><span id="pm-origem-app"></span></p>
    <div class="rodape">Integração extra via Painel Master · PDV v1.0.1 · © <?= date('Y') ?> Edgar Meireles · <a href="https://github.com/ICCodeLib/-Map-OS---Painel-Extra" target="_blank" rel="noopener">GitHub</a></div>
  </div>
</main>
</body>
</html>
