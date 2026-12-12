<?php
defined('BASEPATH') or exit('No direct script access allowed');
$h = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
$nonce = function_exists('segurancaNonceAtual') ? segurancaNonceAtual() : '';
// URLs relativas a origem atual (mesmo motivo da tela de entrada:
// no app instalado, absoluto de outra origem perde sessao/CSRF).
$caminho = static function (string $rota): string {
    return (string)(parse_url(site_url($rota), PHP_URL_PATH) ?: site_url($rota));
};
$largura = (int)($larguraBobina ?? 80) === 58 ? 58 : 80;
$cachePadrao = max(1, min(1440, (int)($cachePadraoMinutos ?? 15)));
$voltar = $caminho('pdv_caixa') . '?' . http_build_query(array_filter([
    'terminal' => !empty($terminalToken) ? $terminalToken : null,
    'pm_app' => !empty($appInstalado) ? '1' : null]));
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1.0" />
<title>PDV Caixa — Configurações locais e diagnóstico</title>
<meta name="theme-color" content="#17102b" />
<link rel="stylesheet" href="<?= base_url('assets/dist/layout.css') ?>" />
<style nonce="<?= $h($nonce) ?>">
/* Configurações locais do PDV instalado: TODAS as configurações
   visíveis sem rolar a página no PC (grade compacta; só logs/prévia
   rolam por dentro). Celular empilha. Sem estilo/script inline:
   CSP da base (nonce só no style-src).
   CAUSA da sobreposição antiga: linhas da grade com frações fixas
   (1.15fr/1fr) em 100dvh + body overflow:hidden — o cartão do
   terminal era mais alto que a linha dele e o conteúdo vazava por
   cima do cartão de rede (sincronizar/bobina escondidos). Agora as
   linhas são automáticas (altura do conteúdo, nunca menor que ele:
   sobrepor é impossível), o conteúdo foi compactado p/ caber sem
   rolar em tela de PC comum (>=700px de altura) e, em janela mais
   baixa que isso, a página rola em vez de sobrepor/esconder. */
