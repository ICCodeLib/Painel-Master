<?php
defined('BASEPATH') or exit('No direct script access allowed');
/**
 * Folha do pedido no padrão de documentos da base (imprimir.css:
 * doc-folha / doc-cabecalho / doc-titulo / doc-subtitulo / doc-dados /
 * doc-tabela), igual a imprimirVenda/imprimirOs nativos.
 * Dados só pelo Painel (pedidos/imprimir; reserva pedidos/listar).
 * Sem dado da empresa, avisa na tela (não sai no papel) e não inventa.
 */
$h = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
$brl = fn($v) => 'R$ ' . number_format((float)$v, 2, ',', '.');
$ped = $pedido ?? null;
$emp = is_array($empresa ?? null) ? $empresa : [];
$cli = is_array($cliente ?? null) ? $cliente : (is_array($ped['cliente'] ?? null) ? $ped['cliente'] : []);
$tipos = ['cliente' => 'Pedido do cliente', 'troca_cliente' => 'Troca do cliente',
          'estoque' => 'Pedido de estoque', 'troca_fornecedor' => 'Troca com fornecedor (legado)'];
$creditoDestinos = ['abater_conversao' => 'Abater na conversão', 'crediario' => 'Crediário do cliente'];
$empNome = $emp['nome'] ?? $emp['razao_social'] ?? $emp['nome_fantasia'] ?? '';
$empDoc = $emp['cnpj'] ?? $emp['documento'] ?? $emp['cpf_cnpj'] ?? '';
$empEnd = trim(implode(', ', array_filter([
    $emp['rua'] ?? $emp['endereco'] ?? '', $emp['numero'] ?? '', $emp['bairro'] ?? '',
    trim(($emp['cidade'] ?? '') . (($emp['uf'] ?? $emp['estado'] ?? '') !== '' ? ' - ' . ($emp['uf'] ?? $emp['estado']) : '')),
    ($emp['cep'] ?? '') !== '' ? 'CEP ' . $emp['cep'] : '',
])));
$cliNome = $cli['nome'] ?? $cli['nomeCliente'] ?? ($ped['cliente_nome'] ?? '');
$cliDoc = $cli['documento'] ?? $cli['cpf_cnpj'] ?? '';
$cliContato = trim(implode(' · ', array_filter([$cli['telefone'] ?? '', $cli['celular'] ?? '', $cli['email'] ?? ''])));
$cliEnd = trim(implode(', ', array_filter([
    $cli['rua'] ?? $cli['endereco'] ?? '', $cli['numero'] ?? '', $cli['bairro'] ?? '',
    trim(($cli['cidade'] ?? '') . (($cli['estado'] ?? $cli['uf'] ?? '') !== '' ? ' - ' . ($cli['estado'] ?? $cli['uf']) : '')),
    ($cli['cep'] ?? '') !== '' ? 'CEP ' . $cli['cep'] : '',
])));
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Pedido <?= $h($ped['codigo'] ?? ('#' . (int)($ped['id'] ?? 0))) ?><?= $cliNome !== '' ? ' - ' . $h($cliNome) : '' ?></title>
  <link rel="stylesheet" href="<?= base_url('assets/dist/imprimir.css') ?>" />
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
</style>
  <script defer src="<?= site_url('pedidos/asset_js') ?>?v=3.2.28"></script>
