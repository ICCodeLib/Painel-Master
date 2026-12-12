<?php
defined('BASEPATH') or exit('No direct script access allowed');
/**
 * Página de impressão das etiquetas (standalone, fora do layout da
 * base): folha A4 com grade ou rolo (uma etiqueta por página no
 * tamanho do modelo). Dados resolvidos pelo Painel
 * (etiquetas/gerar); código de barras/QR desenhados na base sem CDN.
 * Com modelo.layout (editor visual v2.1.0), cada elemento é
 * posicionado em % dentro da etiqueta em mm, com fonte em pt real;
 * sem layout, fluxo legado (sem código duplicado). CSS embutido com
 * nonce (CSP própria definida no controller); zero style=/JS
 * inline — posições validadas viram classes no bloco com nonce.
 */
$h = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
$dados = is_array($dados ?? null) ? $dados : [];
$modelo = is_array($dados['modelo'] ?? null) ? $dados['modelo'] : [];
$etiquetas = is_array($dados['etiquetas'] ?? null) ? $dados['etiquetas'] : [];
$codigos = is_array($codigos ?? null) ? $codigos : [];
$formato = ($formato ?? 'folha') === 'rolo' ? 'rolo' : 'folha';
$largura = max(20, min(210, (float)($modelo['largura_mm'] ?? 60)));
$altura = max(10, min(297, (float)($modelo['altura_mm'] ?? 40)));
$tamanhoFonte = max(6, min(72, (float)($modelo['fonte_tamanho_pt'] ?? 11)));
$fontes = [
    'sistema' => "Rubik,-apple-system,system-ui,'Segoe UI',Helvetica,Arial,sans-serif",
    'arial' => 'Arial,Helvetica,sans-serif',
    'verdana' => 'Verdana,Geneva,sans-serif',
    'georgia' => 'Georgia,serif',
    'mono' => "'Courier New',monospace",
];
$fonte = $fontes[$modelo['fonte'] ?? 'sistema'] ?? $fontes['sistema'];
$codigoTipo = (string)($modelo['codigo_tipo'] ?? 'barras');
$mostrarTexto = !isset($modelo['mostrar_codigo_texto']) || !empty($modelo['mostrar_codigo_texto']);
// Layout do editor visual: elementos em % (x/y/largura/altura),
// alinhamento, fonte_pt e negrito. Aceita objeto ou JSON (defensivo).
$layoutBruto = $modelo['layout'] ?? null;
if (is_string($layoutBruto) && $layoutBruto !== '') {
    $layoutBruto = json_decode($layoutBruto, true);
}
$layoutElementos = [];
if (is_array($layoutBruto) && is_array($layoutBruto['elementos'] ?? null)) {
    foreach ($layoutBruto['elementos'] as $el) {
        if (!is_array($el) || !in_array($el['tipo'] ?? '', ['campo', 'codigo', 'imagem', 'texto'], true)) continue;
        $largEl = max(1, min(100, (float)($el['largura'] ?? 40)));
        $altEl = max(1, min(100, (float)($el['altura'] ?? 14)));
        $srcEl = trim((string)($el['src'] ?? ''));
        if (($el['tipo'] ?? '') === 'imagem'
            && !preg_match('#^(https://[^\s]+|data:image/(png|jpeg|jpg|webp|gif);base64,[A-Za-z0-9+/=]+)$#', $srcEl)) {
            continue;
        }
        $layoutElementos[] = [
            'tipo' => (string)$el['tipo'],
            'campo' => (string)($el['campo'] ?? ''),
            'texto' => (string)($el['texto'] ?? ''),
            'src' => $srcEl,
            'x' => max(0, min(100 - $largEl, (float)($el['x'] ?? 0))),
            'y' => max(0, min(100 - $altEl, (float)($el['y'] ?? 0))),
            'largura' => $largEl,
            'altura' => $altEl,
            'alinhamento' => in_array($el['alinhamento'] ?? '', ['left', 'center', 'right'], true)
                ? (string)$el['alinhamento'] : 'left',
            'fonte_pt' => max(5, min(72, (float)($el['fonte_pt'] ?? $tamanhoFonte))),
            'negrito' => !empty($el['negrito']),
            'ordem' => (float)($el['ordem'] ?? 0),
        ];
    }
    usort($layoutElementos, fn($a, $b) => $a['ordem'] <=> $b['ordem']);
}
$temLayout = $layoutElementos !== [];
$temElementoCodigo = false;
foreach ($layoutElementos as $el) {
    if ($el['tipo'] === 'codigo') $temElementoCodigo = true;
}
if ($temElementoCodigo && $codigoTipo === 'nenhum') $codigoTipo = 'barras';
$pmJsFile = APPPATH . '../assets/js/pm_etiquetas_contexto.js';
$pmJsV = is_file($pmJsFile) ? (string)filemtime($pmJsFile) : '1';
$total = (int)($dados['total'] ?? 0);
// Impressora padrão da situação (Gerenciador): colunas (80 mm: 2/3) e
// offset X/Y entram na folha e na página do rolo — prévia fiel.
$impPadrao = is_array($dados['impressora_padrao'] ?? null) ? $dados['impressora_padrao'] : [];
$colunas = max(1, min(3, (int)($impPadrao['colunas'] ?? 1)));
$offsetX = max(-20, min(20, (float)($impPadrao['offset_x_mm'] ?? 0)));
$offsetY = max(-20, min(20, (float)($impPadrao['offset_y_mm'] ?? 0)));
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Etiquetas — <?= $h($dados['situacao_rotulo'] ?? 'Imprimir') ?></title>
<style nonce="<?= $h($nonce ?? '') ?>">
  * { box-sizing: border-box; }
  body { margin: 0; font-family: Rubik,-apple-system,system-ui,'Segoe UI',Helvetica,Arial,sans-serif;
    background: #eceaf2; color: #1f1633; }
  .pm-etq-barra { position: sticky; top: 0; z-index: 10; display: flex; flex-wrap: wrap;
    gap: 10px; align-items: center; padding: 12px 16px; background: #fff;
    border-bottom: 1px solid var(--mapos-border,#e5e7eb); }
  .pm-etq-barra h1 { font-size: 18px; margin: 0; }
  .pm-etq-barra .pm-etq-info { color: #5b5470; font-size: 14px; }
  .pm-etq-btn { display: inline-flex; align-items: center; gap: 8px; padding: 10px 16px;
    border: 1px solid var(--mapos-border,#e5e7eb); border-radius: 12px; background: #fff;
    color: #1f1633; font: inherit; font-size: 14px; font-weight: 600; cursor: pointer;
    text-decoration: none; }
  .pm-etq-btn-primary { background: var(--mapos-primary,#F37338); font-weight: 800; }
  .pm-etq-alerta { margin: 16px; padding: 13px 15px; border-radius: 12px; font-weight: 600; }
  .pm-etq-alerta-erro { background: #f8d2d2; color: #b31818; }
  .pm-etq-alerta-aviso { background: #f6e3bf; color: #8a5207; }
  .pm-etq-folha { display: flex; flex-wrap: wrap; gap: 3mm; padding: 8mm;
    justify-content: flex-start; align-content: flex-start;
    transform: translate(<?= $h($offsetX) ?>mm, <?= $h($offsetY) ?>mm); }
  .pm-etq-etiqueta { width: <?= $h($largura) ?>mm; height: <?= $h($altura) ?>mm;
    background: #fff; color: #000; border: 1px dashed #b9b3c9; border-radius: 2mm;
    padding: 2mm; overflow: hidden; display: flex; flex-direction: column;
    font-family: <?= $fonte ?>; font-size: <?= $h($tamanhoFonte) ?>pt; line-height: 1.25; }
  .pm-etq-campo { overflow-wrap: anywhere; }
  .pm-etq-campo-empresa { font-size: .8em; text-transform: uppercase; letter-spacing: .04em; }
  .pm-etq-campo-produto_nome, .pm-etq-campo-cliente_nome { font-weight: 700; }
  .pm-etq-campo-preco { font-size: 1.7em; font-weight: 800; line-height: 1.1; }
  .pm-etq-campo-os_numero, .pm-etq-campo-pedido_numero, .pm-etq-campo-lote_numero, .pm-etq-campo-troca_numero { font-size: 1.4em; font-weight: 800; }
  .pm-etq-campo-equipamento { font-weight: 700; }
  .pm-etq-campo-codigo { font-size: .85em; }
  .pm-etq-codigos { margin-top: auto; display: flex; align-items: flex-end; gap: 2mm; }
  .pm-etq-barras { flex: 1 1 auto; min-width: 0; text-align: center; }
  .pm-etq-barras svg { width: 100%; height: <?= $h(max(6, $altura * 0.28)) ?>mm; display: block; }
  .pm-etq-barras .pm-etq-codigo-texto { font-size: .8em; letter-spacing: .08em; }
  .pm-etq-qr { flex: 0 0 auto; text-align: center; }
  .pm-etq-qr img { width: <?= $h(max(10, min($altura * 0.45, $largura * 0.4))) ?>mm;
    height: <?= $h(max(10, min($altura * 0.45, $largura * 0.4))) ?>mm; display: block; }
  .pm-etq-qr .pm-etq-codigo-texto { font-size: .75em; }
  .pm-etq-etiqueta-layout { position: relative; padding: 0; display: block; }
  .pm-etq-el { position: absolute; overflow: hidden; overflow-wrap: anywhere;
    line-height: 1.15; box-sizing: border-box; }
  .pm-etq-el-imagem img { display: block; width: 100%; height: 100%; object-fit: contain; }
  .pm-etq-el-codigo { display: flex; align-items: stretch; gap: 2%; }
  .pm-etq-el-codigo .pm-etq-cod-parte { flex: 1 1 auto; min-width: 0; display: flex;
    flex-direction: column; align-items: center; }
  .pm-etq-el-codigo .pm-etq-cod-qr { flex: 0 1 auto; }
  .pm-etq-el-codigo svg { width: 100%; flex: 1 1 auto; min-height: 0; display: block; }
  .pm-etq-el-codigo img { flex: 1 1 auto; min-height: 0; max-width: 100%;
    object-fit: contain; display: block; }
  .pm-etq-el-codigo .pm-etq-codigo-texto { flex: 0 0 auto; white-space: nowrap;
    overflow: hidden; max-width: 100%; letter-spacing: .06em; }
<?php foreach ($layoutElementos as $idxEl => $el): ?>
  .pm-etq-el-<?= $idxEl ?> { left: <?= $h($el['x']) ?>%; top: <?= $h($el['y']) ?>%;
    width: <?= $h($el['largura']) ?>%; height: <?= $h($el['altura']) ?>%;
    text-align: <?= $h($el['alinhamento']) ?>; font-size: <?= $h($el['fonte_pt']) ?>pt;
    font-weight: <?= $el['negrito'] ? '800' : '400' ?>; z-index: <?= $idxEl + 1 ?>; }
<?php endforeach; ?>
  @media print {
    body { background: #fff; }
    .pm-etq-barra, .pm-etq-alerta { display: none !important; }
    .pm-etq-folha { padding: 0; gap: 2mm; }
    .pm-etq-etiqueta { border: 1px solid transparent; page-break-inside: avoid; }
    <?php if ($formato === 'rolo' && $colunas > 1): ?>
    @page { size: <?= $h($largura * $colunas) ?>mm <?= $h($altura) ?>mm; margin: 0; }
    .pm-etq-folha { display: grid; grid-template-columns: repeat(<?= $h($colunas) ?>, <?= $h($largura) ?>mm); gap: 0; }
    .pm-etq-etiqueta { border: 0; border-radius: 0; page-break-inside: avoid; }
    <?php elseif ($formato === 'rolo'): ?>
    @page { size: <?= $h($largura) ?>mm <?= $h($altura) ?>mm; margin: 0; }
    .pm-etq-folha { display: block; }
    .pm-etq-etiqueta { border: 0; border-radius: 0; page-break-after: always; }
    .pm-etq-etiqueta:last-child { page-break-after: auto; }
    <?php else: ?>
    @page { size: A4; margin: 8mm; }
    <?php endif; ?>
  }
</style>
</head>
<body>
<div class="pm-etq-barra">
  <h1>Etiquetas — <?= $h($dados['situacao_rotulo'] ?? '') ?></h1>
  <span class="pm-etq-info">
    <?= $h($modelo['nome'] ?? '') ?> · <?= $h($largura) ?>×<?= $h($altura) ?> mm ·
    <?= $total ?> etiqueta(s) · <?= $formato === 'rolo' ? 'rolo' : 'folha A4' ?>
    <?php if (!empty($impressora['nome'])): ?>
      · impressora: <strong><?= $h($impressora['nome']) ?></strong>
    <?php endif; ?>
  </span>
  <button type="button" class="pm-etq-btn pm-etq-btn-primary" id="pm-etq-imprimir">Imprimir</button>
  <button type="button" class="pm-etq-btn" id="pm-etq-fechar">Fechar</button>
</div>

<?php if (!empty($erroPainel)): ?>
  <div class="pm-etq-alerta pm-etq-alerta-erro"><?= $h($erroPainel) ?></div>
<?php endif; ?>
<?php foreach ((array)($dados['avisos'] ?? []) as $aviso): ?>
  <div class="pm-etq-alerta pm-etq-alerta-aviso"><?= $h($aviso) ?></div>
<?php endforeach; ?>

<div class="pm-etq-folha">
<?php foreach ($etiquetas as $et): ?>
  <?php $codigo = is_array($et['codigo'] ?? null) ? $et['codigo'] : []; ?>
  <?php
    $valoresCampo = [];
    foreach ((array)($et['campos'] ?? []) as $campo) {
        $chaveCampo = (string)($campo['chave'] ?? '');
        if ($chaveCampo !== '' && !isset($valoresCampo[$chaveCampo])) {
            $valoresCampo[$chaveCampo] = (string)($campo['valor'] ?? '');
        }
    }
    if (!isset($valoresCampo['texto_livre']) && trim((string)($modelo['texto_livre'] ?? '')) !== '') {
        $valoresCampo['texto_livre'] = (string)$modelo['texto_livre'];
    }
    // Legado sem código duplicado: campo "codigo" já mostra o número,
    // então o texto embaixo das barras/QR não repete.
    $mostrarTextoCodigo = $mostrarTexto && !isset($valoresCampo['codigo']);
  ?>
  <?php for ($i = 0, $qtd = max(1, (int)($et['quantidade'] ?? 1)); $i < $qtd; $i++): ?>
  <?php if ($temLayout): ?>
  <div class="pm-etq-etiqueta pm-etq-etiqueta-layout">
    <?php foreach ($layoutElementos as $idxEl => $el): ?>
      <?php if ($el['tipo'] === 'campo'): ?>
        <?php $valorEl = $valoresCampo[$el['campo']] ?? ''; ?>
        <?php if (trim($valorEl) !== ''): ?>
        <div class="pm-etq-el pm-etq-el-<?= $idxEl ?> pm-etq-campo-<?= $h($el['campo']) ?>"><?= $h($valorEl) ?></div>
        <?php endif; ?>
      <?php elseif ($el['tipo'] === 'texto'): ?>
        <?php if (trim($el['texto']) !== ''): ?>
        <div class="pm-etq-el pm-etq-el-<?= $idxEl ?>"><?= $h($el['texto']) ?></div>
        <?php endif; ?>
      <?php elseif ($el['tipo'] === 'imagem'): ?>
        <div class="pm-etq-el pm-etq-el-<?= $idxEl ?> pm-etq-el-imagem"><img src="<?= $h($el['src']) ?>" alt=""></div>
      <?php elseif ($el['tipo'] === 'codigo' && (!empty($codigo['valor']) || !empty($codigo['qr']))): ?>
        <div class="pm-etq-el pm-etq-el-<?= $idxEl ?> pm-etq-el-codigo">
          <?php if (($codigoTipo === 'barras' || $codigoTipo === 'ambos') && !empty($codigo['valor'])): ?>
            <?php $svg = $codigos['barras|' . ($codigo['formato'] ?? 'code128') . '|' . $codigo['valor']] ?? null; ?>
            <div class="pm-etq-cod-parte">
              <?php if ($svg): ?><?= $svg ?><?php endif; ?>
              <?php if ($mostrarTextoCodigo || !$svg): ?>
                <div class="pm-etq-codigo-texto"><?= $h($codigo['texto'] ?? $codigo['valor']) ?></div>
              <?php endif; ?>
            </div>
          <?php endif; ?>
          <?php if (($codigoTipo === 'qr' || $codigoTipo === 'ambos') && !empty($codigo['qr'])): ?>
            <?php $qr = $codigos['qr|' . $codigo['qr']] ?? null; ?>
            <div class="pm-etq-cod-parte pm-etq-cod-qr">
              <?php if ($qr): ?><img src="<?= $h($qr) ?>" alt="QR Code"><?php endif; ?>
              <?php if (($codigoTipo === 'qr' && $mostrarTextoCodigo) || !$qr): ?>
                <div class="pm-etq-codigo-texto"><?= $h($codigo['texto'] ?? $codigo['qr']) ?></div>
              <?php endif; ?>
            </div>
          <?php endif; ?>
        </div>
      <?php endif; ?>
    <?php endforeach; ?>
  </div>
  <?php else: ?>
  <div class="pm-etq-etiqueta">
    <?php $camposVistos = []; ?>
    <?php foreach ((array)($et['campos'] ?? []) as $campo): ?>
      <?php $chaveCampo = (string)($campo['chave'] ?? ''); ?>
      <?php if ($chaveCampo === '' || isset($camposVistos[$chaveCampo])
          || trim((string)($campo['valor'] ?? '')) === '') continue; ?>
      <?php $camposVistos[$chaveCampo] = true; ?>
      <div class="pm-etq-campo pm-etq-campo-<?= $h($chaveCampo) ?>"><?= $h($campo['valor'] ?? '') ?></div>
    <?php endforeach; ?>
    <?php if ($codigoTipo !== 'nenhum' && (!empty($codigo['valor']) || !empty($codigo['qr']))): ?>
    <div class="pm-etq-codigos">
      <?php if (($codigoTipo === 'barras' || $codigoTipo === 'ambos') && !empty($codigo['valor'])): ?>
        <?php $svg = $codigos['barras|' . ($codigo['formato'] ?? 'code128') . '|' . $codigo['valor']] ?? null; ?>
        <div class="pm-etq-barras">
          <?php if ($svg): ?><?= $svg ?><?php endif; ?>
          <?php if ($mostrarTextoCodigo || !$svg): ?>
            <div class="pm-etq-codigo-texto"><?= $h($codigo['texto'] ?? $codigo['valor']) ?></div>
          <?php endif; ?>
        </div>
      <?php endif; ?>
      <?php if (($codigoTipo === 'qr' || $codigoTipo === 'ambos') && !empty($codigo['qr'])): ?>
        <?php $qr = $codigos['qr|' . $codigo['qr']] ?? null; ?>
        <div class="pm-etq-qr">
          <?php if ($qr): ?><img src="<?= $h($qr) ?>" alt="QR Code"><?php endif; ?>
          <?php if (($codigoTipo === 'qr' && $mostrarTextoCodigo) || !$qr): ?>
            <div class="pm-etq-codigo-texto"><?= $h($codigo['texto'] ?? $codigo['qr']) ?></div>
          <?php endif; ?>
        </div>
      <?php endif; ?>
    </div>
    <?php endif; ?>
  </div>
  <?php endif; ?>
  <?php endfor; ?>
<?php endforeach; ?>
</div>
<script defer src="<?= site_url('etiquetas/asset_js_contexto') ?>?v=<?= $h($pmJsV) ?>"></script>
<script defer src="<?= base_url('assets/js/pm_etiquetas_contexto.js') ?>?v=<?= $h($pmJsV) ?>"></script>
</body>
</html>