*{box-sizing:border-box}
body{margin:0;font-family:Rubik,-apple-system,system-ui,'Segoe UI',sans-serif;background:var(--mapos-bg,#f6f5f9);color:var(--mapos-text,#1f1633)}
.pm-diag{max-width:1280px;margin:0 auto;padding:8px 12px;display:grid;gap:8px;align-content:start;
  grid-template-columns:minmax(0,1.05fr) minmax(0,.95fr);grid-template-areas:"topo topo" "terminal impressora" "rede logs" "rodape rodape"}
.pm-diag .card{background:var(--mapos-surface,#fff);border:1px solid var(--mapos-border,#e5e7eb) !important;border-radius:14px;padding:10px 12px;box-shadow:0 4px 16px rgba(31,22,51,.08);min-width:0;min-height:0;display:flex;flex-direction:column}
.pm-diag .card-topo{grid-area:topo}.pm-diag .card-terminal{grid-area:terminal}
.pm-diag .card-impressora{grid-area:impressora}.pm-diag .card-rede{grid-area:rede}
.pm-diag .card-logs{grid-area:logs}
.pm-diag h1{font-size:18px;margin:0}.pm-diag h2{font-size:15px;margin:0 0 6px}
.pm-diag p{color:var(--mapos-muted,#5b5470);margin:0 0 6px;line-height:1.35;font-size:12.5px}
.pm-diag .topo-linha{display:flex;flex-wrap:wrap;gap:6px 8px;align-items:center;justify-content:space-between}
.pm-diag label{display:block !important;font-weight:600;margin:6px 0 3px !important;font-size:12.5px}
.pm-diag input,.pm-diag select{display:block !important;width:100% !important;box-sizing:border-box;padding:6px 9px !important;border:1px solid var(--mapos-input,#8a849c) !important;border-radius:9px !important;background:var(--mapos-field,#fff) !important;color:var(--mapos-text,#1f1633);font:inherit;font-size:13.5px;appearance:auto !important}
.pm-diag .check{display:flex !important;gap:7px;align-items:center;font-weight:500;margin:0 !important;font-size:12.5px}
.pm-diag .check input{width:17px !important;height:17px;padding:0 !important;flex:none}
.pm-diag .grade2{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1fr);gap:0 12px}
.pm-diag .linhas2{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1fr);gap:0 16px}
.pm-diag .acoes{display:flex;flex-wrap:wrap;gap:6px 12px;align-items:center;margin-top:8px}
.pm-diag button,.pm-diag a.btn{display:inline-block;padding:7px 12px !important;border:0;border-radius:10px !important;background:var(--mapos-primary,#F37338) !important;color:var(--mapos-on-primary,#1f1633);font:inherit;font-weight:800;cursor:pointer;text-decoration:none;margin:0;font-size:13.5px}
.pm-diag button.sec,.pm-diag a.btn.sec{background:transparent !important;border:1px solid var(--mapos-border,#e5e7eb) !important;color:var(--mapos-text,#1f1633)}
.pm-diag .linha{display:flex;flex-wrap:wrap;gap:2px 8px;justify-content:space-between;padding:3px 0;border-bottom:1px solid var(--mapos-border,#e5e7eb);font-size:12.5px}
.pm-diag .ok{color:#136234;font-weight:800}.pm-diag .erro{color:#b31818;font-weight:800}.pm-diag .aguardando{color:var(--mapos-muted,#5b5470);font-weight:700}
.pm-diag .estado{font-size:12.5px;font-weight:700;margin-top:6px;line-height:1.35}
.pm-diag .logs{flex:1;min-height:52px;max-height:150px;overflow:auto;font-size:12px;line-height:1.5;overflow-wrap:anywhere}
.pm-diag .rodape{grid-area:rodape;text-align:right;font-size:11px;opacity:.55}
.pm-diag .oculto{display:none !important}
#pm-teste-impressao{margin:6px auto 0;background:#fff;color:#000;font-family:"Courier New",monospace;border:1px dashed #999;padding:6px;box-sizing:border-box;text-align:center;font-size:11.5px;max-height:104px;overflow:auto}
#pm-teste-impressao.largura-80{width:80mm;max-width:100%;page:pm-bobina-80}
#pm-teste-impressao.largura-58{width:58mm;max-width:100%;page:pm-bobina-58}
@page pm-bobina-80{size:80mm auto;margin:0}
@page pm-bobina-58{size:58mm auto;margin:0}
@media (min-width:900px){
  /* Sem altura fixa nem overflow:hidden: a grade tem a altura do
     conteúdo compactado (cabe sem rolar no PC comum) e nunca
     sobrepõe um cartão ao outro. */
  .pm-diag{min-height:100dvh}
  .pm-diag .card-logs .logs{max-height:none}
}
@media (max-width:899px){
  .pm-diag{grid-template-columns:minmax(0,1fr);grid-template-areas:"topo" "terminal" "impressora" "rede" "logs" "rodape"}
  .pm-diag .logs{max-height:220px}
  .pm-diag .linhas2{grid-template-columns:minmax(0,1fr)}
}
@media print{body{background:#fff;overflow:visible}.pm-diag{display:block;height:auto}.pm-diag>*{display:none!important}
#card-impressora{display:block!important;border:0;box-shadow:none;padding:0;margin:0}
#card-impressora h2,#card-impressora p,#card-impressora label,#card-impressora select,#card-impressora button,#card-impressora .estado,#card-impressora .acoes{display:none!important}
#pm-teste-impressao{border:0;margin:0;max-height:none;overflow:visible}}
</style>
</head>
<body>
<main class="pm-diag" data-terminal="<?= !empty($terminalToken) ? '1' : '0' ?>"
      data-app-instalado="<?= !empty($appInstalado) ? '1' : '0' ?>"
      data-cache-padrao="<?= $cachePadrao ?>"
      data-url-token="<?= $h($caminho('pdv_caixa/token')) ?>"
      data-url-cache="<?= $h($caminho('pdv/ajax_cache')) ?>"
      data-url-ajax="<?= $h($caminho('pdv_caixa/diagnostico') . '?ajax=1' . (!empty($terminalToken) ? '&terminal=' . urlencode($terminalToken) : '') . (!empty($appInstalado) ? '&pm_app=1' : '')) ?>">
  <div class="card card-topo">
    <div class="topo-linha">
      <h1>Configurações locais e diagnóstico do PDV</h1>
      <a class="btn sec" href="<?= $h($voltar) ?>">← Voltar ao caixa</a>
    </div>
    
  </div>

  <div class="card card-terminal">
    <h2>Terminal (neste aparelho)</h2>
    <div class="linhas2">
      <div class="linha"><span>Base</span><strong><?= $h($_SERVER['HTTP_HOST'] ?? '') ?></strong></div>
      <div class="linha"><span>Terminal</span><strong><?= !empty($terminalToken) ? 'identificado' : 'genérico' ?></strong></div>
      <div class="linha"><span>Abertura</span><strong id="pm-abertura">verificando…</strong></div>
      <div class="linha"><span>Versão do PDV</span><strong>v<?= $h($versaoPdv ?? '') ?></strong></div>
    </div>
    <label for="pm-cfg-impressora">Impressora do caixa</label>
    <select id="pm-cfg-impressora"></select>
    <input id="pm-cfg-impressora-manual" class="oculto" type="text" autocomplete="off"
           placeholder="Nome exato da impressora no Windows" />
    <p id="pm-impressora-meta">Carregando impressoras conhecidas neste aparelho…</p>
    <div class="grade2">
      <div>
        <label for="pm-cfg-cache">Sincronizar banco local a cada (min) · padrão <?= $cachePadrao ?></label>
        <input id="pm-cfg-cache" type="number" min="1" max="1440" autocomplete="off"
               value="<?= $cachePadrao ?>" />
      </div>
      <div>
        <label for="pm-largura">Largura da bobina</label>
        <select id="pm-largura"><option value="80"<?= $largura === 80 ? ' selected' : '' ?>>80 mm</option><option value="58"<?= $largura === 58 ? ' selected' : '' ?>>58 mm</option></select>
      </div>
    </div>
    <div class="acoes">
      <label class="check"><input type="checkbox" id="pm-cfg-silenciosa" /> Impressão silenciosa/automática</label>
      <button type="button" id="pm-cfg-salvar">Salvar neste aparelho</button>
      <span id="pm-cfg-aviso" role="status"></span>
    </div>
  </div>

  <div class="card card-impressora" id="card-impressora">
    <h2>Impressão sem confirmação</h2>
    <p>Impressora configurada: <strong id="pm-impressora-atual">padrão do sistema</strong>.</p>
    <div class="acoes">
      <button type="button" id="pm-ativar-silenciosa">Ativar impressão sem confirmação</button>
      <button type="button" class="sec" id="pm-imprimir-teste">Imprimir página de teste</button>
      <button type="button" class="sec" id="pm-fila-desinstalar">Excluir fila / desinstalar…</button>
    </div>
    <div class="estado" id="pm-silenciosa-estado" role="status">Verificando estado…</div>
    <?php /* Conteudo pre-renderizado: a previa (e a impressao pelo
             Ctrl+P) existe mesmo antes/sem o JS externo carregar. */ ?>
    <div id="pm-teste-impressao" class="largura-<?= $largura ?>"><strong>TESTE DE IMPRESSÃO</strong><br>PDV Caixa — Painel Master<br><?= $h(date('d/m/Y H:i:s')) ?><br>Bobina <?= $largura ?> mm<br>Impressora: padrão do sistema<br>--------------------------------<br>1x Produto de teste&nbsp;&nbsp;R$ 10,00<br>2x Item de exemplo&nbsp;&nbsp;R$ 5,00<br><strong>TOTAL&nbsp;&nbsp;R$ 20,00</strong><br>--------------------------------<br>Se leu até aqui sem corte,<br>a impressora está alinhada.<br><br>*** TESTE — SEM VALOR FISCAL ***</div>
    <span id="pm-imprimir-aviso" role="status"></span>
  </div>

  <div class="card card-rede" id="card-rede">
    <h2>Rede, internet e banco local</h2>
    <div class="linha"><span>Este aparelho</span><span id="pm-rede-aparelho" class="aguardando">verificando…</span></div>
    <div class="linha"><span>Base do PDV (<?= $h($_SERVER['HTTP_HOST'] ?? '') ?>)</span><span id="pm-rede-base" class="aguardando">verificando…</span></div>
    <div class="linha"><span>Painel Master (a partir da base)</span><span id="pm-rede-painel" class="aguardando">verificando…</span></div>
    <div class="linha"><span>Banco local (cache offline)</span><span id="pm-rede-cache" class="aguardando">aguardando teste…</span></div>
    <div class="acoes"><button type="button" id="pm-testar-rede">Testar rede e atualizar banco local</button></div>
  </div>

  <div class="card card-logs">
    <h2>Logs locais deste aparelho</h2>
    <div class="logs" id="pm-logs">Carregando…</div>
    <div class="acoes"><button type="button" class="sec" id="pm-logs-exportar">Exportar logs (.txt)</button></div>
  </div>

  <div class="rodape">Integração extra via Painel Master · PDV v<?= $h($versaoPdv ?? '') ?> · © <?= date('Y') ?> Edgar Meireles · <a href="https://github.com/ICCodeLib/-Map-OS---Painel-Extra" target="_blank" rel="noopener">GitHub</a></div>
</main>
<?php /* JS EXTERNO: CSP script-src 'self' sem nonce bloqueava o
         inline (rede/config/logs/impressao mortos nesta tela). */ ?>
<script defer src="<?= (string)(parse_url(base_url('assets/js/pm_pdv_diagnostico.js'), PHP_URL_PATH) ?: base_url('assets/js/pm_pdv_diagnostico.js')) . '?v=1640' ?>"></script>
</body>
</html>