<script defer src="<?= base_url('assets/js/pm_pedidos.js') ?>?v=3.2.28"></script>
</head>
<body>
<div class="doc-folha" id="pm-pedidos-imprimir">
  <div class="pm-ped-js-alerta" id="pm-ped-js-alerta">⚠ JavaScript do módulo não carregou. No Painel Master, importe Pedidos v3.2.8, aplique nas bases marcadas e recarregue (Ctrl+F5).</div>
  <div class="pm-imp-acoes">
    <button type="button" class="pm-imp-btn" data-pm-imprimir>Imprimir</button>
    <a class="pm-imp-btn pm-imp-btn-voltar" href="<?= site_url('pedidos') ?>">Voltar aos pedidos</a>
  </div>
  <?php if (!empty($avisoImprimir)): ?><div class="pm-imp-aviso" role="alert"><?= $h($avisoImprimir) ?></div><?php endif; ?>

  <?php if (!$ped): ?>
    <div class="doc-titulo">PEDIDO NÃO ENCONTRADO</div>
    <p>Confira o número e tente de novo pela lista de pedidos.</p>
  <?php else: ?>
  <header class="doc-cabecalho">
    <?php if (!empty($emp['url_logo'] ?? $emp['logo'] ?? '')): ?>
      <div><img class="pm-imp-logo" src="<?= $h($emp['url_logo'] ?? $emp['logo']) ?>" alt="" /></div>
    <?php endif; ?>
    <div>
      <?php if ($empNome !== ''): ?><span><b><?= $h($empNome) ?></b></span><br /><?php endif; ?>
      <?php if ($empDoc !== '' && $empDoc !== '00.000.000/0000-00'): ?><span>CNPJ: <?= $h($empDoc) ?></span><br /><?php endif; ?>
      <?php if ($empEnd !== ''): ?><span><?= $h($empEnd) ?></span><?php endif; ?>
    </div>
    <div>
      <?php if (!empty($emp['telefone'])): ?><span><b>Tel: <?= $h($emp['telefone']) ?></b></span><br /><?php endif; ?>
      <?php if (!empty($emp['email'])): ?><span><b><?= $h($emp['email']) ?></b></span><br /><?php endif; ?>
      <?php if (!empty($usuario['usuario_nome'])): ?><span>Atendente: <b><?= $h($usuario['usuario_nome']) ?></b></span><?php endif; ?>
    </div>
  </header>

  <section>
    <div class="doc-titulo">
      <?= $h(mb_strtoupper($tipos[$ped['tipo']] ?? 'Pedido')) ?> <?= $h($ped['codigo'] ?? ('#' . (int)$ped['id'])) ?>
      <span>Emissão: <?= date('d/m/Y') ?></span>
    </div>

    <?php if (!empty($qrTexto)): ?>
    <div class="pm-imp-qr">
      <?php if (!empty($qrPng)): ?><img src="<?= $h($qrPng) ?>" alt="QR do pedido" /><?php endif; ?>
      <span>Leia o QR na busca do sistema para abrir este pedido, ou no PDV para importar como venda.<br /><code><?= $h($qrTexto) ?></code></span>
    </div>
    <?php endif; ?>

    <table class="doc-tabela">
      <thead><tr><th>STATUS</th><th>DATA</th><th>ORIGEM</th><th>DESTINO</th></tr></thead>
      <tbody><tr>
        <td><?= $h($ped['status'] ?? '') ?></td>
        <td><?= !empty($ped['created_at']) ? $h(date('d/m/Y H:i', strtotime((string)$ped['created_at']))) : '—' ?></td>
        <td><?= (!empty($ped['origem_tipo']) && !empty($ped['origem_id'])) ? $h(strtoupper((string)$ped['origem_tipo']) . ' #' . (int)$ped['origem_id']) : '—' ?></td>
        <td><?= (!empty($ped['destino_tipo']) && !empty($ped['destino_id'])) ? $h(strtoupper((string)$ped['destino_tipo']) . ' #' . (int)$ped['destino_id']) : '—' ?></td>
      </tr></tbody>
    </table>

    <?php if ($cliNome !== '' || !empty($ped['clientes_id'])): ?>
      <div class="doc-subtitulo">DADOS DO CLIENTE</div>
      <div class="doc-dados">
        <div>
          <span><b><?= $h($cliNome !== '' ? $cliNome : ('Cliente #' . (int)$ped['clientes_id'])) ?></b></span><br />
          <?php if ($cliDoc !== ''): ?><span>CPF/CNPJ: <?= $h($cliDoc) ?></span><br /><?php endif; ?>
          <?php if ($cliContato !== ''): ?><span><?= $h($cliContato) ?></span><?php endif; ?>
        </div>
        <div><?php if ($cliEnd !== ''): ?><span><?= $h($cliEnd) ?></span><?php endif; ?></div>
      </div>
    <?php endif; ?>

    <?php if (!empty($ped['troca']['item_devolvido'] ?? $ped['item_devolvido'] ?? '')): ?>
      <div class="doc-subtitulo">ITEM DEVOLVIDO (TROCA)</div>
      <div class="doc-dados"><div><?= $h($ped['troca']['item_devolvido'] ?? $ped['item_devolvido']) ?></div></div>
    <?php endif; ?>

    <div class="doc-subtitulo">ITENS</div>
    <table class="doc-tabela">
      <thead><tr><th>ITEM</th><th>QTD</th><th>UNITÁRIO</th><th>SUBTOTAL</th></tr></thead>
      <tbody>
      <?php foreach (($ped['itens'] ?? []) as $it): ?>
        <tr>
          <td><?= $h($it['descricao'] ?? 'Item') ?></td>
          <td><?= $h(rtrim(rtrim(number_format((float)($it['quantidade'] ?? 1), 2, ',', '.'), '0'), ',')) ?></td>
          <td><?= $brl($it['preco_unitario'] ?? 0) ?></td>
          <td><?= $brl($it['subtotal'] ?? ((float)($it['quantidade'] ?? 1) * (float)($it['preco_unitario'] ?? 0))) ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>

    <table class="doc-tabela">
      <thead><tr><th colspan="2">RESUMO DOS VALORES</th></tr></thead>
      <tbody>
        <tr><td>Valor bruto</td><td><?= $brl($ped['valor_bruto'] ?? 0) ?></td></tr>
        <?php if ((float)($ped['valor_abatido'] ?? 0) > 0): ?>
          <tr><td>Crédito da troca (<?= $h($creditoDestinos[$ped['credito_destino'] ?? 'abater_conversao'] ?? 'Abater na conversão') ?>)</td>
              <td>− <?= $brl($ped['valor_abatido']) ?></td></tr>
        <?php endif; ?>
        <tr><td><b>Total líquido</b></td><td><b><?= $brl($ped['valor_liquido'] ?? 0) ?></b></td></tr>
      </tbody>
    </table>

    <?php if (!empty($ped['observacoes'])): ?>
      <div class="doc-subtitulo">OBSERVAÇÕES</div>
      <div class="doc-dados"><div><?= nl2br($h($ped['observacoes'])) ?></div></div>
    <?php endif; ?>
  </section>
  <?php endif; ?>

  <footer class="pm-imp-rodape">
    Integração extra via Painel Master · Painel v<?= $h($pmInfo['painel_versao'] ?? '—') ?> · Pedidos v<?= $h($pmInfo['modulo_versao'] ?? '') ?>
    · © <?= date('Y') ?> Edgar Meireles
  </footer>
</div>
</body>
</html>
