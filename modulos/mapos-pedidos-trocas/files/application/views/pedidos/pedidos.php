<?php
defined('BASEPATH') or exit('No direct script access allowed');
$abaAtual = $aba ?? 'pedidos';
$csrfName = $this->security->get_csrf_token_name();
$csrfHash = $this->security->get_csrf_hash();
$h = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
$brl = fn($v) => 'R$ ' . number_format((float)$v, 2, ',', '.');
$nomeDe = fn($r) => $r['nome'] ?? $r['nomeCliente'] ?? $r['descricao'] ?? ('#' . ($r['id'] ?? ''));
// Tipos que nascem em Pedidos. troca_fornecedor saiu p/ o modulo
// Compras (troca/devolucao): so rotulo de exibicao p/ registro legado
// ja existente nao aparecer com slug cru na lista.
$tiposNovo = ['cliente' => 'Pedido do cliente', 'troca_cliente' => 'Troca do cliente',
          'estoque' => 'Pedido de estoque'];
$tipos = $tiposNovo + ['troca_fornecedor' => 'Troca com fornecedor (legado)'];
$tiposDesc = [
  'cliente' => 'Cliente obrigatório.',
  'troca_cliente' => 'Cliente obrigatório.',
  'estoque' => 'Sem cliente.',
];
$creditoDestinos = ['abater_conversao' => 'Abater na conversão', 'crediario' => 'Saldo de troca'];

// Combobox de busca rápida (cliente/produto): input + resultados do
// Painel (ajax), seleção grava o id no campo oculto. Teclado: setas,
// Enter seleciona, Esc fecha. Sem JS, o campo oculto fica vazio e o
// pedido/troca segue sem cliente/produto (nunca trava a tela).
$comboCliente = function (string $id, string $rotulo = 'Cliente') use ($h) {
    ?>
    <div>
      <label for="<?= $h($id) ?>-busca"><?= $h($rotulo) ?> <span class="pm-ped-obrigatorio" data-pm-cliente-obrigatorio hidden>* obrigatório</span></label>
      <div class="pm-ped-select-acao">
        <div class="pm-ped-combo pm-ped-combo-flex" data-pm-combo="cliente">
          <input type="text" id="<?= $h($id) ?>-busca" class="pm-ped-combo-input" autocomplete="off"
                 placeholder="Digite nome, documento ou telefone…" role="combobox" aria-expanded="false"
                 aria-controls="<?= $h($id) ?>-lista" aria-autocomplete="list" />
          <button type="button" class="pm-ped-combo-limpar" data-pm-combo-limpar hidden aria-label="Limpar cliente selecionado">×</button>
          <ul class="pm-ped-combo-lista" id="<?= $h($id) ?>-lista" role="listbox" hidden></ul>
          <input type="hidden" name="clientes_id" id="<?= $h($id) ?>" value="" />
        </div>
        <button type="button" class="pm-ped-btn pm-ped-btn-outline" data-pm-abrir-modal="cliente" data-pm-alvo="<?= $h($id) ?>">+ Novo cliente</button>
      </div>
      <div class="pm-ped-selecionado" id="<?= $h($id) ?>-selecionado" hidden></div>
    </div>
    <?php
};
$comboProduto = function (string $id, string $nomeCampo, string $rotulo) use ($h) {
    ?>
    <div>
      <label for="<?= $h($id) ?>-busca"><?= $h($rotulo) ?> <span class="pm-ped-obrigatorio" data-pm-cliente-obrigatorio hidden>* obrigatório</span></label>
      <div class="pm-ped-combo" data-pm-combo="produto">
        <input type="text" id="<?= $h($id) ?>-busca" class="pm-ped-combo-input" autocomplete="off"
               placeholder="Digite o nome do produto…" role="combobox" aria-expanded="false"
               aria-controls="<?= $h($id) ?>-lista" aria-autocomplete="list" />
        <button type="button" class="pm-ped-combo-limpar" data-pm-combo-limpar hidden aria-label="Limpar produto selecionado">×</button>
        <ul class="pm-ped-combo-lista" id="<?= $h($id) ?>-lista" role="listbox" hidden></ul>
        <input type="hidden" name="<?= $h($nomeCampo) ?>" id="<?= $h($id) ?>" value="" />
      </div>
      <div class="pm-ped-selecionado" id="<?= $h($id) ?>-selecionado" hidden></div>
    </div>
    <?php
};
// Painel "venda de origem" da troca: últimas vendas do produto
// (data, forma de pagamento, cliente) ou seguir sem venda.
$painelOrigemTroca = function (string $prefixo, string $campoVenda, string $campoValor) use ($h) {
    ?>
    <fieldset class="pm-ped-origem" data-pm-origem="<?= $h($prefixo) ?>">
      <legend>Venda de origem (opcional)</legend>
      <button type="button" class="pm-ped-btn pm-ped-btn-outline" data-pm-ultimas-vendas>Ver últimas vendas deste produto</button>
      <div class="pm-ped-origem-lista" data-pm-origem-lista hidden></div>
      <input type="hidden" name="<?= $h($campoVenda) ?>" data-pm-origem-venda value="" />
      <input type="hidden" name="<?= $h($campoValor) ?>" data-pm-origem-valor value="" />
    </fieldset>
    <?php
};
?>
<link rel="stylesheet" href="<?= base_url('assets/css/pm_pedidos.css') ?>?v=3.2.28" />
<style nonce="<?= function_exists('segurancaNonceAtual') ? e(segurancaNonceAtual()) : '' ?>">
/* PAINEL Master — Módulo Pedidos, Insumos & Trocas v3.2.28
 * Visual no padrão do MapOS (design system v5): título grande, cards
 * hairline ~16px, primário laranja #F37338 com texto #1f1633, Rubik.
 * CSS embutido na view com nonce CSP + arquivo externo idêntico.
 */
