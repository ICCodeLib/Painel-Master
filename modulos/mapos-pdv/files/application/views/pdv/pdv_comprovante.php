<?php
defined('BASEPATH') or exit('No direct script access allowed');
/**
 * Comprovante imprimível do PDV (layout editável na Retaguarda e na
 * central, v1.6.6 — docs/COMPROVANTE.md; papel 58/80mm).
 *
 * É uma seção de impressão: fica oculta na tela e o CSS @media print
 * (pm_pdv.css) mostra SÓ este cupom no papel. Quem monta o conteúdo é
 * o JS (assets/js/pm_pdv.js, função montarComprovante) a partir da
 * venda finalizada ou de uma venda do turno (reimpressão) — sem nova
 * chamada ao Painel. Impressora = impressão do navegador (sem driver
 * ESC/POS nesta versão).
 *
 * Estrutura montada pelo JS (htmlComprovante, mesmo renderizador da
 * prévia ao vivo da Retaguarda), conforme o layout salvo:
 *   logo/empresa/documento/endereço/telefone · cabeçalho livre ·
 *   título · data/hora · nº venda/OS · cliente · operador · caixa/
 *   terminal · itens (código, qtd × preço, desconto, subtotal) ·
 *   desconto no total · total · pagamentos · recebido/troco ·
 *   QR PMOS1/PMVENDA1 e/ou chave Pix (se ligados) · rodapé livre ·
 *   2ª via opcional. Texto livre sempre escapado.
 */
?>
<div id="pm-pdv-comprovante" aria-hidden="true"></div>