#pm-pedidos-app {
  /* Tokens reaproveitados do tema da base (assets/dist/layout.css):
     --mapos-* ja acompanham tema claro/escuro e a cor escolhida pelo
     usuario; fallback = valores do design system v5. */
  --pm-primary:var(--mapos-primary,#F37338); --pm-primary-hover:var(--mapos-primary-hover,#f47e48);
  --pm-primary-pressed:var(--mapos-primary-pressed,#DB6230); --pm-on-primary:var(--mapos-on-primary,#1f1633);
  --pm-primary-tint:var(--mapos-primary-tint,#feeee7); --pm-primary-strong:var(--mapos-primary-strong,#B34D1D);
  --pm-card:var(--mapos-surface,#ffffff); --pm-subtle:var(--mapos-surface-subtle,#f6f5f9);
  --pm-border:var(--mapos-border,#e5e7eb); --pm-text:var(--mapos-text,#1f1633);
  --pm-muted:var(--mapos-muted,#5b5470); --pm-input-bg:var(--mapos-field,#ffffff);
  --pm-input-border:var(--mapos-input,#8a849c); --pm-ring:var(--mapos-ring,#3B82F6);
  --pm-danger:#dc2626; --pm-danger-ink:var(--mapos-danger-ink,#b31818); --pm-danger-soft:var(--mapos-danger-soft,#f8d2d2);
  --pm-success-ink:var(--mapos-success-ink,#136234); --pm-success-soft:var(--mapos-success-soft,#c9ecd5);
  --pm-warning-ink:var(--mapos-warning-ink,#8a5207); --pm-warning-soft:var(--mapos-warning-soft,#f6e3bf);
  --pm-info-ink:var(--mapos-info-ink,#0a5a86); --pm-info-soft:var(--mapos-info-soft,#cde4f6);
  --pm-neutral-ink:var(--mapos-neutral-ink,#4b4560); --pm-neutral-soft:var(--mapos-neutral-soft,#e4ddec);
  font-family:Rubik,-apple-system,system-ui,'Segoe UI',Helvetica,Arial,sans-serif;
  color:var(--pm-text); max-width:1152px; margin:0 auto; padding:8px 4px 40px; box-sizing:border-box;
}
html.dark #pm-pedidos-app, body.dark #pm-pedidos-app, body.dark-mode #pm-pedidos-app, #pm-pedidos-app.pm-theme-dark {
  --pm-card:var(--mapos-surface,#150f23); --pm-subtle:var(--mapos-surface-subtle,#1b1430);
  --pm-border:var(--mapos-border,#362d59); --pm-text:var(--mapos-text,#ffffff);
  --pm-muted:var(--mapos-muted,rgba(255,255,255,.72)); --pm-input-bg:var(--mapos-field,#1f1633);
  --pm-input-border:var(--mapos-input,#756d8a);
  --pm-primary-tint:var(--mapos-primary-tint,#391f26); --pm-primary-strong:var(--mapos-primary-strong,#F37338);
}
#pm-pedidos-app *, #pm-pedidos-app *::before, #pm-pedidos-app *::after { box-sizing:border-box; }
#pm-pedidos-app .pm-ped-header { display:flex; flex-wrap:wrap; gap:16px; justify-content:space-between; align-items:flex-end; margin:8px 0 20px; }
#pm-pedidos-app .pm-ped-title { font-size:30px; font-weight:500; line-height:1.2; margin:0; letter-spacing:0; }
#pm-pedidos-app .pm-ped-sub { color:var(--pm-muted); font-size:15px; line-height:1.5; margin:6px 0 0; }
#pm-pedidos-app .pm-ped-card { background:var(--pm-card); border:1px solid var(--pm-border); border-radius:16px; padding:24px; margin:0 0 20px; }
#pm-pedidos-app .pm-ped-card h3 { font-size:20px; font-weight:600; line-height:1.25; margin:0 0 16px; }
#pm-pedidos-app .pm-ped-actions { display:flex; flex-wrap:wrap; gap:10px; align-items:center; }
#pm-pedidos-app .pm-ped-btn { display:inline-flex; align-items:center; gap:6px; padding:12px 16px; border:1px solid var(--pm-input-border);
  border-radius:8px; background:transparent; color:var(--pm-text); font:inherit; font-size:14px; font-weight:500;
  letter-spacing:.2px; text-transform:uppercase; cursor:pointer; text-decoration:none; line-height:1.14; }
#pm-pedidos-app .pm-ped-btn:hover { background:var(--pm-subtle); }
#pm-pedidos-app .pm-ped-btn:disabled { opacity:.45; cursor:not-allowed; }
#pm-pedidos-app .pm-ped-btn-primary, #pm-pedidos-app .pm-ped-btn-success { background:var(--pm-primary); border-color:var(--pm-primary); color:var(--pm-on-primary); font-weight:700; }
#pm-pedidos-app .pm-ped-btn-primary:hover, #pm-pedidos-app .pm-ped-btn-success:hover { background:var(--pm-primary-hover); }
#pm-pedidos-app .pm-ped-btn-primary:active, #pm-pedidos-app .pm-ped-btn-success:active { background:var(--pm-primary-pressed); }
#pm-pedidos-app .pm-ped-btn-danger { background:transparent; border-color:var(--pm-danger); color:var(--pm-danger-ink); }
#pm-pedidos-app .pm-ped-btn-danger:hover { background:var(--pm-danger-soft); }
#pm-pedidos-app .pm-ped-btn-outline { padding:8px 12px; font-size:13px; }
#pm-pedidos-app .pm-ped-badge { display:inline-flex; align-items:center; font-size:11px; font-weight:600; letter-spacing:.25px;
  text-transform:uppercase; border-radius:9999px; padding:3px 10px; vertical-align:middle;
  background:var(--pm-neutral-soft); color:var(--pm-neutral-ink); }
#pm-pedidos-app .pm-ped-badge-status { background:var(--pm-info-soft); color:var(--pm-info-ink); }
#pm-pedidos-app .pm-ped-badge-ok { background:var(--pm-success-soft); color:var(--pm-success-ink); }
#pm-pedidos-app .pm-ped-muted { color:var(--pm-muted); font-size:14px; line-height:1.5; }
#pm-pedidos-app .pm-ped-alert { border-radius:12px; padding:14px 16px; margin:0 0 16px; font-size:15px; }
#pm-pedidos-app .pm-ped-alert-ok { background:var(--pm-success-soft); color:var(--pm-success-ink); }
#pm-pedidos-app .pm-ped-alert-err { background:var(--pm-danger-soft); color:var(--pm-danger-ink); }
#pm-pedidos-app label { display:block; font-size:15px; font-weight:500; margin:0 0 6px; }
#pm-pedidos-app input, #pm-pedidos-app select, #pm-pedidos-app textarea { width:100%; padding:10px 12px; border:1px solid var(--pm-input-border);
  border-radius:8px; background:var(--pm-input-bg); color:var(--pm-text); font:inherit; font-size:16px; min-width:0; }
#pm-pedidos-app input:focus, #pm-pedidos-app select:focus, #pm-pedidos-app textarea:focus { outline:3px solid var(--pm-ring); outline-offset:0; border-color:var(--pm-ring); }
#pm-pedidos-app input::placeholder, #pm-pedidos-app textarea::placeholder { color:var(--pm-muted); }
#pm-pedidos-app .pm-info-rodape { margin-top:18px; text-align:right; font-size:11px; opacity:.55; }

#pm-pedidos-app .pm-ped-tabs { display:flex; flex-wrap:wrap; gap:8px; margin:0 0 20px; }
#pm-pedidos-app .pm-ped-tab { padding:9px 16px; border:1px solid var(--pm-border); border-radius:9999px;
  color:var(--pm-muted); font-size:15px; font-weight:500; text-decoration:none; background:var(--pm-card); }
#pm-pedidos-app .pm-ped-tab:hover { background:var(--pm-subtle); color:var(--pm-text); }
#pm-pedidos-app .pm-ped-tab.active { background:var(--pm-primary-tint); color:var(--pm-text); font-weight:600;
  border-color:var(--mapos-border,#e5e7eb); box-shadow:inset 0 -3px 0 var(--pm-primary); }
#pm-pedidos-app .pm-ped-item { border:1px solid var(--pm-border); border-radius:12px; padding:16px; margin:0 0 14px; background:var(--pm-card); }
#pm-pedidos-app .pm-ped-item header { display:flex; flex-wrap:wrap; gap:8px; align-items:center; margin-bottom:8px; font-size:16px; }
#pm-pedidos-app .pm-ped-item .pm-ped-actions { margin-top:14px; }
#pm-pedidos-app .pm-ped-empty { color:var(--pm-muted); font-size:15px; margin:0; }
#pm-pedidos-app .pm-ped-empty a { color:var(--pm-primary-strong); font-weight:600; }
#pm-pedidos-app .pm-ped-form { display:grid; gap:16px; }
#pm-pedidos-app .pm-ped-grid { display:grid; grid-template-columns:repeat(auto-fit,minmax(min(220px,100%),1fr)); gap:16px; }
#pm-pedidos-app .pm-ped-item-row { display:grid; grid-template-columns:2fr 2fr 90px 120px; gap:10px; align-items:end; }
#pm-pedidos-app .pm-ped-check { display:flex; gap:10px; align-items:center; font-weight:500; }
#pm-pedidos-app .pm-ped-check input { width:20px; height:20px; accent-color:var(--pm-primary); }
#pm-pedidos-app .pm-ped-inline { display:flex; gap:8px; align-items:center; flex-wrap:wrap; }
#pm-pedidos-app .pm-ped-inline select, #pm-pedidos-app .pm-ped-inline input { width:auto; }
#pm-pedidos-app .pm-ped-select-acao { display:flex; gap:8px; align-items:stretch; }
#pm-pedidos-app .pm-ped-select-acao select { flex:1 1 auto; }
#pm-pedidos-app .pm-ped-select-acao .pm-ped-btn { flex:0 0 auto; white-space:nowrap; }
#pm-pedidos-app .pm-ped-modal-overlay { position:fixed; inset:0; z-index:1050; display:flex; align-items:center;
  justify-content:center; padding:16px; background:rgba(15,10,30,.55); }
#pm-pedidos-app .pm-ped-modal-overlay[hidden] { display:none; }
#pm-pedidos-app .pm-ped-modal { background:var(--pm-card); color:var(--pm-text); border:1px solid var(--pm-border);
  border-radius:16px; padding:24px; width:100%; max-width:480px; max-height:calc(100dvh - 32px); overflow-y:auto;
  box-shadow:0 18px 48px rgba(0,0,0,.28); }
#pm-pedidos-app .pm-ped-modal h3 { font-size:20px; font-weight:600; line-height:1.25; margin:0 0 16px; }
#pm-pedidos-app .pm-ped-modal .pm-ped-actions { margin-top:4px; }
#pm-pedidos-app .pm-ped-modal .pm-ped-actions .pm-ped-btn { flex:1 1 auto; justify-content:center; }
#pm-pedidos-app .pm-ped-alert-warn { background:var(--pm-warning-soft); color:var(--pm-warning-ink); margin-top:12px; }
#pm-pedidos-app .pm-ped-table-wrap { overflow-x:auto; -webkit-overflow-scrolling:touch; }
#pm-pedidos-app .pm-ped-table { width:100%; border-collapse:collapse; font-size:14px; min-width:640px; }
#pm-pedidos-app .pm-ped-table th, #pm-pedidos-app .pm-ped-table td { text-align:left; padding:10px 8px; border-bottom:1px solid var(--pm-border); vertical-align:top; }
#pm-pedidos-app .pm-ped-table th { font-weight:600; color:var(--pm-muted); }
#pm-pedidos-app .pm-ped-table select { min-width:180px; }
#pm-pedidos-app .pm-ped-radio-card { display:flex; gap:10px; align-items:flex-start; border:1px solid var(--pm-border);
  border-radius:12px; padding:12px 14px; margin:0 0 10px; cursor:pointer; font-weight:400; }
#pm-pedidos-app .pm-ped-radio-card input { width:20px; height:20px; flex:0 0 auto; accent-color:var(--pm-primary); margin-top:2px; }
#pm-pedidos-app fieldset { border:1px solid var(--pm-border); border-radius:12px; padding:16px; margin:0; min-width:0; }
#pm-pedidos-app legend { font-weight:600; padding:0 6px; }
@media (max-width:640px) {
  #pm-pedidos-app .pm-ped-modal-overlay { align-items:flex-end; padding:0; }
  #pm-pedidos-app .pm-ped-modal { max-width:none; border-radius:16px 16px 0 0; padding:20px 16px; max-height:92dvh; }
}
@media (max-width:640px) {
  #pm-pedidos-app { padding:4px 0 32px; }
  #pm-pedidos-app .pm-ped-title { font-size:24px; }
  #pm-pedidos-app .pm-ped-card { padding:16px; border-radius:14px; }
  #pm-pedidos-app .pm-ped-item-row { grid-template-columns:1fr 1fr; }
  #pm-pedidos-app .pm-ped-header .pm-ped-btn { flex:1 1 auto; justify-content:center; }
  #pm-pedidos-app .pm-ped-tabs { flex-wrap:nowrap; overflow-x:auto; padding-bottom:4px; }
  #pm-pedidos-app .pm-ped-tab { white-space:nowrap; }
}

/* Correções de exibição (Edgar): nada sai do card — quebra de palavra,
   min-width:0 em grade/flex, tabela rola dentro do card, botões
   alinhados e foco visível p/ teclado. */
#pm-pedidos-app { overflow-x:clip; }
#pm-pedidos-app *, #pm-pedidos-app *::before, #pm-pedidos-app *::after { min-width:0; }
#pm-pedidos-app h1, #pm-pedidos-app h2, #pm-pedidos-app h3, #pm-pedidos-app h4, #pm-pedidos-app p, #pm-pedidos-app li, #pm-pedidos-app td, #pm-pedidos-app th,
#pm-pedidos-app label, #pm-pedidos-app a, #pm-pedidos-app span, #pm-pedidos-app strong, #pm-pedidos-app div { overflow-wrap:anywhere; }
#pm-pedidos-app img, #pm-pedidos-app video, #pm-pedidos-app canvas, #pm-pedidos-app svg { max-width:100%; }
#pm-pedidos-app table { max-width:100%; }
#pm-pedidos-app [class*="table-wrap"], #pm-pedidos-app [class*="tabela-wrap"] { overflow-x:auto; -webkit-overflow-scrolling:touch; max-width:100%; }
#pm-pedidos-app input, #pm-pedidos-app select, #pm-pedidos-app textarea { max-width:100%; }
#pm-pedidos-app button, #pm-pedidos-app a[class*="btn"] { max-width:100%; white-space:normal; text-align:center; }
#pm-pedidos-app :focus-visible { outline:3px solid var(--pm-ring,var(--mapos-ring,#3B82F6)); outline-offset:2px; }

/* Combobox de busca (cliente/produto) + últimas vendas da troca */
#pm-pedidos-app .pm-ped-combo { position:relative; }
#pm-pedidos-app .pm-ped-combo-input { padding-right:38px; }
#pm-pedidos-app .pm-ped-combo-limpar { position:absolute; right:6px; top:50%; transform:translateY(-50%);
  width:28px; height:28px; border:0; border-radius:50%; background:transparent; color:var(--pm-muted);
  font-size:17px; line-height:1; cursor:pointer; }
#pm-pedidos-app .pm-ped-combo-limpar:hover { background:var(--pm-subtle); color:var(--pm-text); }
#pm-pedidos-app .pm-ped-combo-lista { position:absolute; z-index:60; left:0; right:0; top:calc(100% + 4px);
  margin:0; padding:6px; list-style:none; background:var(--pm-card); border:1px solid var(--pm-border);
  border-radius:12px; box-shadow:0 14px 36px rgba(0,0,0,.22); max-height:288px; overflow-y:auto; }
#pm-pedidos-app .pm-ped-combo-lista[hidden] { display:none; }
#pm-pedidos-app .pm-ped-combo-opcao { padding:9px 10px; border-radius:8px; cursor:pointer; }
#pm-pedidos-app .pm-ped-combo-opcao.ativa, #pm-pedidos-app .pm-ped-combo-opcao:hover { background:var(--pm-primary-tint); }
#pm-pedidos-app .pm-ped-combo-nome { font-weight:600; display:flex; align-items:center; gap:7px; }
#pm-pedidos-app .pm-ped-combo-det { color:var(--pm-muted); font-size:13px; line-height:1.4; }
#pm-pedidos-app .pm-ped-combo-msg { padding:10px; color:var(--pm-muted); font-size:14px; }
#pm-pedidos-app .pm-ped-ponto { width:9px; height:9px; border-radius:50%; flex:0 0 auto; display:inline-block; }
#pm-pedidos-app .pm-ped-selecionado { color:var(--pm-muted); font-size:13px; margin-top:5px; display:flex; align-items:center; gap:7px; }
#pm-pedidos-app .pm-ped-selecionado[hidden] { display:none; }
#pm-pedidos-app .pm-ped-venda-card { display:flex; gap:10px; align-items:flex-start; border:1px solid var(--pm-border);
  border-radius:12px; padding:11px 13px; margin:0 0 9px; cursor:pointer; font-weight:400; }
#pm-pedidos-app .pm-ped-venda-card input { width:19px; height:19px; flex:0 0 auto; accent-color:var(--pm-primary); margin-top:2px; }
#pm-pedidos-app .pm-ped-venda-card:has(input:checked) { border-color:var(--mapos-border,#e5e7eb); background:var(--pm-primary-tint); }
#pm-pedidos-app .pm-ped-modal { max-width:560px; }
#pm-pedidos-app .pm-ped-modal-grid { display:grid; grid-template-columns:1fr 1fr; gap:12px; }
#pm-pedidos-app .pm-ped-modal-grid .pm-ped-largo { grid-column:1 / -1; }
@media (max-width:640px) { #pm-pedidos-app .pm-ped-modal-grid { grid-template-columns:1fr; } }

/* Relatorios (antes so embutido na view de relatorios; agora no CSS
 * inteiro do modulo, embutido identico em toda tela). */
#pm-pedidos-relatorios{font-family:Rubik,-apple-system,system-ui,sans-serif;color:var(--mapos-text,#1f1633);max-width:1200px;margin:0 auto;padding:8px 4px 40px;box-sizing:border-box}
#pm-pedidos-relatorios *{box-sizing:border-box}
#pm-pedidos-relatorios .pm-rel-card{background:var(--mapos-surface,#fff);border:1px solid var(--mapos-border,#e5e7eb);border-radius:18px;padding:22px;margin:0 0 20px;overflow-x:auto}
#pm-pedidos-relatorios h2{font-size:28px;margin:8px 0} #pm-pedidos-relatorios h3{font-size:19px;margin:0 0 14px}
#pm-pedidos-relatorios table{border-collapse:collapse;width:100%;min-width:420px}
#pm-pedidos-relatorios th,#pm-pedidos-relatorios td{text-align:left;padding:9px 10px;border-bottom:1px solid var(--mapos-border,#e5e7eb);font-size:15px}
#pm-pedidos-relatorios .pm-rel-muted{color:var(--mapos-muted,#5b5470)}
#pm-pedidos-relatorios .pm-rel-btn{display:inline-flex;padding:11px 16px;border:1px solid var(--mapos-input,#8a849c);border-radius:12px;color:var(--mapos-text,#1f1633);text-decoration:none;font-weight:600;background:var(--mapos-surface,#fff)}
#pm-pedidos-relatorios .pm-rel-form{display:flex;flex-wrap:wrap;gap:12px;align-items:end;margin:0 0 20px}
#pm-pedidos-relatorios input{padding:11px;border:1px solid var(--mapos-input,#8a849c);border-radius:10px;background:var(--mapos-field,#fff);color:var(--mapos-text,#1f1633);font:inherit}
#pm-pedidos-relatorios .pm-rel-alerta{background:var(--mapos-danger-soft,#f8d2d2);color:var(--mapos-danger-ink,#b31818);border-radius:12px;padding:14px;margin:0 0 16px;font-weight:600}
#pm-pedidos-relatorios .pm-info-rodape{margin-top:18px;text-align:right;font-size:11px;opacity:.55}
@media(max-width:640px){#pm-pedidos-relatorios .pm-rel-card{padding:14px}}

/* Correções de exibição (Edgar): nada sai do card — quebra de palavra,
   min-width:0 em grade/flex, tabela rola dentro do card, botões
   alinhados e foco visível p/ teclado. */
#pm-pedidos-relatorios { overflow-x:clip; }
#pm-pedidos-relatorios *, #pm-pedidos-relatorios *::before, #pm-pedidos-relatorios *::after { min-width:0; }
#pm-pedidos-relatorios h1, #pm-pedidos-relatorios h2, #pm-pedidos-relatorios h3, #pm-pedidos-relatorios h4, #pm-pedidos-relatorios p, #pm-pedidos-relatorios li, #pm-pedidos-relatorios td, #pm-pedidos-relatorios th,
#pm-pedidos-relatorios label, #pm-pedidos-relatorios a, #pm-pedidos-relatorios span, #pm-pedidos-relatorios strong, #pm-pedidos-relatorios div { overflow-wrap:anywhere; }
#pm-pedidos-relatorios img, #pm-pedidos-relatorios video, #pm-pedidos-relatorios canvas, #pm-pedidos-relatorios svg { max-width:100%; }
#pm-pedidos-relatorios table { max-width:100%; }
#pm-pedidos-relatorios [class*="table-wrap"], #pm-pedidos-relatorios [class*="tabela-wrap"] { overflow-x:auto; -webkit-overflow-scrolling:touch; max-width:100%; }
#pm-pedidos-relatorios input, #pm-pedidos-relatorios select, #pm-pedidos-relatorios textarea { max-width:100%; }
#pm-pedidos-relatorios button, #pm-pedidos-relatorios a[class*="btn"] { max-width:100%; white-space:normal; text-align:center; }
#pm-pedidos-relatorios :focus-visible { outline:3px solid var(--pm-ring,var(--mapos-ring,#3B82F6)); outline-offset:2px; }

/* ===== Auditoria definitiva de layout (item 77 do guia) =====
 * 1) Nenhum atributo style inline em view/HTML de JS (CSP bloqueia).
 * 2) CSS embutido com nonce IDENTICO a este arquivo externo.
 * 3) Bordas de cards/secoes/fieldset na cor primaria do tema
 *    (var(--mapos-primary), a cor dos botoes do tema), moldura 2px;
 *    divisorias internas discretas mantidas.
 * 4) Reforco anti-reset da base: o layout.css do MapOS v6 tem reset
 *    agressivo em @layer shell com !important (margin/padding/border
 *    zerados, campo transparente sem largura/raio, label/titulo com
 *    font:inherit). Declaracao !important SEM camada perde para a
 *    camada shell; por isso o reforco entra na MESMA @layer shell,
 *    escopado no wrapper do modulo e depois do reset (especificidade
 *    de id vence o :where do reset). So propriedades criticas de
 *    layout/formulario levam !important. */
@layer shell {
#pm-pedidos-app, #pm-pedidos-app *, #pm-pedidos-app *::before, #pm-pedidos-app *::after { box-sizing:border-box !important; }
#pm-pedidos-app { min-width:0 !important; overflow-x:clip !important; }
#pm-pedidos-relatorios { --pm-primary:var(--mapos-primary,#F37338); --pm-primary-hover:var(--mapos-primary-hover,#f47e48);
  --pm-on-primary:var(--mapos-on-primary,#1f1633); --pm-card:var(--mapos-surface,#ffffff);
  --pm-subtle:var(--mapos-surface-subtle,#f6f5f9); --pm-border:var(--mapos-border,#e5e7eb);
  --pm-text:var(--mapos-text,#1f1633); --pm-muted:var(--mapos-muted,#5b5470);
  --pm-input-bg:var(--mapos-field,#ffffff); --pm-input-border:var(--mapos-input,#8a849c);
  --pm-ring:var(--mapos-ring,#3B82F6); --pm-danger-ink:var(--mapos-danger-ink,#b31818);
  --pm-danger-soft:var(--mapos-danger-soft,#f8d2d2); --pm-success-ink:var(--mapos-success-ink,#136234);
  --pm-success-soft:var(--mapos-success-soft,#c9ecd5); min-width:0 !important; overflow-x:clip !important; }
html.dark #pm-pedidos-relatorios, body.dark #pm-pedidos-relatorios, body.dark-mode #pm-pedidos-relatorios {
  --pm-card:var(--mapos-surface,#150f23); --pm-subtle:var(--mapos-surface-subtle,#1b1430);
  --pm-border:var(--mapos-border,#362d59); --pm-text:var(--mapos-text,#ffffff);
  --pm-muted:var(--mapos-muted,rgba(255,255,255,.72)); --pm-input-bg:var(--mapos-field,#1f1633);
  --pm-input-border:var(--mapos-input,#756d8a); }
#pm-pedidos-relatorios, #pm-pedidos-relatorios *, #pm-pedidos-relatorios *::before, #pm-pedidos-relatorios *::after { box-sizing:border-box !important; }
#pm-pedidos-app label { display:block !important; margin:0 0 6px !important;
  font-size:15px !important; font-weight:500 !important; line-height:1.4 !important; }
#pm-pedidos-app input:not([type="checkbox"]):not([type="radio"]):not([type="hidden"]):not([type="range"]),
#pm-pedidos-app select, #pm-pedidos-app textarea { display:block !important; width:100% !important; min-width:0 !important;
  max-width:100% !important; margin:0 !important; padding:11px 12px !important;
  border:1.5px solid var(--pm-input-border) !important; border-radius:10px !important;
  background:var(--pm-input-bg) !important; color:var(--pm-text) !important;
  font:inherit !important; font-size:16px !important; line-height:1.4 !important;
  appearance:auto !important; -webkit-appearance:auto !important; }
#pm-pedidos-app textarea { min-height:76px !important; }
#pm-pedidos-app input[type="checkbox"], #pm-pedidos-app input[type="radio"] { display:inline-block !important;
  width:20px !important; height:20px !important; min-width:20px !important; margin:0 !important;
  padding:0 !important; accent-color:var(--mapos-primary,#F37338) !important;
  appearance:auto !important; -webkit-appearance:auto !important; flex:0 0 auto !important; }
#pm-pedidos-relatorios label { display:block !important; margin:0 0 6px !important;
  font-size:15px !important; font-weight:500 !important; line-height:1.4 !important; }
#pm-pedidos-relatorios input:not([type="checkbox"]):not([type="radio"]):not([type="hidden"]):not([type="range"]),
#pm-pedidos-relatorios select, #pm-pedidos-relatorios textarea { display:block !important; width:100% !important; min-width:0 !important;
  max-width:100% !important; margin:0 !important; padding:11px 12px !important;
  border:1.5px solid var(--pm-input-border) !important; border-radius:10px !important;
  background:var(--pm-input-bg) !important; color:var(--pm-text) !important;
  font:inherit !important; font-size:16px !important; line-height:1.4 !important;
  appearance:auto !important; -webkit-appearance:auto !important; }
#pm-pedidos-relatorios textarea { min-height:76px !important; }
#pm-pedidos-relatorios input[type="checkbox"], #pm-pedidos-relatorios input[type="radio"] { display:inline-block !important;
  width:20px !important; height:20px !important; min-width:20px !important; margin:0 !important;
  padding:0 !important; accent-color:var(--mapos-primary,#F37338) !important;
  appearance:auto !important; -webkit-appearance:auto !important; flex:0 0 auto !important; }
#pm-pedidos-app .pm-ped-btn, #pm-pedidos-relatorios .pm-rel-btn { display:inline-flex !important; align-items:center !important;
  justify-content:center !important; gap:7px !important; width:auto !important; max-width:100% !important;
  margin:0 !important; padding:12px 16px !important; min-height:44px !important;
  border:1.5px solid var(--pm-input-border) !important; border-radius:10px !important;
  background:var(--pm-card) !important; color:var(--pm-text) !important;
  font:inherit !important; font-size:14px !important; font-weight:600 !important; line-height:1.2 !important;
  text-decoration:none !important; text-align:center !important; cursor:pointer !important;
  appearance:none !important; -webkit-appearance:none !important; }
#pm-pedidos-app .pm-ped-btn-primary { background:var(--mapos-primary,#F37338) !important; border-color:var(--mapos-primary,#F37338) !important; color:var(--pm-on-primary) !important; font-weight:700 !important; }
#pm-pedidos-app .pm-ped-btn-success { background:var(--mapos-primary,#F37338) !important; border-color:var(--mapos-primary,#F37338) !important; color:var(--pm-on-primary) !important; font-weight:700 !important; }
#pm-pedidos-app .pm-ped-btn-danger { background:transparent !important; border-color:var(--pm-danger,#dc2626) !important; color:var(--pm-danger-ink) !important; }
#pm-pedidos-app .pm-ped-header { display:flex !important; flex-wrap:wrap !important; gap:16px !important;
  justify-content:space-between !important; align-items:flex-end !important; margin:8px 0 18px !important; }
#pm-pedidos-app .pm-ped-title { display:block !important; margin:0 !important; font-size:30px !important;
  font-weight:700 !important; line-height:1.15 !important; }
#pm-pedidos-app .pm-ped-sub { display:block !important; margin:6px 0 0 !important; font-size:15px !important;
  line-height:1.5 !important; color:var(--pm-muted) !important; }
#pm-pedidos-app .pm-ped-muted { font-size:14px !important; line-height:1.5 !important; color:var(--pm-muted) !important; }
#pm-pedidos-app .pm-ped-badge { display:inline-flex !important; align-items:center !important;
  padding:3px 10px !important; margin:0 !important; border-radius:9999px !important;
  font-size:11px !important; font-weight:700 !important; line-height:1.4 !important; }
#pm-pedidos-app .pm-ped-alert { display:block !important; padding:14px 16px !important; margin:0 0 16px !important;
  border:1px solid var(--mapos-border,#e5e7eb) !important; border-radius:12px !important;
  font-size:15px !important; line-height:1.5 !important; }
#pm-pedidos-app .pm-ped-alert-ok { background:var(--pm-success-soft) !important; color:var(--pm-success-ink) !important; }
#pm-pedidos-app .pm-ped-alert-warn { background:var(--pm-warning-soft,#f6e3bf) !important; color:var(--pm-warning-ink,#8a5207) !important; }
#pm-pedidos-app .pm-ped-alert-err { background:var(--pm-danger-soft) !important; color:var(--pm-danger-ink) !important; }
#pm-pedidos-app .pm-info-rodape { display:block !important; margin:18px 0 0 !important; padding:0 !important;
  text-align:right !important; font-size:11px !important; }
/* Botao de ajuda: reserva propria (o pm_ajuda.css do Core pode nao carregar). */
#pm-pedidos-app .pm-ajuda-btn { display:inline-flex !important; align-items:center !important; justify-content:center !important;
  width:34px !important; height:34px !important; min-height:34px !important; margin:0 0 0 8px !important;
  padding:0 !important; border:1px solid var(--mapos-border,#e5e7eb) !important; border-radius:999px !important;
  background:var(--pm-card) !important; color:var(--pm-text) !important; font:inherit !important;
  font-weight:700 !important; cursor:pointer !important; vertical-align:middle !important; }
#pm-pedidos-app .pm-ped-tabs { display:flex !important; flex-wrap:wrap !important; gap:8px !important;
  margin:0 0 20px !important; padding:0 !important; }
#pm-pedidos-app .pm-ped-tab { display:inline-flex !important; align-items:center !important; margin:0 !important;
  padding:9px 16px !important; min-height:42px !important;
  border:1.5px solid var(--pm-input-border) !important; border-radius:9999px !important;
  background:var(--pm-card) !important; color:var(--pm-muted) !important;
  font-size:15px !important; font-weight:500 !important; line-height:1.3 !important; text-decoration:none !important; }
#pm-pedidos-app .pm-ped-tab.active { background:var(--pm-primary-tint) !important; color:var(--pm-text) !important;
  font-weight:700 !important; border-color:var(--mapos-border,#e5e7eb) !important;
  box-shadow:inset 0 -3px 0 var(--mapos-primary,#F37338) !important; }
/* Cards/secoes: moldura na cor primaria do tema (botoes do tema). */
#pm-pedidos-app .pm-ped-card { display:block !important; margin:0 0 20px !important; padding:22px !important;
  border:1px solid var(--mapos-border,#e5e7eb) !important; border-radius:16px !important;
  background:var(--pm-card) !important; color:var(--pm-text) !important; min-width:0 !important; }
#pm-pedidos-app .pm-ped-card h3 { display:flex !important; flex-wrap:wrap !important; align-items:center !important; gap:10px !important; margin:0 0 16px !important; font-size:20px !important; font-weight:700 !important; line-height:1.25 !important; }
#pm-pedidos-app .pm-ped-item, #pm-pedidos-app .pm-ped-radio-card, #pm-pedidos-app .pm-ped-venda-card, #pm-pedidos-app .pm-ped-combo-lista, #pm-pedidos-app .pm-ped-modal { border:1px solid var(--mapos-border,#e5e7eb) !important;
  border-radius:14px !important; background:var(--pm-card) !important; min-width:0 !important; }
#pm-pedidos-app fieldset { display:block !important; margin:0 !important; padding:16px !important;
  border:1px solid var(--mapos-border,#e5e7eb) !important; border-radius:14px !important;
  background:var(--pm-card) !important; min-width:0 !important; }
#pm-pedidos-app legend { display:block !important; margin:0 !important; padding:0 8px !important;
  font-size:16px !important; font-weight:700 !important; line-height:1.4 !important; color:var(--pm-text) !important; }
#pm-pedidos-app .pm-ped-form, #pm-pedidos-app .pm-ped-grid, #pm-pedidos-app .pm-ped-item-row, #pm-pedidos-app .pm-ped-modal-grid { display:grid !important; gap:14px !important; min-width:0 !important; }
#pm-pedidos-app .pm-ped-actions, #pm-pedidos-app .pm-ped-inline, #pm-pedidos-app .pm-ped-select-acao { display:flex !important; flex-wrap:wrap !important; gap:10px !important; align-items:center !important; min-width:0 !important; }
#pm-pedidos-app label.pm-ped-check, #pm-pedidos-app label.pm-ped-radio, #pm-pedidos-app label.pm-ped-radio-card,
#pm-pedidos-app label.pm-ped-venda-card, #pm-pedidos-app label.pm-ped-selecionar { display:flex !important; gap:10px !important;
  align-items:center !important; margin:0 !important; }
#pm-pedidos-app table { width:100% !important; border-collapse:collapse !important; }
#pm-pedidos-app th, #pm-pedidos-app td { padding:10px 8px !important; margin:0 !important;
  border-bottom:1px solid var(--pm-border) !important; text-align:left !important;
  font-size:15px !important; line-height:1.45 !important; vertical-align:top !important; }
#pm-pedidos-app img, #pm-pedidos-app video, #pm-pedidos-app canvas, #pm-pedidos-app svg { max-width:100% !important; }
#pm-pedidos-relatorios h2 { display:block !important; margin:8px 0 !important; font-size:28px !important; font-weight:700 !important; line-height:1.2 !important; }
#pm-pedidos-relatorios .pm-rel-card { display:block !important; margin:0 0 20px !important; padding:22px !important;
  border:1px solid var(--mapos-border,#e5e7eb) !important; border-radius:16px !important;
  background:var(--pm-card) !important; color:var(--pm-text) !important; overflow-x:auto !important; }
#pm-pedidos-relatorios .pm-rel-card h3 { display:block !important; margin:0 0 14px !important; font-size:19px !important; font-weight:700 !important; line-height:1.3 !important; }
#pm-pedidos-relatorios .pm-rel-form { display:flex !important; flex-wrap:wrap !important; gap:12px !important;
  align-items:flex-end !important; margin:0 0 20px !important; padding:0 !important; }
#pm-pedidos-relatorios .pm-rel-muted { font-size:14px !important; line-height:1.5 !important; color:var(--pm-muted) !important; }
#pm-pedidos-relatorios .pm-rel-alerta { display:block !important; padding:14px 16px !important; margin:0 0 16px !important;
  border:1px solid var(--mapos-border,#e5e7eb) !important; border-radius:12px !important;
  background:var(--pm-danger-soft) !important; color:var(--pm-danger-ink) !important;
  font-size:15px !important; font-weight:600 !important; }
#pm-pedidos-relatorios table { width:100% !important; border-collapse:collapse !important; }
#pm-pedidos-relatorios th, #pm-pedidos-relatorios td { padding:9px 10px !important; margin:0 !important;
  border-bottom:1px solid var(--pm-border) !important; text-align:left !important;
  font-size:15px !important; line-height:1.45 !important; }
#pm-pedidos-relatorios .pm-info-rodape { display:block !important; margin:18px 0 0 !important;
  text-align:right !important; font-size:11px !important; }
#pm-pedidos-app.pm-ped-wrap { display:block !important; }
#pm-pedidos-app .pm-ped-origem { margin:0 !important; }
#pm-pedidos-app .pm-ped-item-produto { width:100% !important; }
#pm-pedidos-app .pm-ped-combo { position:relative !important; display:block !important; min-width:0 !important; }
#pm-pedidos-app .pm-ped-combo-flex { flex:1 1 auto !important; min-width:0 !important; }
#pm-pedidos-app .pm-ped-muted-margem { margin:0 0 10px !important; }
#pm-pedidos-app .pm-ped-muted-sem-margem { margin:0 !important; }
#pm-pedidos-app .pm-ped-origem-lista { margin-top:12px !important; }
#pm-pedidos-app .pm-ped-item { display:block !important; margin:0 0 14px !important; padding:16px !important; }
#pm-pedidos-app .pm-ped-item header { display:flex !important; flex-wrap:wrap !important; gap:8px !important; align-items:center !important; margin:0 0 8px !important; }
#pm-pedidos-app .pm-ped-radio-card, #pm-pedidos-app .pm-ped-venda-card { display:flex !important;
  gap:10px !important; align-items:flex-start !important; margin:0 0 10px !important; padding:12px 14px !important; cursor:pointer !important; }
#pm-pedidos-app .pm-ped-combo-lista { position:absolute !important; z-index:60 !important; left:0 !important; right:0 !important;
  top:calc(100% + 4px) !important; margin:0 !important; padding:6px !important; list-style:none !important;
  background:var(--pm-card) !important; max-height:288px !important; overflow-y:auto !important; }
#pm-pedidos-app .pm-ped-combo-opcao { display:block !important; margin:0 !important; padding:9px 10px !important; cursor:pointer !important; }
#pm-pedidos-app .pm-ped-combo-limpar { position:absolute !important; right:6px !important; top:50% !important;
  width:28px !important; height:28px !important; min-height:28px !important; margin:0 !important; padding:0 !important;
  border:0 !important; border-radius:50% !important; background:transparent !important; color:var(--pm-muted) !important;
  font-size:17px !important; line-height:1 !important; cursor:pointer !important; }
#pm-pedidos-app .pm-ped-selecionado { display:flex !important; align-items:center !important; gap:7px !important; margin:5px 0 0 !important; }
#pm-pedidos-app .pm-ped-ponto { display:inline-block !important; width:9px !important; height:9px !important;
  border-radius:50% !important; flex:0 0 auto !important; }
#pm-pedidos-app .pm-ped-inline select, #pm-pedidos-app .pm-ped-inline input { width:auto !important; flex:1 1 auto !important; }
#pm-pedidos-app .pm-ped-table select { min-width:180px !important; }
#pm-pedidos-app .pm-ped-modal-overlay { position:fixed !important; inset:0 !important; z-index:1050 !important;
  display:flex !important; align-items:center !important; justify-content:center !important;
  margin:0 !important; padding:16px !important; background:rgba(15,10,30,.55) !important; }
#pm-pedidos-app .pm-ped-modal { width:100% !important; max-width:560px !important; max-height:calc(100dvh - 32px) !important;
  overflow-y:auto !important; margin:0 !important; }
#pm-pedidos-app .pm-ped-btn-outline { padding:8px 12px !important; font-size:13px !important; min-height:40px !important; }
#pm-pedidos-app input.pm-ped-combo-input { padding-right:38px !important; }

@media (max-width:720px) {
  #pm-pedidos-app .pm-ped-title { font-size:24px !important; }
  #pm-pedidos-app .pm-ped-card, #pm-pedidos-relatorios .pm-rel-card { padding:16px !important; border-radius:14px !important; }
  #pm-pedidos-app .pm-ped-tabs { flex-wrap:nowrap !important; overflow-x:auto !important; padding-bottom:4px !important; }
  #pm-pedidos-app .pm-ped-tab { white-space:nowrap !important; flex:0 0 auto !important; }
  #pm-pedidos-app .pm-ped-actions .pm-ped-btn { flex:1 1 auto !important; }
}
#pm-pedidos-app [hidden], #pm-pedidos-relatorios [hidden] { display:none !important; }
}

/* ===== Fluxo refazer Pedidos: tipos separados, filtro, total, folha ===== */
@layer shell {
#pm-pedidos-app .pm-ped-tipos { display:grid !important; grid-template-columns:repeat(auto-fit,minmax(min(220px,100%),1fr)) !important; gap:12px !important; }
#pm-pedidos-app .pm-ped-tipo-card { display:flex !important; gap:10px !important; align-items:flex-start !important;
  margin:0 !important; padding:14px !important; cursor:pointer !important;
  border:1.5px solid var(--pm-input-border) !important; border-radius:14px !important; background:var(--pm-card) !important; }
#pm-pedidos-app .pm-ped-tipo-card:has(input:checked) { border:1px solid var(--mapos-border,#e5e7eb) !important; background:var(--pm-primary-tint) !important; }
#pm-pedidos-app .pm-ped-tipo-card strong { display:block !important; font-size:16px !important; line-height:1.3 !important; }
#pm-pedidos-app .pm-ped-tipo-card span { display:block !important; color:var(--pm-muted) !important; font-size:13px !important; line-height:1.45 !important; margin-top:3px !important; }
#pm-pedidos-app .pm-ped-obrigatorio { color:var(--pm-danger-ink) !important; font-weight:700 !important; }
#pm-pedidos-app .pm-ped-passo { display:block !important; margin:0 0 10px !important; font-size:13px !important;
  font-weight:700 !important; letter-spacing:.4px !important; text-transform:uppercase !important; color:var(--pm-muted) !important; }
#pm-pedidos-app .pm-ped-filtros { display:flex !important; flex-wrap:wrap !important; gap:8px !important; align-items:center !important; margin:0 0 16px !important; }
#pm-pedidos-app .pm-ped-chip { display:inline-flex !important; align-items:center !important; margin:0 !important;
  padding:8px 14px !important; min-height:40px !important; border:1.5px solid var(--pm-input-border) !important;
  border-radius:9999px !important; background:var(--pm-card) !important; color:var(--pm-muted) !important;
  font:inherit !important; font-size:14px !important; font-weight:600 !important; cursor:pointer !important; }
#pm-pedidos-app .pm-ped-chip.active { background:var(--pm-primary-tint) !important; color:var(--pm-text) !important;
  border-color:var(--mapos-border,#e5e7eb) !important; box-shadow:inset 0 -3px 0 var(--mapos-primary,#F37338) !important; }
#pm-pedidos-app .pm-ped-filtro-busca { flex:1 1 200px !important; min-width:0 !important; }
#pm-pedidos-app .pm-ped-total { display:flex !important; flex-wrap:wrap !important; gap:8px 18px !important;
  justify-content:flex-end !important; margin:12px 0 0 !important; padding:12px 0 0 !important;
  border-top:1px solid var(--pm-border) !important; font-size:15px !important; }
#pm-pedidos-app .pm-ped-detalhes { display:block !important; margin:0 !important; }
#pm-pedidos-app .pm-ped-detalhes summary { display:inline-flex !important; align-items:center !important;
  min-height:44px !important; padding:8px 4px !important; cursor:pointer !important;
  font-weight:600 !important; color:var(--pm-primary-strong) !important; }
#pm-pedidos-app .pm-ped-item-row { grid-template-columns:minmax(0,2fr) minmax(0,2fr) 90px 120px auto !important; }
#pm-pedidos-app .pm-ped-item-remover { align-self:end !important; }
#pm-pedidos-app .pm-ped-resumo-linha { display:flex !important; flex-wrap:wrap !important; gap:6px 14px !important; margin:6px 0 0 !important; }
@media (max-width:720px) {
  #pm-pedidos-app .pm-ped-tabs { flex-wrap:wrap !important; overflow-x:visible !important; }
  #pm-pedidos-app .pm-ped-tab { white-space:normal !important; flex:1 1 auto !important; justify-content:center !important; }
  #pm-pedidos-app .pm-ped-item-row { grid-template-columns:1fr 1fr !important; }
  #pm-pedidos-app .pm-ped-item-row .pm-ped-item-produto-wrap { grid-column:1 / -1 !important; }
}
/* Folha de impressao do pedido (padrao doc-* da base + complementos) */
#pm-pedidos-imprimir .pm-imp-aviso { border:1px solid var(--mapos-border,#e5e7eb); border-radius:12px;
  padding:12px 14px; margin:0 0 14px; font-size:14px; }
#pm-pedidos-imprimir .pm-imp-acoes { display:flex; flex-wrap:wrap; gap:10px; margin:0 0 16px; }
#pm-pedidos-imprimir .pm-imp-btn { display:inline-flex; align-items:center; min-height:44px; padding:10px 18px;
  border:1px solid var(--mapos-border,#e5e7eb); border-radius:10px; background:var(--mapos-primary,#F37338);
  color:var(--mapos-on-primary,#1f1633); font:inherit; font-weight:700; cursor:pointer; text-decoration:none; }
#pm-pedidos-imprimir .pm-imp-btn-voltar { background:transparent; color:inherit; }
#pm-pedidos-imprimir .pm-imp-rodape { margin-top:22px; padding-top:10px; border-top:1px solid #ccc;
  font-size:11px; text-align:right; opacity:.75; }
#pm-pedidos-imprimir .pm-imp-total { text-align:right; font-size:16px; margin-top:10px; }
#pm-pedidos-imprimir .pm-imp-logo { max-width:140px; height:auto; }
#pm-pedidos-imprimir .pm-imp-qr { display:flex; gap:14px; align-items:center; margin:10px 0 14px; font-size:13px; }
#pm-pedidos-imprimir .pm-imp-qr img { width:28mm; height:28mm; display:block; }
@layer shell {
  #pm-pedidos-imprimir .pm-imp-qr { display:flex !important; gap:14px !important; align-items:center !important; margin:10px 0 14px !important; }
  #pm-pedidos-imprimir .pm-imp-qr img { width:28mm !important; height:28mm !important; display:block !important; }
}
@media print { #pm-pedidos-imprimir .pm-imp-acoes, #pm-pedidos-imprimir .pm-imp-aviso { display:none !important; } }
}

/* ===== v3.0.6: lista resumida (detalhe ao abrir) + nota Compras =====
 * Registro recolhido mostra so codigo, tipo, cliente, data, total e
 * status; itens/observacoes/acoes ficam no detalhe (<details> nativo,
 * sem JS). Bordas na cor dos botoes do tema, sem rolagem lateral. */
@layer shell {
#pm-pedidos-app .pm-ped-nota-compras { display:block !important; margin:0 0 14px !important;
  font-size:13px !important; line-height:1.5 !important; color:var(--pm-muted) !important; }
#pm-pedidos-app .pm-ped-lista-dica { display:block !important; margin:0 0 12px !important;
  font-size:13px !important; line-height:1.5 !important; color:var(--pm-muted) !important; }
#pm-pedidos-app #pm-ped-lista .pm-ped-item { padding:0 !important; margin:0 0 10px !important; overflow:hidden !important; }
#pm-pedidos-app .pm-ped-registro { display:block !important; margin:0 !important; }
#pm-pedidos-app .pm-ped-resumo { display:flex !important; flex-wrap:wrap !important;
  gap:6px 14px !important; align-items:center !important; min-height:54px !important;
  margin:0 !important; padding:12px 16px !important; cursor:pointer !important; list-style:none !important; }
#pm-pedidos-app .pm-ped-resumo::-webkit-details-marker { display:none !important; }
#pm-pedidos-app .pm-ped-resumo:hover { background:var(--pm-subtle) !important; }
#pm-pedidos-app .pm-ped-resumo:focus-visible { outline:3px solid var(--pm-ring) !important; outline-offset:-3px !important; }
#pm-pedidos-app .pm-ped-resumo-codigo { font-size:16px !important; white-space:nowrap !important; }
#pm-pedidos-app .pm-ped-resumo-cliente { flex:1 1 180px !important; min-width:0 !important;
  overflow-wrap:anywhere !important; font-size:15px !important; }
#pm-pedidos-app .pm-ped-resumo-data { color:var(--pm-muted) !important; font-size:14px !important; white-space:nowrap !important; }
#pm-pedidos-app .pm-ped-resumo-total { font-size:16px !important; font-weight:700 !important; white-space:nowrap !important; }
#pm-pedidos-app .pm-ped-resumo-abrir { color:var(--pm-primary-strong) !important;
  font-size:14px !important; font-weight:700 !important; white-space:nowrap !important; }
#pm-pedidos-app .pm-ped-resumo-abrir::after { content:" \25BE" !important; }
#pm-pedidos-app .pm-ped-registro[open] .pm-ped-resumo-abrir::after { content:" \25B4" !important; }
#pm-pedidos-app .pm-ped-txt-fechar { display:none !important; }
#pm-pedidos-app .pm-ped-registro[open] .pm-ped-txt-abrir { display:none !important; }
#pm-pedidos-app .pm-ped-registro[open] .pm-ped-txt-fechar { display:inline !important; }
#pm-pedidos-app .pm-ped-detalhe-completo { display:block !important; margin:0 !important;
  padding:14px 16px 16px !important; border-top:1px solid var(--pm-border) !important; }
#pm-pedidos-app .pm-ped-lista-vazia { margin:0 !important; padding:8px 2px !important;
  color:var(--pm-muted) !important; font-size:15px !important; }
@media (max-width:720px) {
  #pm-pedidos-app .pm-ped-resumo { gap:5px 10px !important; padding:12px !important; }
  #pm-pedidos-app .pm-ped-resumo-cliente { flex:1 1 130px !important; }
  #pm-pedidos-app .pm-ped-detalhe-completo { padding:12px !important; }
}
}

/* v3.0.6 complemento: bloco financeiro no detalhe do registro */
@layer shell {
#pm-pedidos-app .pm-ped-financeiro { display:block !important; margin:12px 0 0 !important;
  padding:12px 14px !important; border:1px solid var(--mapos-border,#e5e7eb) !important;
  border-radius:12px !important; background:var(--pm-subtle) !important; }
#pm-pedidos-app .pm-ped-financeiro h4 { display:block !important; margin:0 0 8px !important;
  font-size:14px !important; font-weight:700 !important; letter-spacing:.4px !important;
  text-transform:uppercase !important; color:var(--pm-muted) !important; }
#pm-pedidos-app .pm-ped-financeiro div { margin:0 0 5px !important; font-size:14px !important; line-height:1.5 !important; }
}

/* v3.0.6: selo de status/estado vazio/largura + alerta sem JS (item 102). */
@layer shell {
  #pm-pedidos-app .pm-ped-badge-ok { background:var(--pm-success-soft) !important; color:var(--pm-success-ink) !important; }
  #pm-pedidos-app .pm-ped-badge-status { background:var(--pm-neutral-soft,#e4ddec) !important; color:var(--pm-neutral-ink,#4b4560) !important; }
  #pm-pedidos-app .pm-ped-empty { display:block !important; margin:0 !important; padding:22px !important;
    border:1px dashed var(--mapos-border,#e5e7eb) !important; border-radius:14px !important;
    text-align:center !important; color:var(--pm-muted) !important; }
  #pm-pedidos-app .pm-ped-largo { width:100% !important; max-width:100% !important; }

  #pm-pedidos-app .pm-ped-js-alerta { display:block !important; padding:14px 16px !important; margin:0 0 16px !important;
    border:1.5px solid var(--pm-danger-ink,#b31818) !important; border-radius:12px !important;
    background:var(--pm-danger-soft,#f8d2d2) !important; color:var(--pm-danger-ink,#b31818) !important;
    font-size:15px !important; font-weight:600 !important; line-height:1.5 !important;
    opacity:0; visibility:hidden; animation:pm-ped-js-alerta 0s linear 5s forwards !important; }
  #pm-pedidos-app .pm-ped-js-alerta[hidden] { display:none !important; }
  @keyframes pm-ped-js-alerta { to { opacity:1; visibility:visible; } }
  #pm-pedidos-app .pm-ajuda-btn { display:inline-flex !important; align-items:center !important; justify-content:center !important;
    width:34px !important; height:34px !important; min-height:34px !important; margin:0 0 0 8px !important;
    padding:0 !important; border:1px solid var(--mapos-border,#e5e7eb) !important; border-radius:999px !important;
    background:var(--pm-card,#fff) !important; color:var(--pm-text,inherit) !important; font:inherit !important;
    font-weight:700 !important; cursor:pointer !important; vertical-align:middle !important; }

  #pm-pedidos-imprimir .pm-ped-js-alerta { display:block !important; padding:14px 16px !important; margin:0 0 16px !important;
    border:1.5px solid var(--pm-danger-ink,#b31818) !important; border-radius:12px !important;
    background:var(--pm-danger-soft,#f8d2d2) !important; color:var(--pm-danger-ink,#b31818) !important;
    font-size:15px !important; font-weight:600 !important; line-height:1.5 !important;
    opacity:0; visibility:hidden; animation:pm-ped-js-alerta 0s linear 5s forwards !important; }
  #pm-pedidos-imprimir .pm-ped-js-alerta[hidden] { display:none !important; }
  @keyframes pm-ped-js-alerta { to { opacity:1; visibility:visible; } }
  #pm-pedidos-imprimir .pm-ajuda-btn { display:inline-flex !important; align-items:center !important; justify-content:center !important;
    width:34px !important; height:34px !important; min-height:34px !important; margin:0 0 0 8px !important;
    padding:0 !important; border:1px solid var(--mapos-border,#e5e7eb) !important; border-radius:999px !important;
    background:var(--pm-card,#fff) !important; color:var(--pm-text,inherit) !important; font:inherit !important;
    font-weight:700 !important; cursor:pointer !important; vertical-align:middle !important; }

}

/* Lista enxuta transversal: resumido primeiro, detalhe ao abrir;
 * celular primeiro, sem largura horizontal sobrando. */
@media screen {
@layer shell {
  [data-pm-enxuta-oculto="1"] { display:none !important; }
  .pm-enxuta-mais { display:block !important; width:100% !important; min-height:44px !important;
    margin:10px 0 !important; padding:10px 14px !important; border-radius:10px !important;
    border:1px solid var(--mapos-border, #cbd5e1) !important; cursor:pointer !important;
    background:var(--mapos-surface, transparent) !important; color:inherit !important; font:inherit !important; }
  .pm-enxuta-mais[hidden] { display:none !important; }
  #pm-pedidos-app { max-width:100% !important; overflow-x:clip !important; }
  #pm-pedidos-app table { max-width:100% !important; }
  #pm-pedidos-app td, #pm-pedidos-app th { overflow-wrap:anywhere !important; }
  @media (max-width:640px) {
    #pm-pedidos-app table { font-size:13px !important; }
    #pm-pedidos-app td, #pm-pedidos-app th { padding:6px 6px !important; }
    #pm-pedidos-app h2 { font-size:22px !important; }
  }
}
}
@media print {
  [data-pm-enxuta-oculto="1"] { display:revert !important; }
  .pm-enxuta-mais { display:none !important; }
}

/* ===== v3.2.8: troca simples (modal origem + item novo) ===== */
#pm-pedidos-app .pm-ped-grid-2 { display:grid; grid-template-columns:1fr 1fr; gap:12px; }
#pm-pedidos-app .pm-ped-origem-item { display:grid; grid-template-columns:auto 1fr 76px 104px; gap:10px; align-items:center; padding:10px 0; border-bottom:1px solid var(--mapos-border,#e5e7eb); }
#pm-pedidos-app .pm-ped-origem-item:last-child { border-bottom:0; }
#pm-pedidos-app .pm-ped-origem-item input[type="checkbox"] { width:20px; height:20px; accent-color:var(--pm-primary); }
#pm-pedidos-app .pm-ped-origem-item label { margin:0; }
#pm-pedidos-app .pm-ped-origem-desc { min-width:0; overflow-wrap:anywhere; }
#pm-pedidos-app details.pm-ped-detalhes > *:not(summary) { margin-top:12px; }
@media (max-width:640px) {
  #pm-pedidos-app .pm-ped-grid-2 { grid-template-columns:1fr 1fr; }
  #pm-pedidos-app .pm-ped-origem-item { grid-template-columns:auto 1fr 64px 92px; gap:8px; }
}

/* ===== v3.2.28: pedidos do site (aba Do site) ===== */
#pm-pedidos-app .pm-ped-tabs { flex-wrap:wrap; }
#pm-pedidos-app [data-pm-pedido-site] .pm-ped-actions { flex-wrap:wrap; }
#pm-pedidos-app [data-pm-pedido-site] .pm-ped-btn { min-height:44px; }
@media (max-width:640px) {
  #pm-pedidos-app [data-pm-pedido-site] .pm-ped-actions > form,
  #pm-pedidos-app [data-pm-pedido-site] .pm-ped-actions > details { flex:1 1 100%; }
  #pm-pedidos-app [data-pm-pedido-site] .pm-ped-actions .pm-ped-btn { width:100%; justify-content:center; }
}
</style>
<link rel="stylesheet" href="<?= base_url('assets/css/pm_ajuda.css') ?>?v=<?= is_file(APPPATH . '../assets/css/pm_ajuda.css') ? (string)filemtime(APPPATH . '../assets/css/pm_ajuda.css') : '1' ?>" />
<script defer src="<?= base_url('assets/js/pm_ajuda.js') ?>?v=<?= is_file(APPPATH . '../assets/js/pm_ajuda.js') ? (string)filemtime(APPPATH . '../assets/js/pm_ajuda.js') : '1' ?>"></script>
<link rel="stylesheet" href="<?= base_url('assets/css/pm_tutorial.css') ?>?v=<?= is_file(APPPATH . '../assets/css/pm_tutorial.css') ? (string)filemtime(APPPATH . '../assets/css/pm_tutorial.css') : '1' ?>" />
<script defer src="<?= base_url('assets/js/pm_tutorial.js') ?>?v=<?= is_file(APPPATH . '../assets/js/pm_tutorial.js') ? (string)filemtime(APPPATH . '../assets/js/pm_tutorial.js') : '1' ?>"></script>
<script defer src="<?= site_url('pedidos/asset_js') ?>?v=3.2.28"></script>
<script defer src="<?= base_url('assets/js/pm_pedidos.js') ?>?v=3.2.28"></script>
<div class="pm-ped-wrap" id="pm-pedidos-app" data-pm-tutorial-tela="pedidos-troca" data-pm-tutorial-url="<?= site_url('tutorial') ?>"
     data-url-clientes="<?= site_url('pedidos/ajax_clientes') ?>"
     data-url-produtos="<?= site_url('pedidos/ajax_produtos') ?>"
     data-url-ultimas-vendas="<?= site_url('pedidos/ajax_ultimas_vendas') ?>"
     data-url-servicos="<?= site_url('pedidos/ajax_servicos') ?>"
     data-url-origem-itens="<?= site_url('pedidos/ajax_origem_itens') ?>"
     data-url-estado="<?= site_url('pedidos/ajax_estado') ?>"
     data-url-entregadores-alerta="<?= site_url('pedidos/ajax_entregadores_alerta') ?>"
     data-url-alerta-entregador="<?= site_url('pedidos/ajax_alerta_entregador') ?>"
     data-url-alertas-pedido="<?= site_url('pedidos/ajax_alertas_pedido') ?>"
     data-csrf-name="<?= $h($csrfName) ?>"
     data-csrf-cookie="<?= $h((string)$this->config->item('csrf_cookie_name')) ?>">
  <div id="pm-ped-alerta-raiz"></div>
  <div class="pm-ped-js-alerta" id="pm-ped-js-alerta">⚠ JavaScript do módulo não carregou. No Painel Master, importe Pedidos v3.2.8, aplique nas bases marcadas e recarregue (Ctrl+F5).</div>
  <div class="pm-ped-header">
    <div>
      <h2 class="pm-ped-title">Pedidos, Insumos &amp; Trocas <?php if (!empty($pmAjuda) && (!empty($pmAjuda['objetivo']) || !empty($pmAjuda['secoes']))): ?><button type="button" class="pm-ajuda-btn" data-pm-ajuda data-pm-ajuda-json="<?= htmlspecialchars(json_encode($pmAjuda, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), ENT_QUOTES, 'UTF-8') ?>" title="Ajuda — como funciona Pedidos, Insumos & Trocas" aria-label="Ajuda — como funciona Pedidos, Insumos & Trocas">?</button><?php endif; ?></h2>
    </div>
    <div class="pm-ped-actions">
      <a class="pm-ped-btn pm-ped-btn-primary" data-pm-tour="ped-novo" href="<?= site_url('pedidos/aba/novo') ?>">+ Novo Pedido</a>
      <a class="pm-ped-btn pm-ped-btn-success" data-pm-tour="ped-trocas" href="<?= site_url('pedidos/aba/trocas') ?>">Trocas</a>
      <?php if (empty($relatoriosCentralizadosOcultar)): ?><a class="pm-ped-btn" href="<?= site_url('pedidos/relatorios') ?>">Relatórios</a><?php endif; ?>
    </div>
  </div>

  <?php if (!empty($erroPainel)): ?><div class="pm-ped-alert pm-ped-alert-err"><?= $h($erroPainel) ?></div><?php endif; ?>
  <?php if ($this->session->flashdata('success')): ?><div class="pm-ped-alert pm-ped-alert-ok"><?= $h($this->session->flashdata('success')) ?></div><?php endif; ?>
  <?php if ($this->session->flashdata('error')): ?><div class="pm-ped-alert pm-ped-alert-err"><?= $h($this->session->flashdata('error')) ?></div><?php endif; ?>

  <nav class="pm-ped-tabs">
    <?php foreach (['pedidos' => 'Pedidos', 'site' => 'Do site', 'novo' => 'Novo Pedido', 'importar' => 'Importar OS/Venda', 'trocas' => 'Trocas', 'cadastros' => 'Cadastro Rápido'] as $k => $label): ?>
      <a class="pm-ped-tab <?= $abaAtual === $k ? 'active' : '' ?>" href="<?= site_url('pedidos/aba/' . $k) ?>"><?= $label ?><?php if ($k === 'site' && !empty($pedidosSiteNovos)): ?> <span class="pm-ped-badge pm-ped-badge-danger"><?= (int)$pedidosSiteNovos ?> novo(s)</span><?php endif; ?></a>
    <?php endforeach; ?>
  </nav>

  <?php if ($abaAtual === 'pedidos'): ?>
    <div class="pm-ped-filtros" role="group" aria-label="Filtrar pedidos por tipo">
      <button type="button" class="pm-ped-chip active" data-pm-filtro-tipo="">Todos</button>
      <?php foreach ($tiposNovo as $k => $label): ?>
        <button type="button" class="pm-ped-chip" data-pm-filtro-tipo="<?= $h($k) ?>"><?= $h($label) ?></button>
      <?php endforeach; ?>
      <span class="pm-ped-filtro-busca"><input type="search" id="pm-ped-busca-lista" data-pm-tour="ped-busca" placeholder="Buscar código, cliente, item…" aria-label="Buscar na lista de pedidos" /></span>
    </div>
    <form method="get" action="<?= site_url('pedidos/aba/pedidos') ?>" class="pm-ped-filtros" aria-label="Filtrar pedidos">
      <label>Status
        <select name="status">
          <option value="">Todos</option>
          <?php foreach (['Aberto','Aprovado','Em Cotacao','Importado','Faturado','Cancelado','Recebido','Recebido parcial'] as $stFiltro): ?>
            <option value="<?= $h($stFiltro) ?>" <?= (($filtros['status'] ?? '') === $stFiltro) ? 'selected' : '' ?>><?= $h($stFiltro) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <label>De <input type="date" name="inicio" value="<?= $h($filtros['inicio'] ?? '') ?>" /></label>
      <label>Até <input type="date" name="fim" value="<?= $h($filtros['fim'] ?? '') ?>" /></label>
      <label class="pm-ped-check"><input type="checkbox" name="atrasados" value="1" <?= !empty($filtros['atrasados']) ? 'checked' : '' ?> /> Só atrasados</label>
      <button class="pm-ped-btn" type="submit">Filtrar</button>
      <a class="pm-ped-btn pm-ped-btn-outline" href="<?= site_url('pedidos/exportar') ?>?formato=csv<?= !empty($filtros['status']) ? '&amp;status=' . urlencode((string)$filtros['status']) : '' ?>">Exportar CSV</a>
      <a class="pm-ped-btn pm-ped-btn-outline" href="<?= site_url('pedidos/exportar') ?>?formato=xls<?= !empty($filtros['status']) ? '&amp;status=' . urlencode((string)$filtros['status']) : '' ?>">Exportar XLS</a>
      <span class="pm-ped-muted"><?= (int)($pedidosTotal ?? count($pedidos)) ?> registro(s) · página <?= (int)($pedidosPagina ?? 1) ?>/<?= (int)($pedidosPaginas ?? 1) ?></span>
      <?php if (($pedidosPagina ?? 1) > 1): ?><a class="pm-ped-btn pm-ped-btn-outline" href="<?= site_url('pedidos/aba/pedidos') ?>?pagina=<?= (int)$pedidosPagina - 1 ?>">Anterior</a><?php endif; ?>
      <?php if (($pedidosPagina ?? 1) < ($pedidosPaginas ?? 1)): ?><a class="pm-ped-btn pm-ped-btn-outline" href="<?= site_url('pedidos/aba/pedidos') ?>?pagina=<?= (int)$pedidosPagina + 1 ?>">Próxima</a><?php endif; ?>
    </form>
    <div class="pm-ped-card" id="pm-ped-lista" data-pm-tour="ped-lista">
      <?php if (!empty($pedidos)): ?><p class="pm-ped-lista-dica"><span id="pm-ped-lista-conta"><?= count($pedidos) ?> registro(s)</span></p><?php endif; ?>
      <p class="pm-ped-lista-vazia" id="pm-ped-lista-vazia" hidden>Nenhum registro com esse filtro/busca.</p>
      <?php if (empty($pedidos)): ?>
        <p class="pm-ped-empty">Nenhum pedido. <a href="<?= site_url('pedidos/aba/novo') ?>">Criar</a>.</p>
      <?php else: foreach ($pedidos as $ped): ?>
        <?php $clienteNome = $ped['cliente']['nome'] ?? $ped['cliente_nome'] ?? (!empty($ped['clientes_id']) ? 'Cliente #' . (int)$ped['clientes_id'] : 'Sem cliente'); ?>
        <article class="pm-ped-item" data-pm-pedido data-pedido-id="<?= (int)$ped['id'] ?>" data-tipo="<?= $h($ped['tipo']) ?>">
          <details class="pm-ped-registro">
            <summary class="pm-ped-resumo" aria-label="Abrir detalhes do pedido <?= $h($ped['codigo']) ?>">
              <span class="pm-ped-resumo-codigo"><strong><?= $h($ped['codigo']) ?></strong></span>
              <span class="pm-ped-badge"><?= $h($tipos[$ped['tipo']] ?? $ped['tipo']) ?></span>
              <?php if (($ped['origem_tipo'] ?? '') === 'site'): ?><span class="pm-ped-badge pm-ped-badge-ok">Do site<?= !empty($ped['site']['anexos']) ? ' · anexo' : '' ?></span><?php endif; ?>
              <span class="pm-ped-resumo-cliente"><?= $h($clienteNome) ?></span>
              <?php if (!empty($ped['created_at'])): ?><span class="pm-ped-resumo-data"><?= $h(date('d/m/Y', strtotime((string)$ped['created_at']))) ?></span><?php endif; ?>
              <span class="pm-ped-resumo-total"><?= $brl($ped['valor_liquido'] ?? 0) ?></span>
              <span class="pm-ped-badge pm-ped-badge-status"><?= $h($ped['status']) ?></span>
              <?php if (!empty($ped['faturado_em'])): ?><span class="pm-ped-badge pm-ped-badge-ok">Faturado</span><?php endif; ?>
              <?php if (!empty($ped['alertas']['atrasado'])): ?><span class="pm-ped-badge pm-ped-badge-danger">Atrasado <?= (int)($ped['alertas']['dias_atraso'] ?? 0) ?>d</span><?php endif; ?>
              <?php if (!empty($ped['alertas']['validade_vencida'])): ?><span class="pm-ped-badge pm-ped-badge-danger">Validade vencida</span><?php endif; ?>
              <?php if (!empty($ped['alertas']['previsao_atrasada'])): ?><span class="pm-ped-badge pm-ped-badge-danger">Previsão atrasada</span><?php endif; ?>
              <span class="pm-ped-resumo-abrir"><span class="pm-ped-txt-abrir">Detalhes</span><span class="pm-ped-txt-fechar">Fechar</span></span>
            </summary>
            <div class="pm-ped-detalhe-completo">
          <div class="pm-ped-muted">
            <div class="pm-ped-resumo-linha">
              <?php if (!empty($ped['cliente']['nome'] ?? $ped['cliente_nome'] ?? '')): ?><span>Cliente: <strong><?= $h($ped['cliente']['nome'] ?? $ped['cliente_nome']) ?></strong></span>
              <?php elseif (!empty($ped['clientes_id'])): ?><span>Cliente #<?= (int)$ped['clientes_id'] ?></span><?php endif; ?>
              <?php if (!empty($ped['origem_tipo']) && !empty($ped['origem_id'])): ?><span>Origem: <?= ($ped['origem_tipo'] ?? '') === 'site' ? 'Site (pedido nº ' . (int)$ped['origem_id'] . ')' : $h(strtoupper((string)$ped['origem_tipo'])) . ' #' . (int)$ped['origem_id'] ?></span><?php endif; ?>
              <?php if (!empty($ped['site'])): ?><span>Contato do site: <strong><?= $h($ped['site']['nome'] ?? '') ?></strong><?= !empty($ped['site']['telefone']) ? ' · ' . $h($ped['site']['telefone']) : '' ?><?= !empty($ped['site']['produto_id']) ? ' · produto #' . (int)$ped['site']['produto_id'] : '' ?></span><?php endif; ?>
              <?php foreach (($ped['site']['anexos'] ?? []) as $anexoSite): ?><span>Anexo do site: <a href="<?= site_url('pedidos/site_anexo/' . (int)$anexoSite['id']) ?>?ver=1" target="_blank" rel="noopener"><?= $h($anexoSite['nome']) ?></a> (<a href="<?= site_url('pedidos/site_anexo/' . (int)$anexoSite['id']) ?>">baixar</a>)</span><?php endforeach; ?>
              <?php if (($ped['tipo'] ?? '') === 'troca_cliente' && (float)($ped['valor_abatido'] ?? 0) > 0): ?>
                <span>Crédito: <strong><?= $h($creditoDestinos[$ped['credito_destino'] ?? 'abater_conversao'] ?? 'Abater na conversão') ?></strong></span>
              <?php endif; ?>
              <?php if (!empty($ped['created_at'])): ?><span><?= $h(date('d/m/Y H:i', strtotime((string)$ped['created_at']))) ?></span><?php endif; ?>
            </div>
            <?php foreach (($ped['itens'] ?? []) as $it): ?>
              <div>• <?= $h($it['descricao']) ?> (<?= (float)$it['quantidade'] ?>x · <?= $brl($it['subtotal']) ?>)</div>
            <?php endforeach; ?>
            <div>Bruto <?= $brl($ped['valor_bruto']) ?><?php if ((float)$ped['valor_abatido'] > 0): ?> · abatido -<?= $brl($ped['valor_abatido']) ?><?php endif; ?><?php if ((float)($ped['valor_desconto'] ?? 0) > 0): ?> · desconto -<?= $brl($ped['valor_desconto']) ?><?php endif; ?><?php if ((float)($ped['valor_frete'] ?? 0) > 0): ?> · frete +<?= $brl($ped['valor_frete']) ?><?php endif; ?> · <strong>líquido <?= $brl($ped['valor_liquido']) ?></strong><?php if ((float)($ped['valor_sinal'] ?? 0) > 0): ?> · sinal <?= $brl($ped['valor_sinal']) ?><?= !empty($ped['sinal_forma']) ? ' (' . $h($ped['sinal_forma']) . ')' : '' ?> · restante <strong><?= $brl($ped['valor_restante'] ?? max(0, (float)$ped['valor_liquido'] - (float)$ped['valor_sinal'])) ?></strong><?php endif; ?></div>
            <?php if (!empty($ped['prazo_entrega']) || !empty($ped['validade_ate']) || !empty($ped['previsao_chegada'])): ?>
              <div><?php if (!empty($ped['prazo_entrega'])): ?>Prazo: <strong><?= $h(date('d/m/Y', strtotime((string)$ped['prazo_entrega']))) ?></strong><?php endif; ?>
              <?php if (!empty($ped['validade_ate'])): ?> · Validade: <?= $h(date('d/m/Y', strtotime((string)$ped['validade_ate']))) ?><?php endif; ?>
              <?php if (!empty($ped['previsao_chegada'])): ?> · Previsão de chegada: <?= $h(date('d/m/Y', strtotime((string)$ped['previsao_chegada']))) ?><?php endif; ?>
              <?php if (!empty($ped['fornecedor_id'])): ?> · Fornecedor #<?= (int)$ped['fornecedor_id'] ?><?php endif; ?></div>
            <?php endif; ?>
            <?php if (!empty($ped['cancelado_em'])): ?><div><strong>Cancelado</strong> em <?= $h($ped['cancelado_em']) ?><?= !empty($ped['motivo_cancelamento']) ? ': ' . $h($ped['motivo_cancelamento']) : '' ?></div><?php endif; ?>
            <?php $creditoValor = max((float)($ped['valor_abatido'] ?? 0), (float)($ped['troca']['valor_credito'] ?? 0)); ?>
            <div class="pm-ped-financeiro">
              <h4>Financeiro</h4>
              <?php if (($ped['tipo'] ?? '') === 'estoque'): ?>
                <div>Estoque interno: <strong>sem conta a receber</strong>.</div>
              <?php elseif (($ped['tipo'] ?? '') === 'troca_fornecedor'): ?>
                <div>Legado: tratar no módulo <strong>Compras</strong>.</div>
              <?php else: ?>
                <div>Líquido a faturar: <strong><?= $brl($ped['valor_liquido'] ?? 0) ?></strong><?php if ($creditoValor > 0 && ($ped['tipo'] ?? '') === 'troca_cliente'): ?> · crédito da troca <?= $brl($creditoValor) ?> (<?= $h($creditoDestinos[$ped['credito_destino'] ?? 'abater_conversao'] ?? 'Abater na conversão') ?><?= ($ped['credito_destino'] ?? '') === 'crediario' ? ' — não abate de novo na conversão' : '' ?>)<?php endif; ?></div>
                <?php if (!empty($ped['faturado_em'])): ?>
                  <div><strong>Faturado</strong> em <?= $h($ped['faturado_em']) ?> na <?= strtoupper($h($ped['destino_tipo'] ?? '')) ?> #<?= (int)($ped['destino_id'] ?? 0) ?>.</div>
                <?php elseif (!empty($ped['destino_id'])): ?>
                  <div>Convertido para <?= strtoupper($h($ped['destino_tipo'] ?? '')) ?> #<?= (int)$ped['destino_id'] ?>, <strong>não faturado</strong>. Fature na base e use <strong>Verificar faturamento</strong>.</div>
                <?php else: ?>
                  <div><strong>Sem lançamento</strong> até converter e faturar.</div>
                <?php endif; ?>
              <?php endif; ?>
            </div>
            <?php $convertido = !empty($ped['convertido_em']) || (!empty($ped['destino_id']) && in_array($ped['status'], ['Importado','Faturado'], true)); ?>
            <?php if ($convertido): ?><div><strong>Convertido:</strong> <?= strtoupper($h($ped['destino_tipo'])) ?> #<?= (int)$ped['destino_id'] ?><?php if (!empty($ped['convertido_em'])): ?> em <?= $h($ped['convertido_em']) ?><?php endif; ?></div>
            <?php elseif (!empty($ped['destino_tipo'])): ?><div>Conversão parcial pendente: <?= strtoupper($h($ped['destino_tipo'])) ?> #<?= (int)$ped['destino_id'] ?>. Retome no mesmo destino.<?php if (!empty($ped['conversao_pendencia'])): ?> <?= $h($ped['conversao_pendencia']) ?><?php endif; ?></div><?php endif; ?>
            <?php if (!empty($ped['observacoes'])): ?><div><?= nl2br($h($ped['observacoes'])) ?></div><?php endif; ?>
            <?php if (!empty($ped['aprovado_em'])): ?><div>Aprovado em <?= $h($ped['aprovado_em']) ?></div><?php endif; ?>
          </div>
          <div class="pm-ped-actions">
            <a class="pm-ped-btn" href="<?= site_url('pedidos/imprimir/' . (int)$ped['id']) ?>" target="_blank" rel="noopener">Imprimir</a>
            <button type="button" class="pm-ped-btn" data-pm-alerta-entregador data-pedido-id="<?= (int)$ped['id'] ?>" data-pedido-codigo="<?= $h($ped['codigo']) ?>">Alertar entregador</button>
            <?php if (!empty($modulosInstalados['etiquetas'])): ?>
            <a class="pm-ped-btn" href="<?= site_url('etiquetas/imprimir') ?>?tipo=pedido&amp;ids=<?= (int)$ped['id'] ?>&amp;situacao=pedido&amp;origem=pedidos" target="_blank" rel="noopener" title="Etiqueta QR do pedido">Etiqueta QR</a>
            <?php endif; ?>
            <form method="post" action="<?= site_url('pedidos/duplicar_pedido/' . (int)$ped['id']) ?>">
              <input type="hidden" name="<?= $csrfName ?>" value="<?= $csrfHash ?>" />
              <button class="pm-ped-btn pm-ped-btn-outline" type="submit">Duplicar</button>
            </form>
            <?php $travadoTela = !empty($convertido) || !empty($ped['faturado_em']) || !empty($ped['cancelado_em']) || ($ped['status'] ?? '') === 'Cancelado'; ?>
            <?php if (!$travadoTela): ?>
            <details class="pm-ped-detalhes">
              <summary>Editar</summary>
              <form method="post" action="<?= site_url('pedidos/editar_pedido/' . (int)$ped['id']) ?>" class="pm-ped-inline">
                <input type="hidden" name="<?= $csrfName ?>" value="<?= $csrfHash ?>" />
                <label>Prazo <input type="date" name="prazo_entrega" value="<?= $h($ped['prazo_entrega'] ?? '') ?>" /></label>
                <label>Validade <input type="date" name="validade_ate" value="<?= $h($ped['validade_ate'] ?? '') ?>" /></label>
                <label>Desconto (R$) <input type="number" step="0.01" min="0" name="valor_desconto" value="<?= $h($ped['valor_desconto'] ?? 0) ?>" /></label>
                <label>Frete (R$) <input type="number" step="0.01" min="0" name="valor_frete" value="<?= $h($ped['valor_frete'] ?? 0) ?>" /></label>
                <label>Sinal (R$) <input type="number" step="0.01" min="0" name="valor_sinal" value="<?= $h($ped['valor_sinal'] ?? 0) ?>" /></label>
                <label>Forma do sinal <input name="sinal_forma" value="<?= $h($ped['sinal_forma'] ?? '') ?>" placeholder="Pix, dinheiro…" /></label>
                <?php if (($ped['tipo'] ?? '') === 'estoque'): ?>
                <label>Previsão <input type="date" name="previsao_chegada" value="<?= $h($ped['previsao_chegada'] ?? '') ?>" /></label>
                <?php endif; ?>
                <label>Observações <input name="observacoes" value="<?= $h($ped['observacoes'] ?? '') ?>" /></label>
                <button class="pm-ped-btn" type="submit">Salvar edição</button>
              </form>
            </details>
            <details class="pm-ped-detalhes">
              <summary>Cancelar</summary>
              <form method="post" action="<?= site_url('pedidos/cancelar_pedido/' . (int)$ped['id']) ?>" class="pm-ped-inline" data-pm-confirmar="Cancelar este pedido? O histórico fica mantido.">
                <input type="hidden" name="<?= $csrfName ?>" value="<?= $csrfHash ?>" />
                <input name="motivo" required placeholder="Motivo do cancelamento" aria-label="Motivo do cancelamento" />
                <button class="pm-ped-btn pm-ped-btn-danger" type="submit">Cancelar pedido</button>
              </form>
            </details>
            <?php endif; ?>
            <?php if (($ped['tipo'] ?? '') === 'estoque' && empty($ped['cancelado_em'])): ?>
            <details class="pm-ped-detalhes">
              <summary>Receber (parcial ou total)</summary>
              <form method="post" action="<?= site_url('pedidos/receber_pedido/' . (int)$ped['id']) ?>" class="pm-ped-inline">
                <input type="hidden" name="<?= $csrfName ?>" value="<?= $csrfHash ?>" />
                <?php foreach (($ped['itens'] ?? []) as $itRec): $faltaRec = max(0, (float)$itRec['quantidade'] - (float)($itRec['quantidade_recebida'] ?? 0)); ?>
                  <label><?= $h($itRec['descricao']) ?> (falta <?= $h(rtrim(rtrim(number_format($faltaRec, 3, ',', '.'), '0'), ',')) ?>)
                    <input type="hidden" name="receber_item_id[]" value="<?= (int)$itRec['id'] ?>" />
                    <input type="number" step="0.001" min="0" max="<?= $h($faltaRec) ?>" name="receber_quantidade[]" value="0" />
                  </label>
                <?php endforeach; ?>
                <label class="pm-ped-check"><input type="checkbox" name="receber_tudo" value="1" /> Receber tudo que falta</label>
                <button class="pm-ped-btn" type="submit">Registrar recebimento</button>
              </form>
            </details>
            <?php endif; ?>
            <?php if ($ped['status'] !== 'Aprovado' && empty($ped['faturado_em']) && empty($ped['cancelado_em']) && empty($convertido)): ?>
              <form method="post" action="<?= site_url('pedidos/aprovar_pedido/' . (int)$ped['id']) ?>">
                <input type="hidden" name="<?= $csrfName ?>" value="<?= $csrfHash ?>" />
                <button class="pm-ped-btn pm-ped-btn-success" type="submit">Aprovar</button>
              </form>
            <?php endif; ?>
            <?php if (empty($convertido)): ?>
            <?php if (!empty($ped['clientes_id'])): ?>
              <form method="post" action="<?= site_url('pedidos/converter_para_venda/' . (int)$ped['id']) ?>">
                <input type="hidden" name="<?= $csrfName ?>" value="<?= $csrfHash ?>" />
                <button class="pm-ped-btn pm-ped-btn-primary" type="submit"><?= (!empty($ped['destino_id']) && ($ped['destino_tipo'] ?? '') === 'venda') ? 'Retomar conversão (venda)' : 'Converter em venda' ?></button>
              </form>
              <form method="post" action="<?= site_url('pedidos/converter_para_os/' . (int)$ped['id']) ?>">
                <input type="hidden" name="<?= $csrfName ?>" value="<?= $csrfHash ?>" />
                <button class="pm-ped-btn" type="submit"><?= (!empty($ped['destino_id']) && ($ped['destino_tipo'] ?? '') === 'os') ? 'Retomar conversão (OS)' : 'Converter em OS' ?></button>
              </form>
            <?php else: ?>
              <span class="pm-ped-muted">Sem cliente: só importar para venda/OS existente.</span>
            <?php endif; ?>
            <details class="pm-ped-detalhes">
              <summary>Importar para venda/OS já existente</summary>
              <form method="post" action="<?= site_url('pedidos/importar_para') ?>" class="pm-ped-inline">
                <input type="hidden" name="<?= $csrfName ?>" value="<?= $csrfHash ?>" />
                <input type="hidden" name="pedido_id" value="<?= (int)$ped['id'] ?>" />
                <select name="destino_tipo" aria-label="Destino"><option value="venda">Venda</option><option value="os">OS</option></select>
                <input type="number" name="destino_id" min="1" placeholder="Nº" required aria-label="Número do destino" />
                <button class="pm-ped-btn" type="submit">Importar</button>
              </form>
            </details>
            <?php endif; // fim: não convertido ?>
            <?php if (!empty($ped['destino_id'])): ?>
              <form method="post" action="<?= site_url('pedidos/verificar_faturamento/' . (int)$ped['id']) ?>">
                <input type="hidden" name="<?= $csrfName ?>" value="<?= $csrfHash ?>" />
                <button class="pm-ped-btn pm-ped-btn-outline" type="submit">Verificar faturamento</button>
              </form>
            <?php endif; ?>
            <?php if (empty($travadoTela)): ?>
            <form method="post" action="<?= site_url('pedidos/excluir_pedido/' . (int)$ped['id']) ?>" data-pm-confirmar="Excluir este pedido? Esta ação não desfaz. Prefira cancelar para manter o histórico.">
              <input type="hidden" name="<?= $csrfName ?>" value="<?= $csrfHash ?>" />
              <button class="pm-ped-btn pm-ped-btn-danger" type="submit">Excluir</button>
            </form>
            <?php endif; ?>
          </div>
            </div>
          </details>
        </article>
      <?php endforeach; endif; ?>
    </div>


  <?php elseif ($abaAtual === 'site'): ?>
    <?php if (!empty($erroSite)): ?><div class="pm-ped-alert pm-ped-alert-err"><?= $h($erroSite) ?></div><?php endif; ?>
    <form method="get" action="<?= site_url('pedidos/aba/site') ?>" class="pm-ped-filtros" aria-label="Filtrar pedidos do site">
      <label>Status
        <select name="site_status">
          <option value="">Todos</option>
          <?php foreach (['novo' => 'Novo', 'em_atendimento' => 'Em atendimento', 'atendido' => 'Atendido', 'arquivado' => 'Arquivado'] as $stSite => $rotSite): ?>
            <option value="<?= $h($stSite) ?>" <?= (($filtrosSite['status'] ?? '') === $stSite) ? 'selected' : '' ?>><?= $h($rotSite) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <span class="pm-ped-filtro-busca"><input type="search" name="site_busca" value="<?= $h($filtrosSite['busca'] ?? '') ?>" placeholder="Buscar nome, telefone, pedido…" aria-label="Buscar pedidos do site" /></span>
      <label class="pm-ped-check"><input type="checkbox" name="site_com_anexo" value="1" <?= !empty($filtrosSite['com_anexo']) ? 'checked' : '' ?> /> Só com anexo</label>
      <button class="pm-ped-btn" type="submit">Filtrar</button>
      <span class="pm-ped-muted"><?= (int)($pedidosSiteTotal ?? 0) ?> pedido(s) do site · <?= (int)($pedidosSiteNovos ?? 0) ?> novo(s)</span>
    </form>
    <div class="pm-ped-card" id="pm-ped-site-lista">
      <?php if (empty($pedidosSite)): ?>
        <p class="pm-ped-empty">Nenhum pedido do site aqui. Quando alguém enviar o formulário do site, ele aparece nesta aba (com foto/arquivo, se anexar).</p>
      <?php else: foreach ($pedidosSite as $ps): ?>
        <?php
          $convertidoSite = !empty($ps['pedido_id']) || !empty($ps['os_id']) || !empty($ps['venda_id']);
          $statusRotulo = ['novo' => 'Novo', 'em_atendimento' => 'Em atendimento',
              'atendido' => 'Atendido', 'arquivado' => 'Arquivado'][$ps['status'] ?? ''] ?? ($ps['status'] ?? '');
          $telDigitos = preg_replace('/\D+/', '', (string)($ps['telefone'] ?? ''));
        ?>
        <article class="pm-ped-item" data-pm-pedido-site data-site-id="<?= (int)$ps['id'] ?>">
          <details class="pm-ped-registro" <?= ($ps['status'] ?? '') === 'novo' ? 'open' : '' ?>>
            <summary class="pm-ped-resumo" aria-label="Abrir pedido do site nº <?= (int)$ps['id'] ?>">
              <span class="pm-ped-resumo-codigo"><strong>Site nº <?= (int)$ps['id'] ?></strong></span>
              <span class="pm-ped-badge pm-ped-badge-ok">Do site</span>
              <span class="pm-ped-resumo-cliente"><?= $h($ps['nome'] ?? '') ?></span>
              <?php if (!empty($ps['servico'])): ?><span><?= $h($ps['servico']) ?></span><?php endif; ?>
              <?php if (!empty($ps['anexos'])): ?><span class="pm-ped-badge"><?= count($ps['anexos']) ?> anexo(s)</span><?php endif; ?>
              <?php if (!empty($ps['created_at'])): ?><span class="pm-ped-resumo-data"><?= $h(date('d/m/Y H:i', strtotime((string)$ps['created_at']))) ?></span><?php endif; ?>
              <span class="pm-ped-badge pm-ped-badge-status"><?= $h($statusRotulo) ?></span>
              <span class="pm-ped-resumo-abrir"><span class="pm-ped-txt-abrir">Detalhes</span><span class="pm-ped-txt-fechar">Fechar</span></span>
            </summary>
            <div class="pm-ped-detalhe-completo">
              <div class="pm-ped-muted">
                <div class="pm-ped-resumo-linha">
                  <span><strong><?= $h($ps['nome'] ?? '') ?></strong></span>
                  <?php if (!empty($ps['telefone'])): ?><span><?= $h($ps['telefone']) ?><?php if (strlen($telDigitos) >= 10): ?> · <a href="https://wa.me/55<?= $h($telDigitos) ?>" target="_blank" rel="noopener">WhatsApp</a><?php endif; ?></span><?php endif; ?>
                  <?php if (!empty($ps['email'])): ?><span><?= $h($ps['email']) ?></span><?php endif; ?>
                </div>
                <?php if (!empty($ps['servico'])): ?><div>Pediu: <strong><?= $h($ps['servico']) ?></strong></div><?php endif; ?>
                <?php if (!empty($ps['mensagem'])): ?><div><?= nl2br($h($ps['mensagem'])) ?></div><?php endif; ?>
                <?php foreach (($ps['anexos'] ?? []) as $anexoSite): ?>
                  <div>Anexo: <strong><?= $h($anexoSite['nome']) ?></strong>
                    (<?= $h(number_format(((int)$anexoSite['tamanho_bytes']) / 1024, 0, ',', '.')) ?> KB<?= !empty($anexoSite['os_enviado']) ? ' · já na OS' : '' ?>)
                    <a class="pm-ped-btn pm-ped-btn-outline" href="<?= site_url('pedidos/site_anexo/' . (int)$anexoSite['id']) ?>?ver=1" target="_blank" rel="noopener">Ver</a>
                    <a class="pm-ped-btn pm-ped-btn-outline" href="<?= site_url('pedidos/site_anexo/' . (int)$anexoSite['id']) ?>">Baixar</a>
                  </div>
                <?php endforeach; ?>
                <div>
                  <?php if (!empty($ps['cliente_id'])): ?>Cliente #<?= (int)$ps['cliente_id'] ?> · <?php endif; ?>
                  <?php if (!empty($ps['produto_id'])): ?>Produto #<?= (int)$ps['produto_id'] ?> · <?php endif; ?>
                  <?php if (!empty($ps['pedido_id'])): ?><strong>Virou pedido #<?= (int)$ps['pedido_id'] ?></strong> (aba Pedidos)<?php endif; ?>
                  <?php if (!empty($ps['os_id'])): ?><strong>Virou OS #<?= (int)$ps['os_id'] ?></strong><?php endif; ?>
                  <?php if (!empty($ps['venda_id'])): ?><strong>Virou venda #<?= (int)$ps['venda_id'] ?></strong><?php endif; ?>
                  <?php if ($convertidoSite): ?> · conversão única: não vira outro.<?php endif; ?>
                </div>
              </div>
              <div class="pm-ped-actions">
                <?php if (!$convertidoSite): ?>
                  <form method="post" action="<?= site_url('pedidos/site_converter') ?>">
                    <input type="hidden" name="<?= $csrfName ?>" value="<?= $csrfHash ?>" />
                    <input type="hidden" name="id" value="<?= (int)$ps['id'] ?>" />
                    <input type="hidden" name="destino" value="pedido" />
                    <button class="pm-ped-btn pm-ped-btn-primary" type="submit">Virar pedido</button>
                  </form>
                  <form method="post" action="<?= site_url('pedidos/site_converter') ?>" data-pm-confirmar="Abrir OS a partir deste pedido do site<?= !empty($ps['anexos']) ? ' (o anexo vai junto p/ a OS)' : '' ?>?">
                    <input type="hidden" name="<?= $csrfName ?>" value="<?= $csrfHash ?>" />
                    <input type="hidden" name="id" value="<?= (int)$ps['id'] ?>" />
                    <input type="hidden" name="destino" value="os" />
                    <button class="pm-ped-btn" type="submit">Abrir OS</button>
                  </form>
                  <form method="post" action="<?= site_url('pedidos/site_converter') ?>">
                    <input type="hidden" name="<?= $csrfName ?>" value="<?= $csrfHash ?>" />
                    <input type="hidden" name="id" value="<?= (int)$ps['id'] ?>" />
                    <input type="hidden" name="destino" value="venda" />
                    <button class="pm-ped-btn pm-ped-btn-outline" type="submit">Virar venda</button>
                  </form>
                <?php elseif (!empty($ps['os_id']) && !empty($ps['anexos'])): ?>
                  <form method="post" action="<?= site_url('pedidos/site_converter') ?>">
                    <input type="hidden" name="<?= $csrfName ?>" value="<?= $csrfHash ?>" />
                    <input type="hidden" name="id" value="<?= (int)$ps['id'] ?>" />
                    <input type="hidden" name="destino" value="os" />
                    <button class="pm-ped-btn pm-ped-btn-outline" type="submit">Reenviar anexo p/ OS</button>
                  </form>
                <?php endif; ?>
                <?php if (empty($ps['produto_id'])): ?>
                <details class="pm-ped-detalhes">
                  <summary>Cadastrar produto<?= !empty($ps['anexos']) ? ' (do anexo)' : '' ?></summary>
                  <form method="post" action="<?= site_url('pedidos/site_converter') ?>" class="pm-ped-inline">
                    <input type="hidden" name="<?= $csrfName ?>" value="<?= $csrfHash ?>" />
                    <input type="hidden" name="id" value="<?= (int)$ps['id'] ?>" />
                    <input type="hidden" name="destino" value="produto" />
                    <?php $descSugerida = trim((string)($ps['servico'] ?? '')) !== '' ? (string)$ps['servico']
                        : (!empty($ps['anexos']) ? pathinfo((string)$ps['anexos'][0]['nome'], PATHINFO_FILENAME) : ''); ?>
                    <label>Descrição <input name="produto_descricao" value="<?= $h($descSugerida) ?>" maxlength="180" required /></label>
                    <label>Unidade <input name="produto_unidade" value="UN" maxlength="10" /></label>
                    <label>Preço de compra (R$) <input name="produto_preco_compra" type="number" step="0.01" min="0" value="0" /></label>
                    <label>Preço de venda (R$) <input name="produto_preco_venda" type="number" step="0.01" min="0" value="0" /></label>
                    <label>Estoque <input name="produto_estoque" type="number" step="0.01" min="0" value="0" /></label>
                    <button class="pm-ped-btn" type="submit">Cadastrar produto</button>
                    <span class="pm-ped-muted">Cadastrar o produto não fecha o pedido do site: depois ele ainda vira pedido/OS/venda (já com o produto).</span>
                  </form>
                </details>
                <?php endif; ?>
                <?php if (empty($ps['cliente_id'])): ?>
                  <form method="post" action="<?= site_url('pedidos/site_converter') ?>">
                    <input type="hidden" name="<?= $csrfName ?>" value="<?= $csrfHash ?>" />
                    <input type="hidden" name="id" value="<?= (int)$ps['id'] ?>" />
                    <input type="hidden" name="destino" value="cliente" />
                    <button class="pm-ped-btn pm-ped-btn-outline" type="submit">Cadastrar cliente</button>
                  </form>
                <?php endif; ?>
                <?php if (!$convertidoSite && ($ps['status'] ?? '') !== 'arquivado'): ?>
                  <form method="post" action="<?= site_url('pedidos/site_status') ?>">
                    <input type="hidden" name="<?= $csrfName ?>" value="<?= $csrfHash ?>" />
                    <input type="hidden" name="id" value="<?= (int)$ps['id'] ?>" />
                    <input type="hidden" name="status" value="<?= ($ps['status'] ?? '') === 'em_atendimento' ? 'atendido' : 'em_atendimento' ?>" />
                    <button class="pm-ped-btn pm-ped-btn-outline" type="submit"><?= ($ps['status'] ?? '') === 'em_atendimento' ? 'Marcar atendido' : 'Em atendimento' ?></button>
                  </form>
                  <form method="post" action="<?= site_url('pedidos/site_status') ?>" data-pm-confirmar="Arquivar este pedido do site sem converter?">
                    <input type="hidden" name="<?= $csrfName ?>" value="<?= $csrfHash ?>" />
                    <input type="hidden" name="id" value="<?= (int)$ps['id'] ?>" />
                    <input type="hidden" name="status" value="arquivado" />
                    <button class="pm-ped-btn pm-ped-btn-danger" type="submit">Arquivar</button>
                  </form>
                <?php endif; ?>
              </div>
            </div>
          </details>
        </article>
      <?php endforeach; endif; ?>
    </div>

  <?php elseif ($abaAtual === 'novo'): ?>
    <form method="post" action="<?= site_url('pedidos/salvar_pedido') ?>" class="pm-ped-card pm-ped-form" id="pm-ped-novo-form">
      <input type="hidden" name="<?= $csrfName ?>" value="<?= $csrfHash ?>" />
      <div>
        <span class="pm-ped-passo">1 · O que é?</span>
        <div class="pm-ped-tipos" role="radiogroup" aria-label="Tipo do pedido">
          <?php foreach ($tiposNovo as $k => $label): ?>
            <label class="pm-ped-tipo-card">
              <input type="radio" name="tipo" value="<?= $h($k) ?>" <?= $k === 'cliente' ? 'checked' : '' ?> />
              <span><strong><?= $h($label) ?></strong><span><?= $h($tiposDesc[$k]) ?></span></span>
            </label>
          <?php endforeach; ?>
        </div>
      </div>

      <div id="pm-ped-cliente-bloco">
        <span class="pm-ped-passo">2 · Cliente</span>
        <?php $comboCliente('pm-ped-cliente'); ?>
      </div>
      <div class="pm-ped-alert pm-ped-alert-ok" id="pm-ped-novo-feedback" role="status" hidden></div>

      <fieldset id="pm-ped-origem-bloco">
        <legend>Origem (opcional)</legend>
        <div class="pm-ped-grid">
          <label>Origem
            <select name="origem_tipo" id="pm-ped-origem-tipo">
              <option value="">Sem origem</option>
              <option value="venda">Venda</option>
              <option value="os">OS</option>
            </select>
          </label>
          <label>Número da venda/OS
            <input name="origem_id" id="pm-ped-origem-id" type="number" min="1" placeholder="Ex.: 123" disabled />
          </label>
        </div>
      </fieldset>

      <fieldset>
        <legend>Itens</legend>
        <div id="pm-ped-itens">
          <div class="pm-ped-item-row">
            <div class="pm-ped-item-produto-wrap">
              <label>Produto (busca)</label>
              <div class="pm-ped-select-acao">
                <div class="pm-ped-combo pm-ped-combo-flex" data-pm-combo="produto">
                  <input type="text" class="pm-ped-combo-input" autocomplete="off" placeholder="Digite o nome do produto…"
                         role="combobox" aria-expanded="false" aria-autocomplete="list" aria-label="Buscar produto do item" />
                  <button type="button" class="pm-ped-combo-limpar" data-pm-combo-limpar hidden aria-label="Limpar produto selecionado">×</button>
                  <ul class="pm-ped-combo-lista" role="listbox" hidden></ul>
                  <input type="hidden" name="item_produto_id[]" class="pm-ped-item-produto" value="" />
                </div>
                <button type="button" class="pm-ped-btn pm-ped-btn-outline" data-pm-abrir-modal="produto" aria-label="Cadastrar produto rápido">+ Produto</button>
              </div>
              <div class="pm-ped-selecionado" hidden></div>
            </div>
            <label>Descrição <input name="item_descricao[]" placeholder="Descrição do item" required /></label>
            <label>Qtd <input name="item_quantidade[]" type="number" step="0.01" min="0.01" value="1" /></label>
            <label>Preço (R$) <input name="item_preco[]" type="number" step="0.01" min="0" value="0" /></label>
            <button type="button" class="pm-ped-btn pm-ped-btn-outline pm-ped-item-remover" data-pm-remover-item aria-label="Remover item">Remover</button>
            <input name="item_custo[]" type="hidden" value="0" />
            <input name="item_categoria[]" type="hidden" value="produto" />
          </div>
        </div>
        <button type="button" class="pm-ped-btn pm-ped-btn-outline" id="pm-ped-add-item">+ Item</button>
        <div class="pm-ped-total" aria-live="polite">
          <span>Bruto <strong id="pm-ped-total-bruto">R$ 0,00</strong></span>
          <span id="pm-ped-total-credito-wrap" hidden>Crédito <strong id="pm-ped-total-credito">− R$ 0,00</strong></span>
          <span>Líquido <strong id="pm-ped-total-liquido">R$ 0,00</strong></span>
        </div>
      </fieldset>

      <fieldset id="pm-ped-troca-fields" hidden>
        <legend>Item devolvido (troca)</legend>
        <label>Item devolvido <input name="troca_item_devolvido" placeholder="Ex.: tela iPhone 11 com defeito" /></label>
        <div class="pm-ped-grid">
          <label>Estado do item
            <select name="troca_estado_item">
              <option value="">Não informado</option>
              <option value="novo">Novo/lacrado</option>
              <option value="usado_bom">Usado, bom estado</option>
              <option value="com_defeito">Com defeito</option>
              <option value="danificado">Danificado</option>
              <option value="incompleto">Incompleto (falta acessório)</option>
            </select>
          </label>
          <label>Serial/IMEI <input name="troca_serial_item" placeholder="Serial ou IMEI do item" /></label>
          <label>Foto do item <input type="file" accept="image/*" capture="environment" data-pm-foto-troca="troca_foto_base64" /></label>
          <input type="hidden" name="troca_foto_base64" value="" />
        </div>
        <?php $comboProduto('pm-ped-troca-produto', 'troca_produtos_id', 'Produto que volta ao estoque'); ?>
        <label class="pm-ped-check"><input type="checkbox" name="troca_retornar_estoque" value="1" checked /> Retornar ao estoque</label>
        <?php $painelOrigemTroca('novo', 'troca_venda_origem_id', 'troca_valor_pago_origem'); ?>
        <label>Crédito da troca (R$) <input name="valor_abatido" id="pm-ped-valor-abatido" type="number" step="0.01" min="0" value="0" /></label>
        <div id="pm-ped-credito-destino" hidden>
          <span class="pm-ped-passo">Destino do crédito</span>
          <label class="pm-ped-radio-card">
            <input type="radio" name="credito_destino" value="abater_conversao" checked />
            <span><strong>Abater na conversão</strong></span>
          </label>
          <label class="pm-ped-radio-card">
            <input type="radio" name="credito_destino" value="crediario" />
            <span><strong>Saldo de troca</strong> <span class="pm-ped-muted">separado do limite</span></span>
          </label>
        </div>
      </fieldset>

      <fieldset>
        <legend>Prazo e valores</legend>
        <div class="pm-ped-grid">
          <label>Prazo de entrega <input type="date" name="prazo_entrega" /></label>
          <label>Validade do orçamento <input type="date" name="validade_ate" /></label>
          <label>Desconto (R$) <input type="number" step="0.01" min="0" name="valor_desconto" value="0" /></label>
          <label>Frete (R$) <input type="number" step="0.01" min="0" name="valor_frete" value="0" /></label>
          <label>Sinal/adiantamento (R$) <input type="number" step="0.01" min="0" name="valor_sinal" value="0" /></label>
          <label>Forma do sinal <input name="sinal_forma" placeholder="Pix, dinheiro, cartão…" /></label>
          <label>Fornecedor (pedido de estoque, id) <input type="number" min="1" name="fornecedor_id" placeholder="Opcional" /></label>
          <label>Previsão de chegada (estoque) <input type="date" name="previsao_chegada" /></label>
        </div>
      </fieldset>
      <label>Observações <textarea name="observacoes" rows="2"></textarea></label>
      <label class="pm-ped-check"><input type="checkbox" name="aprovar_agora" value="1" /> <strong>Aprovar agora</strong></label>
      <button class="pm-ped-btn pm-ped-btn-primary" type="submit">Salvar</button>
    </form>

  <?php elseif ($abaAtual === 'importar'): ?>
    <div class="pm-ped-grid">
      <form method="post" action="<?= site_url('pedidos/importar_os') ?>" class="pm-ped-card pm-ped-form">
        <input type="hidden" name="<?= $csrfName ?>" value="<?= $csrfHash ?>" />
        <h3>Importar itens de uma OS</h3>
        <label>OS <select name="os_id" required>
          <?php foreach (($os ?? []) as $o): ?><option value="<?= (int)$o['id'] ?>">OS #<?= (int)$o['id'] ?> — <?= $h($o['cliente']['nome'] ?? '') ?></option><?php endforeach; ?>
        </select></label>
        <label class="pm-ped-check"><input type="checkbox" name="aprovar_agora" value="1" /> Aprovar agora</label>
        <button class="pm-ped-btn pm-ped-btn-primary" type="submit">Criar pedido da OS</button>
      </form>
      <form method="post" action="<?= site_url('pedidos/importar_venda') ?>" class="pm-ped-card pm-ped-form">
        <input type="hidden" name="<?= $csrfName ?>" value="<?= $csrfHash ?>" />
        <h3>Importar itens de uma venda</h3>
        <label>Venda <select name="venda_id" required>
          <?php foreach (($vendas ?? []) as $v): ?><option value="<?= (int)$v['id'] ?>">Venda #<?= (int)$v['id'] ?> — <?= $h($v['cliente']['nome'] ?? '') ?></option><?php endforeach; ?>
        </select></label>
        <label class="pm-ped-check"><input type="checkbox" name="aprovar_agora" value="1" /> Aprovar agora</label>
        <button class="pm-ped-btn pm-ped-btn-primary" type="submit">Criar pedido da venda</button>
      </form>
    </div>

  <?php elseif ($abaAtual === 'trocas'): ?>
    <form method="post" action="<?= site_url('pedidos/registrar_troca') ?>" class="pm-ped-card pm-ped-form" id="pm-ped-troca-form">
      <input type="hidden" name="<?= $csrfName ?>" value="<?= $csrfHash ?>" />
      <input type="hidden" name="troca_tipo" value="cliente" />
      <input type="hidden" name="uuid" value="troca-<?= bin2hex(random_bytes(12)) ?>" />
      <input type="hidden" name="origem_tipo" id="pm-ped-troca-origem-tipo" value="" />
      <input type="hidden" name="origem_id" id="pm-ped-troca-origem-id" value="" />
      <input type="hidden" name="venda_origem_id" value="" />
      <input type="hidden" name="valor_pago_origem" id="pm-ped-troca-valor-pago" value="" />
      <input type="hidden" name="itens_origem_json" id="pm-ped-troca-itens-origem" value="" />
      <h3>Troca do cliente</h3>
      <?php $comboCliente('pm-ped-troca-cliente'); ?>
      <div class="pm-ped-alert pm-ped-alert-ok" id="pm-ped-troca-feedback" role="status" hidden></div>
      <label>Valor base da troca (R$) <input name="valor_credito" id="pm-ped-troca-valor" type="number" step="0.01" min="0.01" required placeholder="0,00" /></label>
      <label>Item devolvido <input name="item_devolvido" id="pm-ped-troca-item" placeholder="Opcional" /></label>
      <div class="pm-ped-grid">
        <label>Estado do item
          <select name="estado_item">
            <option value="">Não informado</option>
            <option value="novo">Novo/lacrado</option>
            <option value="usado_bom">Usado, bom estado</option>
            <option value="com_defeito">Com defeito</option>
            <option value="danificado">Danificado</option>
            <option value="incompleto">Incompleto (falta acessório)</option>
          </select>
        </label>
        <label>Serial/IMEI <input name="serial_item" placeholder="Serial ou IMEI do item" /></label>
        <label>Foto do item <input type="file" accept="image/*" capture="environment" data-pm-foto-troca="foto_base64" /></label>
        <input type="hidden" name="foto_base64" value="" />
      </div>
      <div class="pm-ped-actions">
        <button type="button" class="pm-ped-btn pm-ped-btn-outline" id="pm-ped-abrir-origem">Sei a venda/OS</button>
        <span class="pm-ped-muted" id="pm-ped-origem-resumo" hidden></span>
      </div>
      <details class="pm-ped-detalhes">
        <summary>Estoque e observações</summary>
        <?php $comboProduto('pm-ped-troca-produto2', 'produtos_id', 'Produto que volta ao estoque'); ?>
        <label class="pm-ped-check"><input type="checkbox" name="retornar_estoque" value="1" checked /> Retornar ao estoque</label>
        <label>Observações <textarea name="observacoes" rows="2"></textarea></label>
      </details>
      <div>
        <span class="pm-ped-passo">Finalizar</span>
        <label class="pm-ped-radio-card">
          <input type="radio" name="finalizar" value="saldo" checked />
          <span><strong>Saldo de troca</strong> <span class="pm-ped-muted">uso futuro, separado do limite</span></span>
        </label>
        <label class="pm-ped-radio-card">
          <input type="radio" name="finalizar" value="converter_venda" />
          <span><strong>Converter em venda</strong></span>
        </label>
        <label class="pm-ped-radio-card">
          <input type="radio" name="finalizar" value="converter_os" />
          <span><strong>Converter em OS</strong></span>
        </label>
      </div>
      <fieldset id="pm-ped-novo-item" hidden>
        <legend>Item novo</legend>
        <label>Tipo
          <select name="novo_categoria" id="pm-ped-novo-categoria">
            <option value="produto">Produto</option>
            <option value="servico">Serviço (só OS)</option>
          </select>
        </label>
        <div id="pm-ped-novo-produto-wrap">
          <?php $comboProduto('pm-ped-novo-produto', 'novo_produtos_id', 'Produto novo'); ?>
        </div>
        <div id="pm-ped-novo-servico-wrap" hidden>
          <div>
            <label for="pm-ped-novo-servico-busca">Serviço novo</label>
            <div class="pm-ped-combo" data-pm-combo="servico">
              <input type="text" id="pm-ped-novo-servico-busca" class="pm-ped-combo-input" autocomplete="off"
                     placeholder="Digite o nome do serviço…" role="combobox" aria-expanded="false"
                     aria-controls="pm-ped-novo-servico-lista" aria-autocomplete="list" />
              <button type="button" class="pm-ped-combo-limpar" data-pm-combo-limpar hidden aria-label="Limpar serviço selecionado">×</button>
              <ul class="pm-ped-combo-lista" id="pm-ped-novo-servico-lista" role="listbox" hidden></ul>
              <input type="hidden" name="novo_servicos_id" id="pm-ped-novo-servico" value="" />
            </div>
            <div class="pm-ped-selecionado" id="pm-ped-novo-servico-selecionado" hidden></div>
          </div>
        </div>
        <input type="hidden" name="novo_descricao" id="pm-ped-novo-descricao" value="" />
        <div class="pm-ped-grid-2">
          <label>Qtd <input name="novo_quantidade" type="number" step="0.01" min="0.01" value="1" /></label>
          <label>Preço (R$) <input name="novo_preco" id="pm-ped-novo-preco" type="number" step="0.01" min="0" value="0" /></label>
        </div>
      </fieldset>
      <button class="pm-ped-btn pm-ped-btn-primary" type="submit">Finalizar troca</button>
    </form>
    <div class="pm-ped-modal-overlay" id="pm-ped-origem-modal" hidden>
      <div class="pm-ped-modal" role="dialog" aria-modal="true" aria-labelledby="pm-ped-origem-titulo">
        <h3 id="pm-ped-origem-titulo">Venda/OS de origem</h3>
        <div class="pm-ped-alert pm-ped-alert-err" id="pm-ped-origem-erro" role="alert" hidden></div>
        <div class="pm-ped-grid-2">
          <label>Tipo
            <select id="pm-ped-origem-tipo-sel">
              <option value="venda">Venda</option>
              <option value="os">OS</option>
            </select>
          </label>
          <label>Número <input id="pm-ped-origem-numero" type="number" min="1" inputmode="numeric" /></label>
        </div>
        <button type="button" class="pm-ped-btn pm-ped-btn-outline" id="pm-ped-origem-buscar">Buscar itens</button>
        <div id="pm-ped-origem-itens"></div>
        <div class="pm-ped-total" id="pm-ped-origem-total" hidden>
          <span>Selecionado <strong id="pm-ped-origem-total-valor">R$ 0,00</strong></span>
        </div>
        <div class="pm-ped-actions">
          <button type="button" class="pm-ped-btn" id="pm-ped-origem-cancelar">Cancelar</button>
          <button type="button" class="pm-ped-btn pm-ped-btn-primary" id="pm-ped-origem-usar" disabled>Usar selecionados</button>
        </div>
      </div>
    </div>
    <div class="pm-ped-card">
      <h3>Trocas</h3>
      <?php foreach (($trocas ?? []) as $t): ?>
        <div class="pm-ped-item">
          <strong>#<?= (int)$t['id'] ?> <?= $h($t['item_devolvido']) ?></strong>
          <span class="pm-ped-badge"><?= ($t['tipo'] ?? 'cliente') === 'fornecedor' ? 'fornecedor (legado — Compras)' : 'cliente' ?></span>
          <span class="pm-ped-badge"><?= $h($t['status']) ?></span>
          <?php if (!empty($t['cliente']['nome'] ?? $t['cliente_nome'] ?? '')): ?><span class="pm-ped-muted">cliente <?= $h($t['cliente']['nome'] ?? $t['cliente_nome']) ?></span>
          <?php elseif (!empty($t['clientes_id'])): ?><span class="pm-ped-muted">cliente #<?= (int)$t['clientes_id'] ?></span><?php endif; ?>
          <?php if (($t['tipo'] ?? 'cliente') === 'cliente'): ?><span class="pm-ped-badge"><?= $h($creditoDestinos[$t['credito_destino'] ?? 'abater_conversao'] ?? 'Abater na conversão') ?></span><?php endif; ?>
          <span class="pm-ped-muted">valor <?= $brl($t['valor_credito']) ?><?php if (!empty($t['destino_id'])): ?> · <?= $h(strtoupper((string)($t['destino_tipo'] ?? 'venda'))) ?> #<?= (int)$t['destino_id'] ?><?php elseif (!empty($t['origem_id']) && in_array($t['origem_tipo'] ?? '', ['venda', 'os'], true)): ?> · origem <?= $h(strtoupper((string)$t['origem_tipo'])) ?> #<?= (int)$t['origem_id'] ?><?php elseif (!empty($t['venda_origem_id'])): ?> · venda de origem #<?= (int)$t['venda_origem_id'] ?><?php endif; ?></span>
          <?php if ($t['status'] === 'disponivel' && ($t['tipo'] ?? 'cliente') === 'cliente'): ?>
            <form method="post" action="<?= site_url('pedidos/aplicar_troca') ?>" class="pm-ped-inline">
              <input type="hidden" name="<?= $csrfName ?>" value="<?= $csrfHash ?>" />
              <input type="hidden" name="troca_id" value="<?= (int)$t['id'] ?>" />
              <select name="destino_tipo"><option value="venda">Venda</option><option value="os">OS</option></select>
              <input type="number" name="destino_id" min="1" placeholder="Nº" required />
              <button class="pm-ped-btn" type="submit">Aplicar crédito</button>
            </form>
            <form method="post" action="<?= site_url('pedidos/creditar_troca') ?>" class="pm-ped-inline">
              <input type="hidden" name="<?= $csrfName ?>" value="<?= $csrfHash ?>" />
              <input type="hidden" name="troca_id" value="<?= (int)$t['id'] ?>" />
              <button class="pm-ped-btn pm-ped-btn-outline" type="submit">Saldo de troca</button>
            </form>
          <?php endif; ?>
        </div>
      <?php endforeach; ?>
    </div>

  <?php elseif ($abaAtual === 'cadastros'): ?>
    <div class="pm-ped-grid">
      <form method="post" action="<?= site_url('pedidos/cadastrar_cliente_rapido') ?>" class="pm-ped-card pm-ped-form">
        <input type="hidden" name="<?= $csrfName ?>" value="<?= $csrfHash ?>" />
        <h3>Cliente rápido</h3>
        <label>Nome completo * <input name="nome" required /></label>
        <label>Documento (CPF/CNPJ) <input name="documento" inputmode="numeric" /></label>
        <label>Telefone <input name="telefone" type="tel" /></label>
        <label>Celular / WhatsApp <input name="celular" type="tel" /></label>
        <label>E-mail <input name="email" type="email" /></label>
        <label>CEP <input name="cep" inputmode="numeric" /></label>
        <label>Endereço (rua) <input name="rua" /></label>
        <label>Número <input name="numero" /></label>
        <label>Bairro <input name="bairro" /></label>
        <label>Cidade <input name="cidade" /></label>
        <label>Estado (UF) <input name="estado" maxlength="2" /></label>
        <button class="pm-ped-btn pm-ped-btn-primary" type="submit">Cadastrar</button>
      </form>
      <form method="post" action="<?= site_url('pedidos/cadastrar_produto_rapido') ?>" class="pm-ped-card pm-ped-form">
        <input type="hidden" name="<?= $csrfName ?>" value="<?= $csrfHash ?>" />
        <h3>Produto rápido</h3>
        <label>Descrição <input name="descricao" required /></label>
        <label>Unidade <input name="unidade" value="UN" /></label>
        <label>Preço de compra <input name="preco_compra" type="number" step="0.01" min="0" required /></label>
        <label>Preço de venda <input name="preco_venda" type="number" step="0.01" min="0" required /></label>
        <label>Estoque <input name="estoque" type="number" step="0.01" min="0" value="0" /></label>
        <button class="pm-ped-btn pm-ped-btn-primary" type="submit">Cadastrar</button>
      </form>
      <form method="post" action="<?= site_url('pedidos/cadastrar_usuario_rapido') ?>" class="pm-ped-card pm-ped-form">
        <input type="hidden" name="<?= $csrfName ?>" value="<?= $csrfHash ?>" />
        <h3>Usuário rápido</h3>
        <label>Nome <input name="nome" required /></label>
        <label>E-mail <input name="email" type="email" required /></label>
        <label>Senha <input name="senha" type="password" required /></label>
        <label>CPF <input name="cpf" required /></label>
        <label>Grupo <select name="grupo_id" required>
          <?php foreach (($grupos ?? []) as $g): ?><option value="<?= (int)$g['id'] ?>"><?= $h($nomeDe($g)) ?></option><?php endforeach; ?>
        </select></label>
        <button class="pm-ped-btn pm-ped-btn-primary" type="submit">Cadastrar</button>
      </form>
    </div>
  <?php endif; ?>

    <div class="pm-ped-modal-overlay" id="pm-ped-modal" hidden
         data-url-cliente="<?= site_url('pedidos/cadastrar_cliente_rapido') ?>"
         data-url-produto="<?= site_url('pedidos/cadastrar_produto_rapido') ?>"
         data-csrf-name="<?= $h($csrfName) ?>"
         data-csrf-cookie="<?= $h((string)$this->config->item('csrf_cookie_name')) ?>">
      <div class="pm-ped-modal" role="dialog" aria-modal="true" aria-labelledby="pm-ped-modal-titulo">
        <h3 id="pm-ped-modal-titulo">Cadastro rápido</h3>
        <div class="pm-ped-alert pm-ped-alert-err" id="pm-ped-modal-erro" role="alert" hidden></div>
        <form class="pm-ped-form" id="pm-ped-modal-form-cliente" data-pm-modal-form="cliente">
          <div class="pm-ped-modal-grid">
            <label class="pm-ped-largo">Nome completo * <input name="nome" required autocomplete="name" /></label>
            <label>Documento (CPF/CNPJ) <input name="documento" inputmode="numeric" autocomplete="off" /></label>
            <label>Telefone <input name="telefone" type="tel" autocomplete="tel" /></label>
            <label>Celular / WhatsApp <input name="celular" type="tel" autocomplete="tel" /></label>
            <label>E-mail <input name="email" type="email" autocomplete="email" /></label>
            <label>CEP <input name="cep" inputmode="numeric" autocomplete="postal-code" /></label>
            <label>Cidade <input name="cidade" autocomplete="address-level2" /></label>
            <label class="pm-ped-largo">Endereço (rua) <input name="rua" autocomplete="street-address" /></label>
            <label>Número <input name="numero" /></label>
            <label>Bairro <input name="bairro" /></label>
            <label>Estado (UF) <input name="estado" maxlength="2" autocomplete="address-level1" /></label>
            <label>Complemento <input name="complemento" /></label>
            <label class="pm-ped-largo">Observações p/ o pedido <textarea name="observacoes" rows="2" placeholder="Observações p/ o pedido"></textarea></label>
          </div>
          <div class="pm-ped-actions">
            <button type="button" class="pm-ped-btn" data-pm-fechar-modal>Cancelar</button>
            <button type="submit" class="pm-ped-btn pm-ped-btn-primary">Cadastrar e selecionar</button>
          </div>
        </form>
        <form class="pm-ped-form" id="pm-ped-modal-form-produto" data-pm-modal-form="produto" hidden>
          <label>Descrição <input name="descricao" required maxlength="80" /></label>
          <label>Unidade <input name="unidade" value="UN" /></label>
          <label>Preço de compra <input name="preco_compra" type="number" step="0.01" min="0" required /></label>
          <label>Preço de venda <input name="preco_venda" type="number" step="0.01" min="0" required /></label>
          <label>Estoque <input name="estoque" type="number" step="0.01" min="0" value="0" /></label>
          <div class="pm-ped-actions">
            <button type="button" class="pm-ped-btn" data-pm-fechar-modal>Cancelar</button>
            <button type="submit" class="pm-ped-btn pm-ped-btn-primary">Cadastrar e selecionar</button>
          </div>
        </form>
      </div>
    </div>


<?php if (!empty($pmInfo)): ?>
<div class="pm-info-rodape">
  <?= !empty($pmInfo['conectado']) ? 'Integração extra via Painel Master' : 'Sem conexão com o Painel · Integração extra via Painel Master' ?>
  · Painel v<?= $h($pmInfo['painel_versao'] ?? '—') ?> · <?= 'Pedidos' ?> v<?= $h($pmInfo['modulo_versao']) ?>
  · © <?= date('Y') ?> Edgar Meireles · <a href="https://github.com/ICCodeLib/-Map-OS---Painel-Extra" target="_blank" rel="noopener">GitHub</a>
</div>
<?php endif; ?>
</div>
