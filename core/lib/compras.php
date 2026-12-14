<?php
declare(strict_types=1);

/**
 * PAINEL Master — domínio: compras
 * Compras (NF-e/XML, comprovantes, API) — inclui o parser nfe*.
 *
 * Extraído do lib.php monolítico na geração 1.6.25m, sem mudança de
 * comportamento (blocos movidos inteiros; ver
 * docs/INVENTARIO-LIB-1.6.25M.md). Carregado pelo lib.php via
 * require_once — não acessar diretamente nem incluir por fora.
 * Licença: MIT
 */


/** Só os dígitos de um documento/chave. */
function nfeDigitos(string $v): string { return preg_replace('/\D+/', '', $v) ?? ''; }

/**
 * Valida a chave de acesso da NF-e (44 dígitos, DV módulo 11) e extrai
 * UF, AAMM, CNPJ do emitente, modelo, série e número.
 * Retorna ['ok'=>true, ...dados] ou ['ok'=>false,'erro'=>mensagem].
 */
function nfeChaveParse(string $chave): array {
    $c = nfeDigitos($chave);
    if (strlen($c) !== 44) return ['ok' => false, 'erro' => 'Chave de acesso deve ter 44 dígitos (recebidos ' . strlen($c) . ').'];
    $soma = 0; $peso = 2;
    for ($i = 42; $i >= 0; $i--) { $soma += (int)$c[$i] * $peso; $peso = $peso === 9 ? 2 : $peso + 1; }
    $dv = 11 - ($soma % 11); if ($dv >= 10) $dv = 0;
    if ($dv !== (int)$c[43]) return ['ok' => false, 'erro' => 'Chave de acesso inválida: dígito verificador não confere. Confira os 44 dígitos.'];
    $ufs = ['11'=>'RO','12'=>'AC','13'=>'AM','14'=>'RR','15'=>'PA','16'=>'AP','17'=>'TO','21'=>'MA','22'=>'PI','23'=>'CE',
            '24'=>'RN','25'=>'PB','26'=>'PE','27'=>'AL','28'=>'SE','29'=>'BA','31'=>'MG','32'=>'ES','33'=>'RJ','35'=>'SP',
            '41'=>'PR','42'=>'SC','43'=>'RS','50'=>'MS','51'=>'MT','52'=>'GO','53'=>'DF'];
    $cuf = substr($c, 0, 2);
    return ['ok' => true, 'chave' => $c, 'cuf' => $cuf, 'uf' => $ufs[$cuf] ?? '',
            'ano_mes' => '20' . substr($c, 2, 2) . '-' . substr($c, 4, 2),
            'cnpj_emitente' => substr($c, 6, 14), 'modelo' => substr($c, 20, 2),
            'serie' => (string)(int)substr($c, 22, 3), 'numero' => (string)(int)substr($c, 25, 9),
            'tipo_emissao' => substr($c, 34, 1)];
}

/** Filhos diretos de um nó DOM pelo nome local (ignora namespace). */
function nfeFilhos(?DOMNode $no, string $nome): array {
    $out = [];
    if ($no) foreach ($no->childNodes as $f) if ($f->nodeType === XML_ELEMENT_NODE && $f->localName === $nome) $out[] = $f;
    return $out;
}
function nfeFilho(?DOMNode $no, string $nome): ?DOMNode { return nfeFilhos($no, $nome)[0] ?? null; }
function nfeTexto(?DOMNode $no, string $nome): string {
    $f = nfeFilho($no, $nome);
    return $f ? trim($f->textContent) : '';
}

/**
 * Lê o XML da NF-e (nfeProc ou NFe) com XXE desligado: sem entidades
 * externas (LIBXML_NONET, sem LIBXML_NOENT/DTDLOAD) e DOCTYPE com
 * ENTITY é recusado. Retorna ['ok'=>true,'nota'=>...,'fornecedor'=>...,
 * 'itens'=>[...]] ou ['ok'=>false,'erro'=>...].
 */
function nfeParseXml(string $xml): array {
    if (strlen($xml) > 2097152) return ['ok' => false, 'erro' => 'XML maior que 2 MB: recusado.'];
    if (trim($xml) === '') return ['ok' => false, 'erro' => 'XML vazio.'];
    if (preg_match('/<!DOCTYPE[^>]*(\[|ENTITY)/is', $xml)) {
        return ['ok' => false, 'erro' => 'XML com DOCTYPE/entidades recusado por segurança (XXE). Envie o XML original da NF-e.'];
    }
    $prev = libxml_use_internal_errors(true);
    $dom = new DOMDocument();
    $okLoad = $dom->loadXML($xml, LIBXML_NONET | LIBXML_COMPACT);
    libxml_clear_errors(); libxml_use_internal_errors($prev);
    if (!$okLoad || !$dom->documentElement) return ['ok' => false, 'erro' => 'Arquivo não é um XML válido.'];
    $raiz = $dom->documentElement;
    if (!in_array($raiz->localName, ['nfeProc', 'NFe'], true)) {
        return ['ok' => false, 'erro' => 'XML não é de NF-e (raiz "' . $raiz->localName . '"; esperado nfeProc ou NFe).'];
    }
    $nfe = $raiz->localName === 'NFe' ? $raiz : nfeFilho($raiz, 'NFe');
    $inf = $nfe ? nfeFilho($nfe, 'infNFe') : null;
    if (!$inf) return ['ok' => false, 'erro' => 'XML sem infNFe: não é uma NF-e completa.'];
    $id = (string)($inf->attributes?->getNamedItem('Id')?->nodeValue ?? '');
    $chave = nfeDigitos($id);
    $ide = nfeFilho($inf, 'ide');
    $emit = nfeFilho($inf, 'emit');
    $end = $emit ? nfeFilho($emit, 'enderEmit') : null;
    $documento = nfeDigitos(nfeTexto($emit, 'CNPJ') ?: nfeTexto($emit, 'CPF'));
    $fornecedor = [
        'documento' => $documento,
        'nome' => nfeTexto($emit, 'xNome'),
        'nome_fantasia' => nfeTexto($emit, 'xFant'),
        'telefone' => nfeDigitos(nfeTexto($end, 'fone')),
        'endereco' => [
            'rua' => nfeTexto($end, 'xLgr'), 'numero' => nfeTexto($end, 'nro'),
            'complemento' => nfeTexto($end, 'xCpl'), 'bairro' => nfeTexto($end, 'xBairro'),
            'cidade' => nfeTexto($end, 'xMun'), 'estado' => nfeTexto($end, 'UF'),
            'cep' => nfeDigitos(nfeTexto($end, 'CEP')),
        ],
    ];
    $itens = [];
    foreach (nfeFilhos($inf, 'det') as $det) {
        $prod = nfeFilho($det, 'prod');
        if (!$prod) continue;
        $ean = trim(nfeTexto($prod, 'cEAN'));
        if (strtoupper($ean) === 'SEM GTIN') $ean = '';
        $itens[] = [
            'codigo' => nfeTexto($prod, 'cProd'), 'ean' => $ean,
            'descricao' => nfeTexto($prod, 'xProd'), 'ncm' => nfeTexto($prod, 'NCM'),
            'unidade' => nfeTexto($prod, 'uCom'),
            'quantidade' => (float)nfeTexto($prod, 'qCom'),
            'valor_unitario' => (float)nfeTexto($prod, 'vUnCom'),
            'valor_total' => (float)nfeTexto($prod, 'vProd'),
        ];
        if (count($itens) >= 200) break;
    }
    if (!$itens) return ['ok' => false, 'erro' => 'NF-e sem itens (det/prod).'];
    $tot = nfeFilho(nfeFilho($inf, 'total'), 'ICMSTot');
    $nota = [
        'chave' => $chave, 'numero' => nfeTexto($ide, 'nNF'), 'serie' => nfeTexto($ide, 'serie'),
        'modelo' => nfeTexto($ide, 'mod'), 'data_emissao' => nfeTexto($ide, 'dhEmi') ?: nfeTexto($ide, 'dEmi'),
        'valor_total' => (float)nfeTexto($tot, 'vNF'), 'valor_produtos' => (float)nfeTexto($tot, 'vProd'),
        'valor_desconto' => (float)nfeTexto($tot, 'vDesc'), 'valor_frete' => (float)nfeTexto($tot, 'vFrete'),
    ];
    if ($chave !== '') {
        $parsed = nfeChaveParse($chave);
        if (!$parsed['ok']) return ['ok' => false, 'erro' => 'Chave dentro do XML inválida: ' . $parsed['erro']];
        $nota += ['uf' => $parsed['uf'], 'ano_mes' => $parsed['ano_mes']];
    }
    return ['ok' => true, 'nota' => $nota, 'fornecedor' => $fornecedor, 'itens' => $itens];
}

/** Procura cliente/fornecedor na base pelo documento (só dígitos). */
function nfeBuscarFornecedor(LocalDbAdapter $db, array $cfg, array $ctx, string $documento): ?array {
    $doc = nfeDigitos($documento);
    if ($doc === '') return null;
    $buscas = [$doc];
    if (strlen($doc) === 14) $buscas[] = substr($doc,0,2).'.'.substr($doc,2,3).'.'.substr($doc,5,3).'/'.substr($doc,8,4).'-'.substr($doc,12,2);
    foreach ($buscas as $busca) {
        $r = maposApiRequest($db, $cfg, $ctx, 'GET', 'clientes?por_pagina=20&busca=' . urlencode($busca));
        foreach ((array)($r['data']['data'] ?? []) as $c) {
            if (nfeDigitos((string)($c['documento'] ?? '')) === $doc) {
                return ['id' => (int)$c['id'], 'nome' => (string)($c['nome'] ?? ''),
                        'documento' => (string)($c['documento'] ?? ''), 'fornecedor' => !empty($c['fornecedor'])];
            }
        }
    }
    return null;
}

/** Casa item da NF-e com produto da base: EAN/código de barras, código, descrição exata. */
function nfeCasarProduto(LocalDbAdapter $db, array $cfg, array $ctx, array $item): ?array {
    $tentativas = [];
    if (!empty($item['ean'])) $tentativas[] = [(string)$item['ean'], 'ean'];
    if (!empty($item['codigo'])) $tentativas[] = [(string)$item['codigo'], 'codigo'];
    if (!empty($item['descricao'])) $tentativas[] = [mb_substr((string)$item['descricao'], 0, 80), 'descricao'];
    $norm = fn(string $s): string => mb_strtolower(preg_replace('/\s+/', ' ', trim($s)) ?? '');
    foreach ($tentativas as [$busca, $via]) {
        $r = maposApiRequest($db, $cfg, $ctx, 'GET', 'produtos?por_pagina=20&busca=' . urlencode($busca));
        foreach ((array)($r['data']['data'] ?? []) as $pr) {
            $barras = trim((string)($pr['codigo_barras'] ?? ''));
            $casa = $via === 'descricao'
                ? $norm((string)($pr['descricao'] ?? '')) === $norm((string)$item['descricao'])
                : ($barras !== '' && $barras === $busca);
            if ($casa) return ['id' => (int)$pr['id'], 'descricao' => (string)($pr['descricao'] ?? ''), 'via' => $via];
        }
    }
    return null;
}

/**
 * Despacho interno das rotas de domínio dos módulos (mesma cadeia de
 * api/modulos.php), para o Core resolver fontes declaradas no
 * manifesto (itens/opções das ações da central) sem HTTP e sem chave
 * no navegador. Retorna [status, payload] ou null se nenhum backend
 * conhece a rota. Quem chama monta o ctx do módulo dono da rota.
 */
/**
 * Parser tolerante de XML de compra (Compras v1.0.0): NF-e/NFC-e pelo
 * parser estrito existente (nfeParseXml, XXE desligado); CT-e
 * (infCte: emitente, valor da prestação e componentes como itens) e
 * XML genérico de fornecedor (tags item/produto com descrição,
 * quantidade e valores em nomes variados) por heurística DOM.
 * Retorna o mesmo formato de nfeParseXml + 'layout'
 * (nfe|nfce|cte|generico). XML colado em texto e upload usam o mesmo
 * caminho; a confirmação sempre re-lê o XML no Painel.
 */
function comprasNumeroBr(string $v): float {
    $v = trim(str_replace(['R$', ' '], '', $v));
    if ($v === '') return 0.0;
    if (str_contains($v, ',') && str_contains($v, '.')) $v = str_replace('.', '', $v);
    if (str_contains($v, ',')) $v = str_replace(',', '.', $v);
    return is_numeric($v) ? (float)$v : 0.0;
}

function comprasParseXml(string $xml): array {
    $estrito = nfeParseXml($xml);
    if (!empty($estrito['ok'])) {
        $estrito['layout'] = ((string)($estrito['nota']['modelo'] ?? '')) === '65' ? 'nfce' : 'nfe';
        return $estrito;
    }
    if (strlen($xml) > 2097152) return ['ok' => false, 'erro' => 'XML maior que 2 MB: recusado.'];
    if (trim($xml) === '') return ['ok' => false, 'erro' => 'XML vazio. Cole o XML completo ou envie o arquivo.'];
    if (preg_match('/<!DOCTYPE[^>]*(\\[|ENTITY)/is', $xml)) {
        return ['ok' => false, 'erro' => 'XML com DOCTYPE/entidades recusado por segurança (XXE). Envie o XML original.'];
    }
    $prev = libxml_use_internal_errors(true);
    $dom = new DOMDocument();
    $okLoad = $dom->loadXML($xml, LIBXML_NONET | LIBXML_COMPACT);
    libxml_clear_errors(); libxml_use_internal_errors($prev);
    if (!$okLoad || !$dom->documentElement) {
        return ['ok' => false, 'erro' => 'Arquivo/texto não é um XML válido. Confira se colou o XML completo, sem cortar o começo/fim.'];
    }
    $raiz = $dom->documentElement;
    $buscar = function (DOMNode $no, array $nomes) use (&$buscar): ?DOMNode {
        if ($no->nodeType === XML_ELEMENT_NODE && in_array($no->localName, $nomes, true)) return $no;
        foreach ($no->childNodes ?? [] as $f) {
            $r = $buscar($f, $nomes);
            if ($r) return $r;
        }
        return null;
    };
    $textoDe = function (?DOMNode $no, array $nomes) use ($buscar): string {
        if (!$no) return '';
        foreach ($nomes as $nome) {
            $f = nfeFilho($no, $nome);
            if ($f && trim($f->textContent) !== '') return trim($f->textContent);
        }
        $profundo = $buscar($no, $nomes);
        return $profundo ? trim($profundo->textContent) : '';
    };
    $fornecedorDe = function (?DOMNode $emit) use ($textoDe): array {
        $end = $emit ? nfeFilho($emit, 'enderEmit') : null;
        return ['documento' => nfeDigitos($textoDe($emit, ['CNPJ', 'CPF', 'documento', 'cnpj', 'cpf'])),
            'nome' => $textoDe($emit, ['xNome', 'nome', 'razao_social', 'razaoSocial', 'fantasia']),
            'nome_fantasia' => $textoDe($emit, ['xFant', 'nome_fantasia']),
            'telefone' => nfeDigitos($textoDe($end ?: $emit, ['fone', 'telefone'])),
            'endereco' => ['rua' => $textoDe($end, ['xLgr', 'rua', 'logradouro']),
                'numero' => $textoDe($end, ['nro', 'numero']), 'complemento' => $textoDe($end, ['xCpl', 'complemento']),
                'bairro' => $textoDe($end, ['xBairro', 'bairro']), 'cidade' => $textoDe($end, ['xMun', 'cidade']),
                'estado' => $textoDe($end, ['UF', 'uf', 'estado']), 'cep' => nfeDigitos($textoDe($end, ['CEP', 'cep']))]];
    };

    // CT-e: serviço de transporte; componentes da prestação viram itens.
    $infCte = $buscar($raiz, ['infCte']);
    if ($infCte) {
        $ide = nfeFilho($infCte, 'ide');
        $emit = nfeFilho($infCte, 'emit');
        $vPrest = nfeFilho($infCte, 'vPrest');
        $id = (string)($infCte->attributes?->getNamedItem('Id')?->nodeValue ?? '');
        $chave = nfeDigitos($id);
        if ($chave !== '' && !nfeChaveParse($chave)['ok']) $chave = '';
        $itens = [];
        foreach (nfeFilhos($vPrest, 'Comp') as $comp) {
            $valor = (float)nfeTexto($comp, 'vComp');
            $itens[] = ['codigo' => '', 'ean' => '', 'descricao' => nfeTexto($comp, 'xNome') ?: 'Frete CT-e',
                'ncm' => '', 'unidade' => 'UN', 'quantidade' => 1.0,
                'valor_unitario' => $valor, 'valor_total' => $valor];
        }
        $total = (float)nfeTexto($vPrest, 'vTPrest');
        if (!$itens) {
            $itens[] = ['codigo' => '', 'ean' => '', 'descricao' => 'Frete CT-e nº ' . nfeTexto($ide, 'nCT'),
                'ncm' => '', 'unidade' => 'UN', 'quantidade' => 1.0,
                'valor_unitario' => $total, 'valor_total' => $total];
        }
        return ['ok' => true, 'layout' => 'cte',
            'nota' => ['chave' => $chave, 'numero' => nfeTexto($ide, 'nCT'), 'serie' => nfeTexto($ide, 'serie'),
                'modelo' => nfeTexto($ide, 'mod') ?: '57', 'data_emissao' => nfeTexto($ide, 'dhEmi'),
                'valor_total' => $total, 'valor_produtos' => $total, 'valor_desconto' => 0.0, 'valor_frete' => $total],
            'fornecedor' => $fornecedorDe($emit), 'itens' => $itens];
    }

    // Genérico: nós repetidos item/produto/det com campos variados.
    $nosItens = [];
    $coletar = function (DOMNode $no) use (&$coletar, &$nosItens): void {
        if ($no->nodeType === XML_ELEMENT_NODE
            && in_array(strtolower($no->localName), ['item', 'produto', 'det', 'mercadoria', 'linha'], true)
            && $no->childNodes->length > 0) {
            $nosItens[] = $no;
            return;
        }
        foreach ($no->childNodes ?? [] as $f) $coletar($f);
    };
    $coletar($raiz);
    $itens = [];
    foreach ($nosItens as $no) {
        $descricao = $textoDe($no, ['xProd', 'descricao', 'descr', 'nome', 'produto_nome', 'item_descricao']);
        if ($descricao === '') continue;
        $qtd = comprasNumeroBr($textoDe($no, ['qCom', 'quantidade', 'qtd', 'qtde', 'quant']));
        $unit = comprasNumeroBr($textoDe($no, ['vUnCom', 'valor_unitario', 'preco_unitario', 'preco', 'valorUnitario', 'unitario']));
        $totalItem = comprasNumeroBr($textoDe($no, ['vProd', 'valor_total', 'total', 'subtotal', 'valorTotal']));
        if ($qtd <= 0) $qtd = 1.0;
        if ($unit <= 0 && $totalItem > 0) $unit = round($totalItem / $qtd, 4);
        if ($totalItem <= 0) $totalItem = round($qtd * $unit, 2);
        $ean = trim($textoDe($no, ['cEAN', 'ean', 'codigo_barras', 'gtin']));
        if (strtoupper($ean) === 'SEM GTIN') $ean = '';
        $itens[] = ['codigo' => $textoDe($no, ['cProd', 'codigo', 'sku', 'ref']),
            'ean' => $ean, 'descricao' => $descricao,
            'ncm' => $textoDe($no, ['NCM', 'ncm']),
            'unidade' => $textoDe($no, ['uCom', 'unidade', 'un']) ?: 'UN',
            'quantidade' => $qtd, 'valor_unitario' => $unit, 'valor_total' => $totalItem];
        if (count($itens) >= 200) break;
    }
    if (!$itens) {
        return ['ok' => false, 'erro' => 'XML reconhecido (raiz "' . $raiz->localName
            . '"), mas sem itens identificáveis (NF-e/NFC-e/CT-e ou itens produto/item). '
            . 'Confira o arquivo ou lance a compra manual/texto do comprovante.'];
    }
    $emit = $buscar($raiz, ['emit', 'fornecedor', 'emitente', 'vendedor']);
    $chave = nfeDigitos($textoDe($raiz, ['chave', 'chave_acesso', 'chNFe', 'chCTe']));
    if ($chave !== '' && !nfeChaveParse($chave)['ok']) $chave = '';
    $total = comprasNumeroBr($textoDe($raiz, ['vNF', 'valor_total', 'total_nota', 'total']));
    if ($total <= 0) $total = round(array_sum(array_column($itens, 'valor_total')), 2);
    return ['ok' => true, 'layout' => 'generico',
        'nota' => ['chave' => $chave,
            'numero' => $textoDe($raiz, ['nNF', 'numero', 'numero_nota', 'nro']),
            'serie' => $textoDe($raiz, ['serie']), 'modelo' => $textoDe($raiz, ['mod', 'modelo']),
            'data_emissao' => $textoDe($raiz, ['dhEmi', 'dEmi', 'data_emissao', 'data']),
            'valor_total' => $total, 'valor_produtos' => round(array_sum(array_column($itens, 'valor_total')), 2),
            'valor_desconto' => comprasNumeroBr($textoDe($raiz, ['vDesc', 'desconto'])),
            'valor_frete' => comprasNumeroBr($textoDe($raiz, ['vFrete', 'frete']))],
        'fornecedor' => $fornecedorDe($emit), 'itens' => $itens];
}

/**
 * Extrai itens de texto de comprovante/OCR colado (Compras v1.0.0).
 * Heurística linha a linha, sempre com prévia editável na tela antes
 * de gravar: "2 x DESCRIÇÃO R$ 31,80", "DESCRIÇÃO 2 UN 15,90 31,80",
 * "DESCRIÇÃO 31,80". Linhas de total/subtotal/troco/pagamento não
 * viram item; o total declarado é devolvido p/ conferência.
 */
function comprasParseTextoComprovante(string $texto): array {
    $linhas = preg_split('/\r\n|\r|\n/', mb_substr($texto, 0, 20000)) ?: [];
    $itens = []; $totalDeclarado = null; $fornecedorNome = ''; $avisos = [];
    $num = '(\d{1,3}(?:\.\d{3})*,\d{2}|\d+[.,]\d{2}|\d+)';
    $ignorar = '/^(sub\s*total|total|troco|dinheiro|pix|cart[aã]o|d[eé]bito|cr[eé]dito|pagamento|valor\s+(pago|recebido)|desconto|acrescimo|acr[eé]scimo|quantidade\s+de\s+itens|itens)\b/iu';
    foreach ($linhas as $linhaBruta) {
        $linha = trim(preg_replace('/\s+/', ' ', $linhaBruta) ?? '');
        if ($linha === '' || mb_strlen($linha) < 3) continue;
        if (preg_match('/\btotal\b/iu', $linha) && preg_match('/' . $num . '\s*$/u', $linha, $m)) {
            $totalDeclarado = comprasNumeroBr($m[1]);
            continue;
        }
        if (preg_match($ignorar, $linha)) continue;
        if (preg_match('/cnpj|cpf|telefone|endere[cç]o|data|hora|cupom|nota\s+fiscal|nf-?e|chave/iu', $linha)
            && !preg_match('/' . $num . '\s*$/u', $linha)) {
            continue;
        }
        $item = null;
        // "2 x DESCRICAO 15,90 31,80" ou "2x DESCRICAO R$ 31,80"
        if (preg_match('/^(\d+(?:[.,]\d+)?)\s*[xX]\s+(.+?)\s+(?:R\$\s*)?' . $num . '(?:\s+(?:R\$\s*)?' . $num . ')?$/u', $linha, $m)) {
            $qtd = comprasNumeroBr($m[1]);
            $a = comprasNumeroBr($m[3]);
            $b = isset($m[4]) && $m[4] !== '' ? comprasNumeroBr($m[4]) : null;
            $item = ['descricao' => trim($m[2]), 'quantidade' => $qtd,
                'valor_unitario' => $b !== null ? $a : ($qtd > 0 ? round($a / $qtd, 4) : $a),
                'valor_total' => $b ?? $a, 'confianca' => 'alta'];
        // "DESCRICAO 2 UN 15,90 31,80" / "DESCRICAO 2 15,90 31,80"
        } elseif (preg_match('/^(.+?)\s+(\d+(?:[.,]\d+)?)\s*(?:UN|un|PC|pc|KG|kg)?\s+(?:R\$\s*)?' . $num . '\s+(?:R\$\s*)?' . $num . '$/u', $linha, $m)
            && preg_match('/\p{L}/u', $m[1])) {
            $item = ['descricao' => trim($m[1]), 'quantidade' => comprasNumeroBr($m[2]),
                'valor_unitario' => comprasNumeroBr($m[3]), 'valor_total' => comprasNumeroBr($m[4]),
                'confianca' => 'alta'];
        // "DESCRICAO R$ 31,80" (quantidade 1)
        } elseif (preg_match('/^(.+?)\s+(?:R\$\s*)?' . $num . '$/u', $linha, $m)
            && preg_match('/\p{L}{3,}/u', $m[1])
            && !preg_match('/^\d+$/', trim($m[1]))) {
            $valor = comprasNumeroBr($m[2]);
            if ($valor > 0) {
                $item = ['descricao' => trim($m[1]), 'quantidade' => 1.0,
                    'valor_unitario' => $valor, 'valor_total' => $valor, 'confianca' => 'media'];
            }
        }
        if ($item) {
            $item['descricao'] = mb_substr(trim(preg_replace('/[\.\-_]{2,}/', ' ', $item['descricao']) ?? ''), 0, 255);
            if ($item['descricao'] !== '' && $item['quantidade'] > 0) {
                $item['codigo'] = ''; $item['ean'] = ''; $item['unidade'] = 'UN';
                $itens[] = $item;
                if (count($itens) >= 200) break;
                continue;
            }
        }
        if ($fornecedorNome === '' && !preg_match('/\d{2}[.,]\d{2}/', $linha) && mb_strlen($linha) >= 4) {
            $fornecedorNome = mb_substr($linha, 0, 255);
        }
    }
    if (!$itens) {
        $avisos[] = 'Nenhum item reconhecido no texto. Confira se o OCR trouxe descrição e valor por linha, ou lance os itens manualmente na prévia.';
    }
    $soma = round(array_sum(array_column($itens, 'valor_total')), 2);
    if ($totalDeclarado !== null && $itens && abs($soma - $totalDeclarado) > 0.05) {
        $avisos[] = 'Soma dos itens (R$ ' . number_format($soma, 2, ',', '.')
            . ') difere do total do comprovante (R$ ' . number_format($totalDeclarado, 2, ',', '.')
            . '): confira quantidades/valores na prévia editável antes de gravar.';
    }
    return ['itens' => $itens, 'fornecedor_nome_sugerido' => $fornecedorNome,
        'total_declarado' => $totalDeclarado, 'soma_itens' => $soma, 'avisos' => $avisos];
}


/* =====================================================================
 * IA de leitura da notinha do fornecedor (foto -> prévia de compra).
 * O Painel chama o provedor server-side (a chave nunca vai ao
 * navegador nem à base): foto(s) + prompt pedindo JSON estruturado
 * no mesmo formato da prévia de XML; a resposta é normalizada e cai
 * no fluxo atual de prévia/confirmação — nada importa direto.
 * Provedor primeiro: Gemini (Google AI); a lista é extensível por
 * comprasIaProvedores() sem mexer na tela. Campo ilegível volta
 * vazio p/ preencher na prévia, nunca inventado. Uso registrado em
 * ext_ia_uso (quem/quando/provedor/modelo — sem chave, sem imagem).
 * ===================================================================== */

/** Provedores de IA conhecidos: id => rótulo/modelo padrão. */
function comprasIaProvedores(): array {
    return ['gemini' => ['rotulo' => 'Gemini (Google AI)',
        'modelo_padrao' => 'gemini-2.5-flash']];
}

/** Erro curto pt-BR da IA, sempre com próximo passo. */
function comprasIaErro(string $codigo): array {
    $manual = ' Você pode lançar a compra manual ou importar o XML enquanto isso.';
    $mapa = [
        'IA_DESLIGADA' => [422, 'Leitura por IA desligada. Um administrador liga em Extras → Configurações do Painel → Compras → IA (leitura da notinha).' . $manual],
        'IA_SEM_CHAVE' => [422, 'Chave de API da IA não configurada. Um administrador cola a chave em Extras → Configurações do Painel → Compras → IA (leitura da notinha) e salva.' . $manual],
        'IA_CHAVE_INVALIDA' => [422, 'O provedor recusou a chave/modelo da IA. Confira a chave e o modelo em Extras → Configurações do Painel → Compras → IA e use "Testar conexão".' . $manual],
        'IA_LIMITE' => [429, 'Limite do provedor de IA atingido agora. Aguarde alguns minutos e tente de novo.' . $manual],
        'IA_SEM_INTERNET' => [502, 'O Painel não conseguiu falar com o provedor de IA (sem internet ou demorou demais). Confira a conexão do servidor e tente de novo.' . $manual],
        'IA_ILEGIVEL' => [422, 'Não deu p/ ler a notinha nesta foto. Tire outra foto de perto, sem reflexo e com a nota inteira — ou lance manual/importe o XML.'],
        'IA_PROVEDOR' => [502, 'O provedor de IA respondeu com erro. Tente de novo em alguns minutos.' . $manual],
        'IA_PROVEDOR_DESCONHECIDO' => [422, 'Provedor de IA desconhecido nas configurações. Um administrador escolhe um provedor válido em Extras → Configurações do Painel → Compras → IA.' . $manual],
    ];
    [$status, $msg] = $mapa[$codigo] ?? $mapa['IA_PROVEDOR'];
    return ['ok' => false, 'status' => $status, 'code' => $codigo, 'erro' => $msg];
}

/**
 * Valida as fotos da notinha: 1 a 4 imagens JPG/PNG/WebP de até
 * 5 MB cada (10 MB no total), conferidas pelos bytes (não só pelo
 * mime declarado). Entrada: [{nome,mime,conteudo_base64}].
 * Retorna ['ok'=>true,'imagens'=>[{nome,mime,bytes,hash}]] ou erro.
 */
function comprasIaValidarImagens(array $entrada): array {
    $imagens = [];
    $total = 0;
    foreach ($entrada as $img) {
        if (!is_array($img)) continue;
        $b64 = (string)($img['conteudo_base64'] ?? '');
        if (str_contains($b64, ',')) $b64 = substr($b64, strpos($b64, ',') + 1);
        $bytes = base64_decode($b64, true);
        if ($bytes === false || $bytes === '') continue;
        $imagens[] = ['nome' => mb_substr(trim((string)($img['nome'] ?? 'notinha.jpg')) ?: 'notinha.jpg', 0, 190),
            'bytes' => $bytes];
        $total += strlen($bytes);
        if (count($imagens) > 4) {
            return ['ok' => false, 'status' => 422, 'code' => 'VALIDATION',
                'erro' => 'Máximo de 4 fotos por notinha. Envie só as páginas da nota.'];
        }
    }
    if (!$imagens) {
        return ['ok' => false, 'status' => 422, 'code' => 'VALIDATION',
            'erro' => 'Envie a foto da notinha (JPG, PNG ou WebP).'];
    }
    if ($total > 10 * 1024 * 1024) {
        return ['ok' => false, 'status' => 422, 'code' => 'VALIDATION',
            'erro' => 'Fotos acima de 10 MB no total. Envie fotos menores (até 4 páginas).'];
    }
    foreach ($imagens as &$img) {
        if (strlen($img['bytes']) > 5 * 1024 * 1024) {
            return ['ok' => false, 'status' => 422, 'code' => 'VALIDATION',
                'erro' => 'Foto "' . $img['nome'] . '" acima de 5 MB. Envie uma foto menor.'];
        }
        $info = @getimagesizefromstring($img['bytes']);
        $mime = is_array($info) ? (string)($info['mime'] ?? '') : '';
        if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
            return ['ok' => false, 'status' => 422, 'code' => 'VALIDATION',
                'erro' => 'Arquivo "' . $img['nome'] . '" não é foto JPG, PNG ou WebP.'];
        }
        $img['mime'] = $mime;
        $img['hash'] = hash('sha256', $img['bytes']);
    }
    unset($img);
    return ['ok' => true, 'imagens' => $imagens];
}

/** Prompt + schema JSON pedidos ao provedor (nunca inventar). */
function comprasIaPrompt(): string {
    return 'Você lê foto(s) de notinha/recibo de fornecedor brasileiro e extrai os dados da compra. '
        . 'Responda SOMENTE com o JSON do schema. Regras: copie apenas o que estiver legível na foto; '
        . 'campo ilegível ou ausente = null (nunca invente nome, documento, item ou valor). '
        . 'Valores em reais como número com ponto decimal (ex.: 159.90). Quantidade como número. '
        . 'data_emissao e vencimento no formato AAAA-MM-DD (null se não der p/ ler). '
        . 'fornecedor_documento só dígitos do CNPJ/CPF. Itens na ordem da nota, um por linha de produto/serviço; '
        . 'não crie item para total, troco, desconto ou pagamento. '
        . 'forma_pagamento como está na nota (Pix, Boleto, Dinheiro, Cartão de Crédito etc.) ou null. '
        . 'Se a imagem não for uma notinha de compra legível, devolva itens vazio e os demais campos null.';
}

function comprasIaSchemaJson(): array {
    $num = ['type' => 'NUMBER', 'nullable' => true];
    $txt = ['type' => 'STRING', 'nullable' => true];
    return ['type' => 'OBJECT', 'properties' => [
        'fornecedor_nome' => $txt, 'fornecedor_documento' => $txt,
        'numero' => $txt, 'serie' => $txt, 'data_emissao' => $txt,
        'valor_total' => $num, 'valor_desconto' => $num, 'valor_frete' => $num,
        'forma_pagamento' => $txt, 'vencimento' => $txt,
        'parcelas' => ['type' => 'INTEGER', 'nullable' => true],
        'itens' => ['type' => 'ARRAY', 'items' => ['type' => 'OBJECT', 'properties' => [
            'descricao' => $txt, 'codigo' => $txt, 'ean' => $txt, 'unidade' => $txt,
            'quantidade' => $num, 'valor_unitario' => $num, 'valor_total' => $num,
        ]]],
    ], 'required' => ['itens']];
}

/**
 * Transporte HTTP padrão (cURL, TLS verificado, timeout). O teste
 * injeta um mock com a mesma assinatura — nenhuma chamada real sem
 * a chave do dono no servidor dele. Retorna
 * ['status'=>int,'body'=>string,'erro_transporte'=>bool].
 * A chave vai só no cabeçalho da chamada ao provedor; nunca é
 * registrada em log nem devolvida.
 */
function comprasIaTransportePadrao(array $req): array {
    if (!function_exists('curl_init')) {
        return ['status' => 0, 'body' => '', 'erro_transporte' => true];
    }
    $ch = curl_init((string)$req['url']);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CUSTOMREQUEST => (string)($req['method'] ?? 'POST'),
        CURLOPT_HTTPHEADER => (array)($req['headers'] ?? []),
        CURLOPT_TIMEOUT => (int)($req['timeout'] ?? 45),
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
    ]);
    if (isset($req['json'])) {
        curl_setopt($ch, CURLOPT_POSTFIELDS,
            json_encode($req['json'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }
    $body = curl_exec($ch);
    $status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $falhou = $body === false;
    curl_close($ch);
    return ['status' => $status, 'body' => $falhou ? '' : (string)$body,
        'erro_transporte' => $falhou];
}

/** Mapeia HTTP do provedor p/ erro curto (sem vazar corpo/chave). */
function comprasIaErroHttp(array $res): ?array {
    if (!empty($res['erro_transporte']) || (int)($res['status'] ?? 0) === 0) {
        return comprasIaErro('IA_SEM_INTERNET');
    }
    $status = (int)$res['status'];
    if ($status === 200) return null;
    if ($status === 429) return comprasIaErro('IA_LIMITE');
    if (in_array($status, [400, 401, 403, 404], true)) {
        return comprasIaErro('IA_CHAVE_INVALIDA');
    }
    return comprasIaErro('IA_PROVEDOR');
}

/** Número da IA (número ou texto pt-BR) -> float; null = ilegível. */
function comprasIaNumero($v): ?float {
    if ($v === null || $v === '') return null;
    if (is_int($v) || is_float($v)) return (float)$v;
    if (is_string($v) && trim($v) !== '') return comprasNumeroBr($v);
    return null;
}

/** Data da IA -> AAAA-MM-DD válida ou '' (ilegível fica vazio). */
function comprasIaData($v): string {
    $v = trim((string)($v ?? ''));
    if (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $v, $m)
            && checkdate((int)$m[2], (int)$m[3], (int)$m[1])) {
        return $m[1] . '-' . $m[2] . '-' . $m[3];
    }
    if (preg_match('#^(\d{2})/(\d{2})/(\d{4})$#', $v, $m)
            && checkdate((int)$m[2], (int)$m[1], (int)$m[3])) {
        return $m[3] . '-' . $m[2] . '-' . $m[1];
    }
    return '';
}

/**
 * Normaliza o JSON da IA p/ o formato da prévia de XML
 * (nota/fornecedor/itens) + pagamento sugerido + avisos de
 * conferência (soma dos itens × total da nota; campo vazio).
 */
function comprasIaNormalizar(array $dados): array {
    $avisos = [];
    $itens = [];
    foreach ((array)($dados['itens'] ?? []) as $it) {
        if (!is_array($it)) continue;
        $descricao = mb_substr(trim((string)($it['descricao'] ?? '')), 0, 255);
        $qtd = comprasIaNumero($it['quantidade'] ?? null);
        $unit = comprasIaNumero($it['valor_unitario'] ?? null);
        $totalItem = comprasIaNumero($it['valor_total'] ?? null);
        if ($descricao === '' && $qtd === null && $unit === null && $totalItem === null) continue;
        if ($qtd !== null && $qtd > 0 && $unit === null && $totalItem !== null) {
            $unit = round($totalItem / $qtd, 4);
        }
        if ($totalItem === null && $qtd !== null && $unit !== null) {
            $totalItem = round($qtd * $unit, 2);
        }
        $ean = nfeDigitos((string)($it['ean'] ?? ''));
        $itens[] = ['codigo' => mb_substr(trim((string)($it['codigo'] ?? '')), 0, 70),
            'ean' => $ean, 'descricao' => $descricao, 'ncm' => '',
            'unidade' => mb_substr(trim((string)($it['unidade'] ?? '')) ?: 'UN', 0, 10),
            // Ilegível fica 0/vazio p/ preencher na prévia (confirmar
            // exige quantidade > 0 e descrição).
            'quantidade' => $qtd !== null && $qtd > 0 ? $qtd : 0.0,
            'valor_unitario' => $unit !== null && $unit > 0 ? $unit : 0.0,
            'valor_total' => $totalItem !== null && $totalItem > 0 ? round($totalItem, 2) : 0.0];
        if (count($itens) >= 200) break;
    }
    $soma = round(array_sum(array_column($itens, 'valor_total')), 2);
    $totalNota = comprasIaNumero($dados['valor_total'] ?? null);
    $desconto = comprasIaNumero($dados['valor_desconto'] ?? null) ?? 0.0;
    $frete = comprasIaNumero($dados['valor_frete'] ?? null) ?? 0.0;
    if ($totalNota !== null && $totalNota > 0 && $itens
            && abs(round($soma - $desconto + $frete, 2) - $totalNota) > 0.05) {
        $avisos[] = 'Confira: soma dos itens (R$ ' . number_format($soma, 2, ',', '.')
            . ') difere do total da notinha (R$ ' . number_format($totalNota, 2, ',', '.')
            . '). Ajuste quantidades/valores na prévia antes de confirmar.';
    }
    $fornNome = mb_substr(trim((string)($dados['fornecedor_nome'] ?? '')), 0, 255);
    $fornDoc = nfeDigitos((string)($dados['fornecedor_documento'] ?? ''));
    if ($fornNome === '') $avisos[] = 'Fornecedor não lido na foto: busque ou cadastre na prévia.';
    $semDescricao = 0; $semQtd = 0;
    foreach ($itens as $it) {
        if ($it['descricao'] === '') $semDescricao++;
        if ($it['quantidade'] <= 0) $semQtd++;
    }
    if ($semDescricao) $avisos[] = $semDescricao . ' item(ns) sem descrição legível: preencha na prévia.';
    if ($semQtd) $avisos[] = $semQtd . ' item(ns) sem quantidade legível: preencha na prévia.';
    $data = comprasIaData($dados['data_emissao'] ?? '');
    return [
        'nota' => ['chave' => '',
            'numero' => mb_substr(trim((string)($dados['numero'] ?? '')), 0, 32) ?: null,
            'serie' => mb_substr(trim((string)($dados['serie'] ?? '')), 0, 8) ?: null,
            'modelo' => null,
            'data_emissao' => $data !== '' ? $data . ' 00:00:00' : null,
            'valor_total' => $totalNota !== null && $totalNota > 0 ? round($totalNota, 2) : $soma,
            'valor_produtos' => $soma,
            'valor_desconto' => round(max(0, $desconto), 2),
            'valor_frete' => round(max(0, $frete), 2)],
        'fornecedor' => ['documento' => $fornDoc, 'nome' => $fornNome,
            'nome_fantasia' => '', 'telefone' => '', 'endereco' => []],
        'itens' => $itens, 'soma_itens' => $soma,
        'pagamento' => [
            'forma_pagamento' => mb_substr(trim((string)($dados['forma_pagamento'] ?? '')), 0, 40),
            'vencimento' => comprasIaData($dados['vencimento'] ?? ''),
            'parcelas' => max(1, min(12, (int)($dados['parcelas'] ?? 1) ?: 1)),
        ],
        'avisos' => $avisos,
    ];
}

/**
 * Chama o provedor configurado com as fotos e devolve a prévia
 * normalizada. $ia = ['ativa','provedor','modelo','chave'] (chave
 * só aqui, no servidor). $transporte injetável p/ teste (mock).
 */
function comprasIaExtrair(array $ia, array $imagens, ?callable $transporte = null): array {
    $provedor = trim((string)($ia['provedor'] ?? 'gemini')) ?: 'gemini';
    if (!isset(comprasIaProvedores()[$provedor])) {
        return comprasIaErro('IA_PROVEDOR_DESCONHECIDO');
    }
    if (empty($ia['ativa'])) return comprasIaErro('IA_DESLIGADA');
    $chave = trim((string)($ia['chave'] ?? ''));
    if ($chave === '') return comprasIaErro('IA_SEM_CHAVE');
    $modelo = trim((string)($ia['modelo'] ?? ''))
        ?: comprasIaProvedores()[$provedor]['modelo_padrao'];
    if (!preg_match('/^[A-Za-z0-9._-]{1,80}$/', $modelo)) {
        return comprasIaErro('IA_CHAVE_INVALIDA');
    }
    $partes = [['text' => comprasIaPrompt()]];
    foreach ($imagens as $img) {
        $partes[] = ['inline_data' => ['mime_type' => (string)$img['mime'],
            'data' => base64_encode((string)$img['bytes'])]];
    }
    $req = ['method' => 'POST', 'timeout' => 45,
        'url' => 'https://generativelanguage.googleapis.com/v1beta/models/'
            . rawurlencode($modelo) . ':generateContent',
        'headers' => ['Content-Type: application/json',
            'x-goog-api-key: ' . $chave],
        'json' => ['contents' => [['parts' => $partes]],
            'generationConfig' => ['temperature' => 0,
                'responseMimeType' => 'application/json',
                'responseSchema' => comprasIaSchemaJson()]]];
    $res = ($transporte ?? 'comprasIaTransportePadrao')($req);
    $erro = comprasIaErroHttp(is_array($res) ? $res : []);
    if ($erro) return $erro;
    $corpo = json_decode((string)($res['body'] ?? ''), true);
    $texto = '';
    foreach ((array)($corpo['candidates'][0]['content']['parts'] ?? []) as $parte) {
        if (is_array($parte) && isset($parte['text'])) $texto .= (string)$parte['text'];
    }
    $texto = trim(preg_replace('/^```(?:json)?|```$/m', '', trim($texto)) ?? '');
    $dados = $texto !== '' ? json_decode($texto, true) : null;
    if (!is_array($dados)) return comprasIaErro('IA_ILEGIVEL');
    $previa = comprasIaNormalizar($dados);
    if (!$previa['itens']) return comprasIaErro('IA_ILEGIVEL');
    $previa['ok'] = true;
    $previa['provedor'] = $provedor;
    $previa['modelo'] = $modelo;
    return $previa;
}

/** Testa chave+modelo sem mandar foto (GET do modelo no provedor). */
function comprasIaTestarConexao(array $ia, ?callable $transporte = null): array {
    $provedor = trim((string)($ia['provedor'] ?? 'gemini')) ?: 'gemini';
    if (!isset(comprasIaProvedores()[$provedor])) {
        return comprasIaErro('IA_PROVEDOR_DESCONHECIDO');
    }
    if (empty($ia['ativa'])) return comprasIaErro('IA_DESLIGADA');
    $chave = trim((string)($ia['chave'] ?? ''));
    if ($chave === '') return comprasIaErro('IA_SEM_CHAVE');
    $modelo = trim((string)($ia['modelo'] ?? ''))
        ?: comprasIaProvedores()[$provedor]['modelo_padrao'];
    if (!preg_match('/^[A-Za-z0-9._-]{1,80}$/', $modelo)) {
        return comprasIaErro('IA_CHAVE_INVALIDA');
    }
    $req = ['method' => 'GET', 'timeout' => 20,
        'url' => 'https://generativelanguage.googleapis.com/v1beta/models/'
            . rawurlencode($modelo),
        'headers' => ['x-goog-api-key: ' . $chave]];
    $res = ($transporte ?? 'comprasIaTransportePadrao')($req);
    $erro = comprasIaErroHttp(is_array($res) ? $res : []);
    if ($erro) return $erro;
    return ['ok' => true, 'provedor' => $provedor, 'modelo' => $modelo,
        'mensagem' => 'Conexão com a IA OK (' . comprasIaProvedores()[$provedor]['rotulo']
            . ' · modelo ' . $modelo . '). A foto da notinha já pode ser lida no Compras.'];
}

/** Tabela de uso da IA no banco do Painel (sem chave, sem imagem). */
function ensureIaUsoSchema(LocalDbAdapter $db): void {
    if ($db->driver === 'sqlite') {
        $db->query("CREATE TABLE IF NOT EXISTS ext_ia_uso (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            installation_id INTEGER NOT NULL, module_slug TEXT NOT NULL,
            usuario_id INTEGER NULL, usuario_nome TEXT NULL,
            provedor TEXT NOT NULL, modelo TEXT NOT NULL,
            acao TEXT NOT NULL, ok INTEGER NOT NULL DEFAULT 0,
            erro_codigo TEXT NULL, imagens INTEGER NOT NULL DEFAULT 0,
            created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP)");
    } else {
        $db->query("CREATE TABLE IF NOT EXISTS ext_ia_uso (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            installation_id INT NOT NULL, module_slug VARCHAR(120) NOT NULL,
            usuario_id INT NULL, usuario_nome VARCHAR(180) NULL,
            provedor VARCHAR(40) NOT NULL, modelo VARCHAR(80) NOT NULL,
            acao VARCHAR(40) NOT NULL, ok TINYINT(1) NOT NULL DEFAULT 0,
            erro_codigo VARCHAR(40) NULL, imagens INT NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_ia_uso (installation_id, created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    }
}

/** Registra um uso da IA (quem/quando/provedor/modelo; nunca a chave/foto). */
function comprasIaRegistrarUso(LocalDbAdapter $db, int $installationId,
        int $usuarioId, string $usuarioNome, string $provedor, string $modelo,
        string $acao, bool $ok, string $erroCodigo, int $imagens): void {
    try {
        ensureIaUsoSchema($db);
        $st = $db->prepare('INSERT INTO ext_ia_uso
            (installation_id, module_slug, usuario_id, usuario_nome, provedor,
             modelo, acao, ok, erro_codigo, imagens)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
        $slug = 'mapos-compras';
        $uid = $usuarioId ?: null;
        $okInt = $ok ? 1 : 0;
        $erro = $erroCodigo !== '' ? $erroCodigo : null;
        $st->bind_param('isissssisi', $installationId, $slug, $uid, $usuarioNome,
            $provedor, $modelo, $acao, $okInt, $erro, $imagens);
        $st->execute();
        $st->close();
    } catch (Throwable $e) {
        // Registro de uso é acessório: nunca derruba a leitura.
    }
}

/* =====================================================================
 * Compras via Painel (backend das rotas compras/*) — módulo Compras
 * v1.0.0 (Core 1.6.7m). Separa dos Pedidos todo o processo de compra:
 * importação de NF-e/XML, compra manual, de/para de fornecedor e de
 * CADA item, entrada no estoque, conta a pagar (parcelas/vencimento),
 * troca/devolução ao fornecedor (baixa de estoque + crédito/conta a
 * receber/abatimento em compra futura) e relatórios financeiros.
 *
 * Dados próprios: app_compras_* no banco da base, só pelo Painel.
 * Dados nativos (fornecedor/cliente, produto, estoque, lançamento
 * financeiro): SEMPRE pela APIv2 da base via Painel (maposApiRequest).
 * A tela do módulo é só apresentação e chama
 * index.php?api=modulos&route=compras/... com a chave da instalação.
 *
 * Idempotência: NF-e pela chave de acesso (UNIQUE), compra manual e
 * devolução pelo uuid do cliente (UNIQUE); estoque e financeiro têm
 * flags/linhas próprias — repetir a confirmação não duplica entrada
 * nem lançamento, e falha parcial é retomável (compras/aplicar_estoque,
 * compras/financeiro_gerar, devolucoes/confirmar de novo).
 * Estoque da base é INTEIRO (APIv2): quantidade fracionada da NF-e é
 * arredondada na entrada com aviso; a quantidade original fica gravada.
 * Padrão financeiro p/ todos os módulos: docs/PADRAO-FINANCEIRO-MODULOS.md.
 * ===================================================================== */

/** Garante tabelas próprias do módulo Compras na base. */
function ensureComprasSchema(mysqli|PmBaseDb $conn, string $prefix = 'app_'): void {
    $p = sanitizeMaposTablePrefix($prefix);
    $conn->query("CREATE TABLE IF NOT EXISTS `{$p}compras` (
      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT, `codigo` VARCHAR(32) NOT NULL DEFAULT '',
      `uuid` VARCHAR(64) NULL, `origem` VARCHAR(16) NOT NULL DEFAULT 'manual',
      `chave_nfe` VARCHAR(44) NULL, `numero` VARCHAR(32) NULL, `serie` VARCHAR(8) NULL,
      `modelo` VARCHAR(4) NULL, `data_emissao` DATETIME NULL, `data_compra` DATE NULL,
      `fornecedor_id` INT NULL, `fornecedor_nome` VARCHAR(255) NOT NULL DEFAULT '',
      `fornecedor_documento` VARCHAR(20) NOT NULL DEFAULT '',
      `valor_produtos` DECIMAL(12,2) NOT NULL DEFAULT 0, `valor_desconto` DECIMAL(12,2) NOT NULL DEFAULT 0,
      `valor_frete` DECIMAL(12,2) NOT NULL DEFAULT 0, `valor_total` DECIMAL(12,2) NOT NULL DEFAULT 0,
      `credito_abatido` DECIMAL(12,2) NOT NULL DEFAULT 0,
      `status` VARCHAR(24) NOT NULL DEFAULT 'confirmada',
      `financeiro_status` VARCHAR(24) NOT NULL DEFAULT 'sem_lancamento',
      `usuarios_id` INT NULL, `observacoes` TEXT NULL, `xml_hash` VARCHAR(64) NULL,
      `confirmado_em` DATETIME NULL,
      `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`), UNIQUE KEY `uq_compras_chave` (`chave_nfe`),
      UNIQUE KEY `uq_compras_uuid` (`uuid`), KEY `idx_compras_status` (`status`),
      KEY `idx_compras_fornecedor` (`fornecedor_id`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $conn->query("CREATE TABLE IF NOT EXISTS `{$p}compras_itens` (
      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT, `compra_id` INT UNSIGNED NOT NULL,
      `produtos_id` INT NULL, `codigo_fornecedor` VARCHAR(70) NOT NULL DEFAULT '',
      `ean` VARCHAR(70) NOT NULL DEFAULT '', `descricao` VARCHAR(255) NOT NULL,
      `ncm` VARCHAR(12) NOT NULL DEFAULT '', `unidade` VARCHAR(10) NOT NULL DEFAULT 'UN',
      `quantidade` DECIMAL(12,3) NOT NULL DEFAULT 1, `quantidade_estoque` INT NOT NULL DEFAULT 0,
      `valor_unitario` DECIMAL(14,4) NOT NULL DEFAULT 0, `valor_total` DECIMAL(12,2) NOT NULL DEFAULT 0,
      `produto_criado` TINYINT(1) NOT NULL DEFAULT 0,
      `estoque_aplicado` TINYINT(1) NOT NULL DEFAULT 0, `estoque_aplicado_em` DATETIME NULL,
      PRIMARY KEY (`id`), KEY `idx_compras_itens_compra` (`compra_id`))
      ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $conn->query("CREATE TABLE IF NOT EXISTS `{$p}compras_vinculos` (
      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT, `tipo` VARCHAR(16) NOT NULL,
      `chave` VARCHAR(190) NOT NULL, `destino_id` INT NOT NULL,
      `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`), UNIQUE KEY `uq_compras_vinculo` (`tipo`,`chave`))
      ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $conn->query("CREATE TABLE IF NOT EXISTS `{$p}compras_devolucoes` (
      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT, `codigo` VARCHAR(32) NOT NULL DEFAULT '',
      `uuid` VARCHAR(64) NULL, `tipo` VARCHAR(16) NOT NULL DEFAULT 'devolucao',
      `fornecedor_id` INT NULL, `fornecedor_nome` VARCHAR(255) NOT NULL DEFAULT '',
      `fornecedor_documento` VARCHAR(20) NOT NULL DEFAULT '', `compra_id` INT UNSIGNED NULL,
      `motivo` VARCHAR(255) NOT NULL DEFAULT '', `valor_total` DECIMAL(12,2) NOT NULL DEFAULT 0,
      `destino_credito` VARCHAR(20) NOT NULL DEFAULT 'credito',
      `status` VARCHAR(20) NOT NULL DEFAULT 'aberta', `usuarios_id` INT NULL,
      `observacoes` TEXT NULL, `confirmado_em` DATETIME NULL,
      `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`), UNIQUE KEY `uq_devolucoes_uuid` (`uuid`),
      KEY `idx_devolucoes_status` (`status`), KEY `idx_devolucoes_fornecedor` (`fornecedor_id`))
      ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $conn->query("CREATE TABLE IF NOT EXISTS `{$p}compras_devolucoes_itens` (
      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT, `devolucao_id` INT UNSIGNED NOT NULL,
      `produtos_id` INT NULL, `descricao` VARCHAR(255) NOT NULL,
      `quantidade` DECIMAL(12,3) NOT NULL DEFAULT 1, `quantidade_estoque` INT NOT NULL DEFAULT 0,
      `valor_unitario` DECIMAL(14,4) NOT NULL DEFAULT 0, `valor_total` DECIMAL(12,2) NOT NULL DEFAULT 0,
      `estoque_baixado` TINYINT(1) NOT NULL DEFAULT 0, `estoque_baixado_em` DATETIME NULL,
      PRIMARY KEY (`id`), KEY `idx_dev_itens_devolucao` (`devolucao_id`))
      ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $conn->query("CREATE TABLE IF NOT EXISTS `{$p}compras_creditos` (
      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT, `fornecedor_id` INT NULL,
      `fornecedor_nome` VARCHAR(255) NOT NULL DEFAULT '', `devolucao_id` INT UNSIGNED NULL,
      `tipo` VARCHAR(20) NOT NULL DEFAULT 'credito',
      `valor` DECIMAL(12,2) NOT NULL DEFAULT 0, `saldo` DECIMAL(12,2) NOT NULL DEFAULT 0,
      `status` VARCHAR(16) NOT NULL DEFAULT 'disponivel',
      `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`), KEY `idx_creditos_fornecedor` (`fornecedor_id`,`status`))
      ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $conn->query("CREATE TABLE IF NOT EXISTS `{$p}compras_creditos_usos` (
      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT, `credito_id` INT UNSIGNED NOT NULL,
      `compra_id` INT UNSIGNED NOT NULL, `valor` DECIMAL(12,2) NOT NULL DEFAULT 0,
      `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`), KEY `idx_credito_uso_compra` (`compra_id`))
      ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $conn->query("CREATE TABLE IF NOT EXISTS `{$p}compras_financeiro` (
      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT, `compra_id` INT UNSIGNED NULL,
      `devolucao_id` INT UNSIGNED NULL, `lancamento_id` INT NULL,
      `tipo` VARCHAR(12) NOT NULL DEFAULT 'despesa', `parcela` INT NOT NULL DEFAULT 1,
      `parcelas_total` INT NOT NULL DEFAULT 1, `valor` DECIMAL(12,2) NOT NULL DEFAULT 0,
      `vencimento` DATE NULL, `status` VARCHAR(16) NOT NULL DEFAULT 'pendente',
      `forma_pagamento` VARCHAR(40) NULL,
      `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`), KEY `idx_compras_fin_compra` (`compra_id`),
      KEY `idx_compras_fin_devolucao` (`devolucao_id`), KEY `idx_compras_fin_status` (`status`))
      ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $conn->query("CREATE TABLE IF NOT EXISTS `{$p}compras_historico` (
      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT, `entidade` VARCHAR(16) NOT NULL,
      `entidade_id` INT UNSIGNED NOT NULL, `evento` VARCHAR(40) NOT NULL,
      `detalhe` VARCHAR(500) NOT NULL DEFAULT '', `usuarios_id` INT NULL,
      `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`), KEY `idx_compras_hist` (`entidade`,`entidade_id`))
      ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    // Essenciais 2026-12-12: rascunho retomável da prévia e anexos
    // (XML da NF-e guardado + foto do comprovante).
    $conn->query("CREATE TABLE IF NOT EXISTS `{$p}compras_rascunhos` (
      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT, `uuid` VARCHAR(64) NOT NULL,
      `tipo` VARCHAR(16) NOT NULL DEFAULT 'nfe', `titulo` VARCHAR(190) NOT NULL DEFAULT '',
      `payload_json` MEDIUMTEXT NULL, `status` VARCHAR(16) NOT NULL DEFAULT 'aberto',
      `compra_id` INT UNSIGNED NULL, `usuarios_id` INT NULL,
      `usuario_nome` VARCHAR(120) NOT NULL DEFAULT '',
      `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`), UNIQUE KEY `uq_compras_rasc_uuid` (`uuid`),
      KEY `idx_compras_rasc_status` (`status`,`updated_at`))
      ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $conn->query("CREATE TABLE IF NOT EXISTS `{$p}compras_anexos` (
      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT, `compra_id` INT UNSIGNED NULL,
      `rascunho_uuid` VARCHAR(64) NULL, `tipo` VARCHAR(16) NOT NULL DEFAULT 'outro',
      `nome` VARCHAR(190) NOT NULL DEFAULT '', `mime` VARCHAR(80) NOT NULL DEFAULT '',
      `tamanho` INT NOT NULL DEFAULT 0, `hash` VARCHAR(64) NOT NULL DEFAULT '',
      `conteudo` MEDIUMBLOB NULL, `usuarios_id` INT NULL,
      `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`), KEY `idx_compras_anexos_compra` (`compra_id`),
      KEY `idx_compras_anexos_rasc` (`rascunho_uuid`),
      UNIQUE KEY `uq_compras_anexos_hash` (`compra_id`,`hash`))
      ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $colunas = [
        'compras' => ['estornado_em' => 'DATETIME NULL',
            'estornado_motivo' => "VARCHAR(500) NOT NULL DEFAULT ''",
            'conferencia_status' => "VARCHAR(24) NOT NULL DEFAULT ''"],
        'compras_itens' => ['quantidade_recebida' => 'DECIMAL(12,3) NULL',
            'serializado' => 'TINYINT(1) NOT NULL DEFAULT 0',
            'seriais_json' => 'TEXT NULL',
            'equipamentos_json' => 'TEXT NULL',
            'estoque_estornado' => 'TINYINT(1) NOT NULL DEFAULT 0'],
        'compras_creditos_usos' => ['estornado' => 'TINYINT(1) NOT NULL DEFAULT 0'],
    ];
    foreach ($colunas as $tabela => $defs) {
        $existentes = [];
        if ($res = @$conn->query("SHOW COLUMNS FROM `{$p}{$tabela}`")) {
            while ($row = $res->fetch_assoc()) $existentes[strtolower((string)$row['Field'])] = true;
        }
        foreach ($defs as $col => $def) {
            if (!isset($existentes[strtolower($col)])) {
                @$conn->query("ALTER TABLE `{$p}{$tabela}` ADD COLUMN `{$col}` {$def}");
            }
        }
    }
}

/** Configurações efetivas do Compras (central; padrões do manifesto). */
function comprasConfig(LocalDbAdapter $db, array $inst, array $ctx): array {
    $padrao = ['atualizar_custo' => true, 'margem_venda_pct' => 0,
        'exigir_fornecedor' => false, 'limite_lista' => 20,
        'gerar_conta_pagar' => true, 'parcelas_padrao' => 1,
        'vencimento_dias' => 30, 'forma_pagamento_padrao' => 'Boleto',
        'relatorios_ativos' => true,
        // IA da notinha: a chave NUNCA entra aqui (só se está
        // configurada); o claro só em comprasIaConfig, no servidor.
        'ia_ativa' => false, 'ia_provedor' => 'gemini',
        'ia_modelo' => 'gemini-2.5-flash', 'ia_chave_configurada' => false];
    try {
        $slug = (string)($ctx['module_slug'] ?? '') ?: 'mapos-compras';
        $row = function_exists('moduleConfigModuleRow') ? moduleConfigModuleRow($db, $slug) : null;
        if ($row) {
            [, $values] = moduleConfigEffective($db, $inst, $row);
            foreach ($padrao as $k => $v) {
                if ($k === 'ia_chave_configurada') continue;
                if (array_key_exists($k, (array)$values)) $padrao[$k] = $values[$k];
            }
            $padrao['ia_chave_configurada'] =
                (($values['ia_chave_api'] ?? '') !== '');
            // Chave única de IA (Integrações Externas → Google
            // Gemini): configurada lá também conta aqui.
            if (!$padrao['ia_chave_configurada']
                    && function_exists('moduleConfigStoredValues')) {
                $integ = moduleConfigStoredValues($db,
                    (int)($inst['id'] ?? $ctx['installation_id'] ?? 0),
                    'mapos-integracoes-externas');
                $padrao['ia_chave_configurada'] =
                    is_string($integ['gemini_api_key'] ?? null)
                    && $integ['gemini_api_key'] !== '';
            }
        }
    } catch (Throwable $e) { /* central ilegível: valem os padrões */ }
    $padrao['atualizar_custo'] = !empty($padrao['atualizar_custo']);
    $padrao['exigir_fornecedor'] = !empty($padrao['exigir_fornecedor']);
    $padrao['gerar_conta_pagar'] = !empty($padrao['gerar_conta_pagar']);
    $padrao['relatorios_ativos'] = !empty($padrao['relatorios_ativos']);
    $padrao['margem_venda_pct'] = max(0, min(1000, (float)$padrao['margem_venda_pct']));
    $padrao['limite_lista'] = max(5, min(100, (int)$padrao['limite_lista']));
    $padrao['parcelas_padrao'] = max(1, min(12, (int)$padrao['parcelas_padrao']));
    $padrao['vencimento_dias'] = max(0, min(365, (int)$padrao['vencimento_dias']));
    $padrao['ia_ativa'] = !empty($padrao['ia_ativa']);
    $padrao['ia_provedor'] = trim((string)$padrao['ia_provedor']) ?: 'gemini';
    $padrao['ia_modelo'] = trim((string)$padrao['ia_modelo']) ?: 'gemini-2.5-flash';
    $padrao['ia_chave_configurada'] = !empty($padrao['ia_chave_configurada']);
    return $padrao;
}

/**
 * Config da IA com a chave decifrada — SÓ p/ chamar o provedor no
 * servidor do Painel. Nunca devolver este array p/ tela/API.
 */
function comprasIaConfig(LocalDbAdapter $db, array $cfg, array $inst,
        array $ctx, array $config): array {
    $chave = function_exists('moduleConfigSecretValue')
        ? moduleConfigSecretValue($db, $cfg, (int)($inst['id'] ?? $ctx['installation_id'] ?? 0),
            'mapos-compras', 'ia_chave_api')
        : '';
    $ativa = !empty($config['ia_ativa']);
    $modelo = (string)($config['ia_modelo'] ?? 'gemini-2.5-flash');
    // Chave única de IA: sem chave própria, usa a do módulo
    // Integrações Externas (Google Gemini) pelo Painel — sem duplicar.
    if ($chave === '' && function_exists('integracoesGeminiConfig')) {
        $gemini = integracoesGeminiConfig($db, $cfg,
            (int)($inst['id'] ?? $ctx['installation_id'] ?? 0));
        if (($gemini['chave'] ?? '') !== '') {
            $chave = (string)$gemini['chave'];
            $ativa = $ativa || !empty($gemini['ligado']);
            if (trim((string)($gemini['modelo'] ?? '')) !== '') {
                $modelo = (string)$gemini['modelo'];
            }
        }
    }
    return ['ativa' => $ativa,
        'provedor' => (string)($config['ia_provedor'] ?? 'gemini'),
        'modelo' => $modelo,
        'chave' => $chave];
}

function moduleApiCompras(LocalDbAdapter $db, array $cfg, array $ctx, string $route, string $method, array $body, array $query): ?array {
    if (!str_starts_with($route, 'compras/')) return null;
    $slug = (string)($ctx['module_slug'] ?? '');
    if ($slug !== '' && $slug !== 'mapos-compras') {
        return [403, ['code' => 'FORBIDDEN', 'message' => 'Rotas compras/* são do módulo Compras.']];
    }
    $metodos = [
        'compras/listar' => ['GET'], 'compras/detalhe' => ['GET'],
        'compras/nfe_previa' => ['POST'], 'compras/confirmar' => ['POST'],
        'compras/manual' => ['POST'], 'compras/aplicar_estoque' => ['POST'],
        'compras/fornecedores' => ['GET'], 'compras/produtos' => ['GET'],
        'compras/fornecedor_cadastrar' => ['POST'], 'compras/produto_cadastrar' => ['POST'],
        'compras/financeiro' => ['GET'], 'compras/financeiro_gerar' => ['POST'],
        'compras/creditos' => ['GET'],
        'compras/devolucoes/listar' => ['GET'], 'compras/devolucoes/detalhe' => ['GET'],
        'compras/devolucoes/criar' => ['POST'], 'compras/devolucoes/confirmar' => ['POST'],
        'compras/devolucoes/cancelar' => ['POST'],
        'compras/relatorios' => ['GET'], 'compras/config' => ['GET'],
        'compras/texto_previa' => ['POST'],
        'compras/foto_ia_previa' => ['POST'], 'compras/ia_testar' => ['POST'],
        // Essenciais 2026-12-12.
        'compras/rascunho_salvar' => ['POST'], 'compras/rascunhos' => ['GET'],
        'compras/rascunho' => ['GET'], 'compras/rascunho_descartar' => ['POST'],
        'compras/anexo_salvar' => ['POST'], 'compras/anexos' => ['GET'],
        'compras/anexo' => ['GET'], 'compras/conferencia' => ['POST'],
        'compras/gerar_equipamentos' => ['POST'], 'compras/estornar' => ['POST'],
        'compras/exportar' => ['GET'],
    ];
    if (!isset($metodos[$route])) {
        return [404, ['code' => 'NOT_FOUND', 'message' => 'Rota de Compras não encontrada.']];
    }
    if (!in_array($method, $metodos[$route], true)) {
        return [405, ['code' => 'METHOD_NOT_ALLOWED', 'message' => 'Use ' . implode(' ou ', $metodos[$route]) . ' nesta rota.']];
    }
    $st = $db->prepare('SELECT * FROM ext_installations WHERE id = ? LIMIT 1');
    $instId = (int)($ctx['installation_id'] ?? 0);
    $st->bind_param('i', $instId);
    $st->execute();
    $inst = $st->get_result()->fetch_assoc() ?: [];
    $st->close();
    $ctxFull = array_merge($ctx, $inst);
    $conn = baseDbConnection($inst);
    if (!$conn) return [502, ['code' => 'BASE_DB_UNREACHABLE', 'message' => 'Banco da base inacessível ao Painel (verifique caminho da base em Ambientes).']];
    $p = sanitizeMaposTablePrefix(getMaposTablePrefix($db));
    $usuarioId = (int)($body['usuario_id'] ?? $query['usuario_id'] ?? 0);
    $usuarioNome = mb_substr(trim((string)($body['usuario_nome'] ?? $query['usuario_nome'] ?? '')), 0, 120);
    $err = fn(string $msg, int $status = 422) => [$status, ['code' => 'VALIDATION', 'message' => $msg]];
    $config = comprasConfig($db, $inst, $ctx);
    $formasPagamento = ['Dinheiro', 'Pix', 'Boleto', 'Cartão de Crédito', 'Cartão de Débito',
        'Cheque', 'Cheque Pré-datado', 'Depósito', 'Transferência DOC', 'Transferência TED', 'Promissória'];
    // Permissões por ação (essenciais 2026-12-12): lançar (prévia/
    // rascunho/manual) ≠ confirmar (estoque+financeiro) ≠ estornar.
    $perm = fn(string $codigo): bool => inventarioUsuarioTemPermissao($conn, $usuarioId, $codigo);
    $podeVer = $perm('pmCompras') || $perm('pmComprasLancar') || $perm('pmComprasConfirmar')
        || $perm('pmComprasAdmin');
    $podeLancar = $perm('pmComprasLancar');
    $podeConfirmar = $perm('pmComprasConfirmar');
    $podeAdmin = $perm('pmComprasAdmin');
    $podeEstornar = $perm('pmComprasEstornar');
    $podeExportar = $perm('pmComprasExportar');
    $negado = fn(string $codigo) => $err('Esta ação exige a permissão ' . $codigo
        . '. Peça a um administrador para liberar no grupo do usuário.', 403);

    // ---- helpers locais ----
    $one = function (string $sql, array $params = []) use ($conn): ?array {
        $st = $conn->prepare($sql);
        if (!$st) return null;
        if ($params) { $t = ''; foreach ($params as $v) $t .= is_int($v) ? 'i' : 's'; $st->bind_param($t, ...$params); }
        $st->execute(); $row = $st->get_result()->fetch_assoc(); $st->close();
        return $row ?: null;
    };
    $all = function (string $sql, array $params = []) use ($conn): array {
        $st = $conn->prepare($sql);
        if (!$st) return [];
        if ($params) { $t = ''; foreach ($params as $v) $t .= is_int($v) ? 'i' : 's'; $st->bind_param($t, ...$params); }
        $st->execute(); $rows = []; $res = $st->get_result();
        while ($r = $res->fetch_assoc()) $rows[] = $r;
        $st->close(); return $rows;
    };
    $exec = function (string $sql, array $params = []) use ($conn): int {
        $st = $conn->prepare($sql);
        if (!$st) return 0;
        if ($params) { $t = ''; foreach ($params as $v) $t .= is_int($v) ? 'i' : (is_float($v) ? 'd' : 's'); $st->bind_param($t, ...$params); }
        $st->execute(); $id = (int)$conn->insert_id; $st->close();
        return $id;
    };
    $historico = function (string $entidade, int $id, string $evento, string $detalhe = '') use ($exec, $p, $usuarioId): void {
        $exec("INSERT INTO `{$p}compras_historico` (entidade, entidade_id, evento, detalhe, usuarios_id) VALUES (?,?,?,?,?)",
            [$entidade, $id, $evento, mb_substr($detalhe, 0, 500), $usuarioId ?: null]);
    };
    $vinculoGet = function (string $tipo, string $chave) use ($one, $p): ?int {
        if ($chave === '') return null;
        $row = $one("SELECT destino_id FROM `{$p}compras_vinculos` WHERE tipo = ? AND chave = ? LIMIT 1", [$tipo, $chave]);
        return $row ? (int)$row['destino_id'] : null;
    };
    $vinculoSet = function (string $tipo, string $chave, int $destinoId) use ($exec, $p): void {
        if ($chave === '' || $destinoId <= 0) return;
        $exec("INSERT INTO `{$p}compras_vinculos` (tipo, chave, destino_id) VALUES (?,?,?)
               ON DUPLICATE KEY UPDATE destino_id = VALUES(destino_id)",
            [$tipo, mb_substr($chave, 0, 190), $destinoId]);
    };
    $chaveProdutoVinculo = function (?int $fornecedorId, string $ean, string $codigo,
            string $descricao = ''): string {
        $ean = trim($ean); $codigo = trim($codigo);
        if ($ean !== '') return 'ean:' . $ean;
        if ($codigo !== '') return 'cod:' . (int)$fornecedorId . ':' . $codigo;
        // Notinha foto/IA costuma vir sem código: lembra pela
        // descrição normalizada do mesmo fornecedor.
        $desc = mb_strtolower(preg_replace('/\s+/', ' ', trim($descricao)) ?? '');
        if ($desc !== '') return 'desc:' . (int)$fornecedorId . ':' . hash('sha256', $desc);
        return '';
    };
    $resumoCompra = function (array $r): array {
        return ['id' => (int)$r['id'], 'codigo' => (string)$r['codigo'],
            'origem' => (string)$r['origem'], 'numero' => $r['numero'] !== null ? (string)$r['numero'] : null,
            'fornecedor' => (string)$r['fornecedor_nome'],
            'data' => $r['data_compra'] ?: ($r['data_emissao'] ? substr((string)$r['data_emissao'], 0, 10) : substr((string)$r['created_at'], 0, 10)),
            'valor_total' => round((float)$r['valor_total'], 2), 'status' => (string)$r['status']];
    };
    $detalheCompra = function (int $id) use ($one, $all, $p): ?array {
        $c = $one("SELECT * FROM `{$p}compras` WHERE id = ? LIMIT 1", [$id]);
        if (!$c) return null;
        foreach (['id', 'fornecedor_id', 'usuarios_id'] as $k) $c[$k] = $c[$k] === null ? null : (int)$c[$k];
        foreach (['valor_produtos', 'valor_desconto', 'valor_frete', 'valor_total', 'credito_abatido'] as $k) $c[$k] = round((float)$c[$k], 2);
        $itens = $all("SELECT * FROM `{$p}compras_itens` WHERE compra_id = ? ORDER BY id", [$id]);
        foreach ($itens as &$it) {
            foreach (['id', 'compra_id', 'produtos_id', 'quantidade_estoque'] as $k) $it[$k] = $it[$k] === null ? null : (int)$it[$k];
            foreach (['quantidade', 'valor_unitario', 'valor_total'] as $k) $it[$k] = round((float)$it[$k], 4);
            $it['produto_criado'] = !empty($it['produto_criado']);
            $it['estoque_aplicado'] = !empty($it['estoque_aplicado']);
            $it['quantidade_recebida'] = isset($it['quantidade_recebida']) && $it['quantidade_recebida'] !== null
                ? round((float)$it['quantidade_recebida'], 3) : null;
            $it['serializado'] = !empty($it['serializado']);
            $it['seriais'] = json_decode((string)($it['seriais_json'] ?? ''), true) ?: [];
            $it['equipamentos'] = json_decode((string)($it['equipamentos_json'] ?? ''), true) ?: [];
            unset($it['seriais_json'], $it['equipamentos_json']);
        }
        unset($it);
        $c['itens'] = $itens;
        $fin = $all("SELECT * FROM `{$p}compras_financeiro` WHERE compra_id = ? ORDER BY parcela, id", [$id]);
        foreach ($fin as &$f) {
            foreach (['id', 'compra_id', 'devolucao_id', 'lancamento_id', 'parcela', 'parcelas_total'] as $k) $f[$k] = $f[$k] === null ? null : (int)$f[$k];
            $f['valor'] = round((float)$f['valor'], 2);
        }
        unset($f);
        $c['financeiro'] = $fin;
        $c['historico'] = $all("SELECT evento, detalhe, usuarios_id, created_at FROM `{$p}compras_historico`
            WHERE entidade = 'compra' AND entidade_id = ? ORDER BY id DESC LIMIT 50", [$id]);
        $c['anexos'] = $all("SELECT id, tipo, nome, mime, tamanho, created_at
            FROM `{$p}compras_anexos` WHERE compra_id = ? ORDER BY id DESC", [$id]);
        return $c;
    };
    // Sincroniza status dos lançamentos pendentes com a base (baixa feita lá).
    $sincronizarFinanceiro = function (array $linhas) use ($db, $cfg, $ctxFull, $exec, $p): array {
        foreach ($linhas as &$f) {
            if (($f['status'] ?? '') === 'pendente' && !empty($f['lancamento_id'])) {
                $r = maposApiRequest($db, $cfg, $ctxFull, 'GET', 'lancamentos/' . (int)$f['lancamento_id']);
                $sit = (string)($r['data']['data']['situacao'] ?? '');
                if ($r['ok'] && in_array($sit, ['pendente', 'pago', 'vencido'], true) && $sit !== $f['status']) {
                    $exec("UPDATE `{$p}compras_financeiro` SET status = ? WHERE id = ?", [$sit, (int)$f['id']]);
                    $f['status'] = $sit;
                }
            }
        }
        unset($f);
        return $linhas;
    };
    // Gera conta a pagar/receber na base (idempotente pelas linhas locais).
    $gerarLancamentos = function (array $compraOuDev, string $tipo, float $valor, array $finBody)
            use ($db, $cfg, $ctxFull, $all, $exec, $p, $config, $formasPagamento, $historico, $usuarioNome): array {
        $isCompra = array_key_exists('chave_nfe', $compraOuDev)
            || ($compraOuDev['entidade'] ?? '') === 'compra';
        $entidade = $isCompra ? 'compra' : 'devolucao';
        $entId = (int)$compraOuDev['id'];
        $coluna = $isCompra ? 'compra_id' : 'devolucao_id';
        $existentes = $all("SELECT * FROM `{$p}compras_financeiro` WHERE `{$coluna}` = ? AND tipo = ?", [$entId, $tipo]);
        if ($existentes) return ['ok' => true, 'ja_gerado' => true, 'lancamentos' => $existentes, 'avisos' => []];
        if ($valor <= 0) return ['ok' => true, 'ja_gerado' => false, 'lancamentos' => [],
            'avisos' => ['Valor líquido zero (crédito abateu tudo): nenhum lançamento gerado.']];
        $parcelas = max(1, min(12, (int)($finBody['parcelas'] ?? $config['parcelas_padrao'])));
        $venc = trim((string)($finBody['vencimento'] ?? ''));
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $venc)) {
            $dias = max(0, min(365, (int)($finBody['vencimento_dias'] ?? $config['vencimento_dias'])));
            $venc = date('Y-m-d', strtotime('+' . $dias . ' days'));
        }
        $forma = trim((string)($finBody['forma_pagamento'] ?? $config['forma_pagamento_padrao']));
        if (!in_array($forma, $formasPagamento, true)) $forma = 'Boleto';
        // "Ja pago" na confirmacao: forma + data do pagamento geram o
        // lancamento ja baixado (pago=true + data_pagamento na base).
        // Parcelas > 1 nao combina com ja pago: vira 1 (nunca ignora
        // em silencio). Data invalida/ausente cai para hoje.
        $jaPago = !empty($finBody['ja_pago']) || !empty($finBody['pago_avista']);
        if ($jaPago) $parcelas = 1;
        $pagoAvista = $jaPago;
        $dataPagamento = trim((string)($finBody['data_pagamento'] ?? ''));
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $dataPagamento, $dm)
            || !checkdate((int)$dm[2], (int)$dm[3], (int)$dm[1])) {
            $dataPagamento = $jaPago && preg_match('/^\d{4}-\d{2}-\d{2}$/', $venc) ? $venc : date('Y-m-d');
        }
        if ($jaPago) $venc = $dataPagamento;
        $fornNome = mb_substr(trim((string)($compraOuDev['fornecedor_nome'] ?? '')) ?: 'Fornecedor', 0, 255);
        $descricao = pmDescricaoLancamento([
            'origem' => $isCompra ? 'Compra' : 'Devolução ao fornecedor',
            'numero' => (string)($compraOuDev['codigo'] ?? ('#' . $entId))
                . ($isCompra && !empty($compraOuDev['numero']) ? ' • NF-e nº ' . $compraOuDev['numero'] : ''),
            'forma' => $forma,
            // Parcela: a base sufixa "- Parcela i/n" em cada lançamento.
            'operador' => $usuarioNome,
            'contraparte' => $fornNome,
        ]);
        $payload = ['tipo' => $tipo, 'descricao' => $descricao,
            'cliente_fornecedor' => $fornNome, 'valor' => number_format($valor, 2, '.', ''),
            'data_vencimento' => $venc, 'parcelas' => $parcelas, 'forma_pagamento' => $forma,
            'observacoes' => '[Painel Master · Compras] ' . ucfirst($entidade) . ' #' . $entId
                . ($isCompra && !empty($compraOuDev['chave_nfe']) ? ' · chave NF-e ' . $compraOuDev['chave_nfe'] : '')
                . ' · gerado pelo módulo Compras.'];
        if (!empty($compraOuDev['fornecedor_id'])) $payload['cliente_id'] = (int)$compraOuDev['fornecedor_id'];
        if ($pagoAvista) { $payload['pago'] = true; $payload['data_pagamento'] = $dataPagamento; }
        $entrada = round((float)($finBody['entrada'] ?? 0), 2);
        if ($parcelas > 1 && $entrada > 0 && $entrada < $valor) {
            $payload['entrada'] = number_format($entrada, 2, '.', '');
            $payload['data_entrada'] = date('Y-m-d');
        }
        $r = maposApiRequest($db, $cfg, $ctxFull, 'POST', 'lancamentos', $payload);
        $criados = $r['data']['data'] ?? null;
        if (!$r['ok'] || !is_array($criados) || !$criados) {
            return ['ok' => false, 'ja_gerado' => false, 'lancamentos' => [],
                'avisos' => ['Conta ' . ($tipo === 'despesa' ? 'a pagar' : 'a receber')
                    . ' ainda não gerada na base (HTTP ' . $r['status'] . '). Use "Gerar financeiro" no detalhe para tentar de novo.']];
        }
        $linhas = [];
        foreach (array_values($criados) as $i => $l) {
            $status = (string)($l['situacao'] ?? 'pendente');
            $fid = $exec("INSERT INTO `{$p}compras_financeiro`
                (compra_id, devolucao_id, lancamento_id, tipo, parcela, parcelas_total, valor, vencimento, status, forma_pagamento)
                VALUES (?,?,?,?,?,?,?,?,?,?)",
                [$isCompra ? $entId : null, $isCompra ? null : $entId, (int)($l['id'] ?? 0) ?: null,
                 $tipo, $i + 1, count($criados), round((float)($l['valor_liquido'] ?? $l['valor'] ?? 0), 2),
                 ($l['data_vencimento'] ?? null) ?: $venc, $status, $forma]);
            $linhas[] = ['id' => $fid, 'lancamento_id' => (int)($l['id'] ?? 0), 'tipo' => $tipo,
                'parcela' => $i + 1, 'parcelas_total' => count($criados),
                'valor' => round((float)($l['valor_liquido'] ?? $l['valor'] ?? 0), 2),
                'vencimento' => $l['data_vencimento'] ?? $venc, 'status' => $status];
        }
        $historico($entidade, $entId, 'financeiro_gerado',
            ($tipo === 'despesa' ? 'Conta a pagar' : 'Conta a receber') . ': '
            . count($linhas) . ' lançamento(s), total R$ ' . number_format($valor, 2, ',', '.') . '.');
        return ['ok' => true, 'ja_gerado' => false, 'lancamentos' => $linhas, 'avisos' => []];
    };
    // Aplica entrada de estoque dos itens ainda não aplicados.
    $aplicarEstoqueCompra = function (int $compraId) use ($db, $cfg, $ctxFull, $all, $exec, $p, $historico): array {
        $itens = $all("SELECT * FROM `{$p}compras_itens` WHERE compra_id = ? AND estoque_aplicado = 0 ORDER BY id", [$compraId]);
        $avisos = []; $aplicados = 0;
        foreach ($itens as $it) {
            if (empty($it['produtos_id']) || (int)$it['quantidade_estoque'] <= 0) {
                $exec("UPDATE `{$p}compras_itens` SET estoque_aplicado = 1, estoque_aplicado_em = NOW() WHERE id = ?", [(int)$it['id']]);
                if (empty($it['produtos_id'])) $avisos[] = 'Item sem produto vinculado não entrou no estoque: ' . $it['descricao'];
                continue;
            }
            $r = maposApiRequest($db, $cfg, $ctxFull, 'POST',
                'produtos/' . (int)$it['produtos_id'] . '/estoque',
                ['quantidade' => (int)$it['quantidade_estoque']]);
            if (!$r['ok']) {
                $avisos[] = 'Estoque do item "' . $it['descricao'] . '" ainda não entrou (HTTP ' . $r['status']
                    . '). A compra ficou pendente de estoque: use "Aplicar estoque" para retomar sem duplicar.';
                continue;
            }
            $exec("UPDATE `{$p}compras_itens` SET estoque_aplicado = 1, estoque_aplicado_em = NOW() WHERE id = ?", [(int)$it['id']]);
            $aplicados++;
        }
        $restantes = $all("SELECT id FROM `{$p}compras_itens` WHERE compra_id = ? AND estoque_aplicado = 0", [$compraId]);
        $status = $restantes ? 'pendente_estoque' : 'confirmada';
        $exec("UPDATE `{$p}compras` SET status = ? WHERE id = ?", [$status, $compraId]);
        if ($aplicados) $historico('compra', $compraId, 'estoque_aplicado', $aplicados . ' item(ns) entraram no estoque.');
        return ['status' => $status, 'aplicados' => $aplicados, 'avisos' => $avisos];
    };
    $cadastrarFornecedor = function (array $f) use ($db, $cfg, $ctxFull): array {
        $nome = mb_substr(trim((string)($f['nome'] ?? '')), 0, 255);
        if ($nome === '') return ['ok' => false, 'erro' => 'Informe o nome do fornecedor.'];
        $cadastro = ['nome' => $nome, 'fornecedor' => true];
        $doc = nfeDigitos((string)($f['documento'] ?? ''));
        if ($doc !== '') $cadastro['documento'] = $doc;
        foreach (['telefone' => 20, 'celular' => 20, 'email' => 100] as $campo => $max) {
            $v = mb_substr(trim((string)($f[$campo] ?? '')), 0, $max);
            if ($v !== '') $cadastro[$campo] = $v;
        }
        $e = is_array($f['endereco'] ?? null) ? $f['endereco'] : [];
        $endereco = [];
        foreach (['cep' => 20, 'rua' => 70, 'numero' => 15, 'complemento' => 45,
                  'bairro' => 45, 'cidade' => 45, 'estado' => 20] as $campo => $max) {
            $v = mb_substr(trim((string)($e[$campo] ?? '')), 0, $max);
            if ($v !== '') $endereco[$campo] = $v;
        }
        if ($endereco) $cadastro['endereco'] = $endereco;
        $r = maposApiRequest($db, $cfg, $ctxFull, 'POST', 'clientes', $cadastro);
        $id = (int)($r['data']['data']['id'] ?? 0);
        if (!$r['ok'] || !$id) {
            return ['ok' => false, 'status' => $r['status'] >= 400 ? $r['status'] : 502,
                'erro' => 'Cadastro do fornecedor recusado pela base (HTTP ' . $r['status'] . ').', 'base_error' => $r['data']];
        }
        return ['ok' => true, 'id' => $id, 'nome' => $nome, 'documento' => $doc];
    };
    $cadastrarProduto = function (array $prod, float $custo) use ($db, $cfg, $ctxFull, $config): array {
        $descricao = mb_substr(trim((string)($prod['descricao'] ?? '')), 0, 80);
        if ($descricao === '') return ['ok' => false, 'erro' => 'Informe a descrição do produto novo.'];
        $precoVenda = isset($prod['preco_venda']) && (float)$prod['preco_venda'] > 0
            ? (float)$prod['preco_venda']
            : round($custo * (1 + $config['margem_venda_pct'] / 100), 2);
        $payload = ['descricao' => $descricao,
            'unidade' => mb_substr(trim((string)($prod['unidade'] ?? 'UN')) ?: 'UN', 0, 10),
            'preco_compra' => number_format(max(0, $custo), 2, '.', ''),
            'preco_venda' => number_format(max(0, $precoVenda), 2, '.', ''),
            'estoque' => 0, 'entrada' => true, 'saida' => true];
        $ean = trim((string)($prod['ean'] ?? $prod['codigo_barras'] ?? ''));
        if ($ean !== '') $payload['codigo_barras'] = mb_substr($ean, 0, 70);
        $r = maposApiRequest($db, $cfg, $ctxFull, 'POST', 'produtos', $payload);
        $id = (int)($r['data']['data']['id'] ?? 0);
        if (!$r['ok'] || !$id) {
            return ['ok' => false, 'status' => $r['status'] >= 400 ? $r['status'] : 502,
                'erro' => 'Cadastro do produto "' . $descricao . '" recusado pela base (HTTP ' . $r['status'] . ').',
                'base_error' => $r['data']];
        }
        return ['ok' => true, 'id' => $id, 'descricao' => $descricao];
    };
    // Resolve fornecedor conforme ação explícita (existente/cadastrar/sem).
    $resolverFornecedor = function (array $body, array $fornNota) use ($db, $cfg, $ctxFull, $cadastrarFornecedor, $vinculoGet, $vinculoSet, $config): array {
        $acao = (string)($body['fornecedor_acao'] ?? '');
        $doc = nfeDigitos((string)($fornNota['documento'] ?? ''));
        if ($acao === '' && !empty($body['fornecedor_id'])) $acao = 'existente';
        if (in_array($acao, ['existente', 'associar'], true)) {
            $id = (int)($body['fornecedor_id'] ?? 0);
            if (!$id) return ['ok' => false, 'erro' => 'Selecione o fornecedor cadastrado para vincular.'];
            $r = maposApiRequest($db, $cfg, $ctxFull, 'GET', 'clientes/' . $id);
            $nome = (string)($r['data']['data']['nome'] ?? $fornNota['nome'] ?? '');
            if ($doc !== '') $vinculoSet('fornecedor', 'doc:' . $doc, $id);
            return ['ok' => true, 'id' => $id, 'nome' => $nome, 'documento' => $doc, 'avisos' => []];
        }
        if ($acao === 'cadastrar') {
            if ($doc !== '') {
                $existente = nfeBuscarFornecedor($db, $cfg, $ctxFull, $doc);
                if ($existente) {
                    return ['ok' => false, 'status' => 409, 'code' => 'CONFLICT',
                        'erro' => 'Já existe cadastro com este documento: ' . $existente['nome']
                            . ' (#' . $existente['id'] . '). Vincule a ele em vez de duplicar.',
                        'fornecedor_existente' => $existente];
                }
            }
            $dados = array_merge($fornNota, is_array($body['fornecedor'] ?? null) ? $body['fornecedor'] : []);
            $res = $cadastrarFornecedor($dados);
            if (!$res['ok']) return $res;
            if ($doc !== '') $vinculoSet('fornecedor', 'doc:' . $doc, $res['id']);
            return ['ok' => true, 'id' => $res['id'], 'nome' => $res['nome'], 'documento' => $doc,
                'avisos' => ['Fornecedor cadastrado na base (#' . $res['id'] . ').']];
        }
        if ($acao === 'sem_fornecedor' || $acao === '') {
            if (!empty($config['exigir_fornecedor'])) {
                return ['ok' => false, 'erro' => 'Fornecedor obrigatório (configuração do módulo Compras). Vincule ou cadastre o fornecedor.'];
            }
            return ['ok' => true, 'id' => null, 'nome' => (string)($fornNota['nome'] ?? ''),
                'documento' => $doc, 'avisos' => ['Compra sem fornecedor vinculado (escolha do usuário).']];
        }
        return ['ok' => false, 'erro' => 'Escolha o que fazer com o fornecedor: vincular existente, cadastrar ou seguir sem vincular.'];
    };

    // ---- Essenciais 2026-12-12: helpers ----
    $exportarArquivo = function (string $nomeBase, array $cabecalho, array $linhas, string $formato): array {
        if ($formato === 'xls') {
            $x = fn($v): string => htmlspecialchars((string)$v, ENT_XML1 | ENT_QUOTES, 'UTF-8');
            $out = '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
                . '<?mso-application progid="Excel.Sheet"?>' . "\n"
                . '<Workbook xmlns="urn:schemas-microsoft-com:office:spreadsheet"'
                . ' xmlns:ss="urn:schemas-microsoft-com:office:spreadsheet"><Worksheet ss:Name="Dados"><Table>';
            $out .= '<Row>' . implode('', array_map(
                fn($c) => '<Cell><Data ss:Type="String">' . $x($c) . '</Data></Cell>', $cabecalho)) . '</Row>';
            foreach ($linhas as $linha) {
                $out .= '<Row>';
                foreach ($linha as $v) {
                    $out .= is_int($v) || is_float($v)
                        ? '<Cell><Data ss:Type="Number">' . $x(number_format((float)$v, 2, '.', '')) . '</Data></Cell>'
                        : '<Cell><Data ss:Type="String">' . $x($v ?? '') . '</Data></Cell>';
                }
                $out .= '</Row>';
            }
            $out .= '</Table></Worksheet></Workbook>';
            return ['nome' => $nomeBase . '.xls', 'mime' => 'application/vnd.ms-excel; charset=utf-8',
                'conteudo_base64' => base64_encode($out)];
        }
        $out = "\xEF\xBB\xBF" . implode(';', $cabecalho) . "\r\n";
        foreach ($linhas as $linha) {
            $out .= implode(';', array_map(fn($v) => str_replace([';', "\r", "\n"], [',', ' ', ' '],
                is_int($v) || is_float($v) ? number_format((float)$v, 2, ',', '.') : (string)($v ?? '')), $linha)) . "\r\n";
        }
        return ['nome' => $nomeBase . '.csv', 'mime' => 'text/csv; charset=utf-8',
            'conteudo_base64' => base64_encode($out)];
    };
    $salvarAnexo = function (?int $compraId, ?string $rascunhoUuid, string $tipo, string $nome,
            string $mime, string $conteudo) use ($one, $exec, $p, $usuarioId): array {
        $hash = hash('sha256', $conteudo);
        if ($compraId) {
            $ja = $one("SELECT id FROM `{$p}compras_anexos` WHERE compra_id = ? AND hash = ? LIMIT 1",
                [$compraId, $hash]);
            if ($ja) return ['id' => (int)$ja['id'], 'ja_existia' => true];
        }
        $aid = $exec("INSERT INTO `{$p}compras_anexos`
            (compra_id, rascunho_uuid, tipo, nome, mime, tamanho, hash, conteudo, usuarios_id)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)",
            [$compraId, $rascunhoUuid, $tipo, mb_substr($nome, 0, 190), $mime,
             strlen($conteudo), $hash, $conteudo, $usuarioId ?: null]);
        return ['id' => $aid, 'ja_existia' => false];
    };
    $equipamentosInstalado = function () use ($db, $instId): bool {
        try {
            $st = $db->prepare("SELECT d.id FROM ext_module_deployments d
                JOIN ext_modules m ON m.id = d.module_id
                WHERE d.installation_id = ? AND m.slug = 'mapos-equipamentos'
                  AND d.status = 'active' LIMIT 1");
            $st->bind_param('i', $instId);
            $st->execute();
            $ok = (bool)$st->get_result()->fetch_assoc();
            $st->close();
            return $ok;
        } catch (Throwable $e) { return false; }
    };
    // Item serializado -> 1 Equipamento por serial/IMEI (empresa, em
    // estoque, custo = unitário da compra). Idempotente pelo serial:
    // repetir reaproveita o equipamento existente.
    $gerarEquipamentosCompra = function (int $compraId) use ($conn, $p, $all, $one, $exec,
            $historico, $equipamentosInstalado, $usuarioId): array {
        $itens = $all("SELECT * FROM `{$p}compras_itens`
            WHERE compra_id = ? AND serializado = 1 ORDER BY id", [$compraId]);
        if (!$itens) return ['equipamentos' => [], 'avisos' => []];
        if (!$equipamentosInstalado()) {
            return ['equipamentos' => [], 'avisos' => ['Item serializado: módulo Equipamentos '
                . 'não instalado nesta base. Seriais guardados na compra; instale Equipamentos '
                . 'e use "Gerar equipamentos" no detalhe.']];
        }
        ensureEquipamentosSchema($conn, $p);
        $gerados = []; $avisos = [];
        foreach ($itens as $it) {
            $seriais = json_decode((string)($it['seriais_json'] ?? ''), true);
            $seriais = is_array($seriais) ? array_values(array_filter(array_map(
                fn($v) => mb_substr(trim((string)$v), 0, 70), $seriais))) : [];
            $jaGerados = json_decode((string)($it['equipamentos_json'] ?? ''), true);
            $jaGerados = is_array($jaGerados) ? $jaGerados : [];
            foreach ($seriais as $serial) {
                if (isset($jaGerados[$serial])) { $gerados[] = (int)$jaGerados[$serial]; continue; }
                $existente = null;
                try {
                    $existente = $one("SELECT e.idEquipamentos AS id FROM equipamentos e
                        LEFT JOIN `{$p}equipamentos_ext` x ON x.equipamento_id = e.idEquipamentos
                        WHERE e.num_serie = ? OR x.imei = ? LIMIT 1", [$serial, $serial]);
                } catch (Throwable $e) { $existente = null; }
                if ($existente) {
                    $jaGerados[$serial] = (int)$existente['id'];
                    $gerados[] = (int)$existente['id'];
                    $avisos[] = 'Serial ' . $serial . ' já tinha equipamento (#'
                        . (int)$existente['id'] . '): reaproveitado, sem duplicar.';
                    continue;
                }
                $ehImei = (bool)preg_match('/^\d{14,17}$/', $serial);
                $eid = equipGravarNativo($conn, null, [
                    'equipamento' => mb_substr((string)$it['descricao'], 0, 150),
                    'num_serie' => $ehImei ? null : $serial,
                    'descricao' => 'Compra #' . $compraId . ' · ' . $it['descricao'],
                    'clientes_id' => null,
                ]);
                if (!$eid) { $avisos[] = 'Equipamento do serial ' . $serial . ' não criado na base.'; continue; }
                equipGravarExt($conn, $p, $eid, [
                    'proprietario_tipo' => 'empresa', 'tipo' => 'outro',
                    'imei' => $ehImei ? $serial : null, 'status' => 'em_estoque',
                    'custo_centavos' => (int)round((float)$it['valor_unitario'] * 100),
                    'produto_id' => !empty($it['produtos_id']) ? (int)$it['produtos_id'] : null,
                    'observacoes' => 'Gerado pela compra #' . $compraId . ' (item serializado).',
                ]);
                if (function_exists('equipVincular')) {
                    equipVincular($conn, $p, $eid, 'compra', $compraId, 'compra', $usuarioId ?: null);
                }
                if (function_exists('equipHistorico')) {
                    equipHistorico($conn, $p, $eid, 'criado',
                        'Equipamento gerado pela compra #' . $compraId . ' (serial ' . $serial . ').',
                        $usuarioId ?: null);
                }
                $jaGerados[$serial] = $eid;
                $gerados[] = $eid;
            }
            $exec("UPDATE `{$p}compras_itens` SET equipamentos_json = ? WHERE id = ?",
                [json_encode($jaGerados, JSON_UNESCAPED_UNICODE), (int)$it['id']]);
        }
        if ($gerados) {
            $historico('compra', $compraId, 'equipamentos_gerados',
                count($gerados) . ' equipamento(s) de itens serializados: #'
                . implode(', #', $gerados) . '.');
        }
        return ['equipamentos' => $gerados, 'avisos' => $avisos];
    };

    // Monta a prévia editável (XML e foto/IA usam o mesmo formato):
    // fornecedor existente/vinculado lembrado, produto sugerido por
    // vínculo lembrado ou casamento, crédito do fornecedor, avisos.
    $montarPrevia = function (array $nota, array $fornecedor, array $itensNota,
            array $avisos, ?array $jaImportada, string $layout)
            use ($db, $cfg, $ctxFull, $one, $p, $vinculoGet, $chaveProdutoVinculo, $resumoCompra): array {
        $docForn = (string)($fornecedor['documento'] ?? '');
        $existente = null;
        $vinculadoId = $docForn !== '' ? $vinculoGet('fornecedor', 'doc:' . $docForn) : null;
        if ($vinculadoId) {
            $r = maposApiRequest($db, $cfg, $ctxFull, 'GET', 'clientes/' . $vinculadoId);
            if ($r['ok']) $existente = ['id' => $vinculadoId,
                'nome' => (string)($r['data']['data']['nome'] ?? ''), 'documento' => $docForn,
                'fornecedor' => !empty($r['data']['data']['fornecedor']), 'via' => 'vinculo'];
        }
        if (!$existente) $existente = nfeBuscarFornecedor($db, $cfg, $ctxFull, $docForn);
        // Sem documento, tenta casar pelo nome lido (foto/IA): só
        // sugere se houver um cadastro com o mesmo nome exato.
        if (!$existente && $docForn === '' && trim((string)($fornecedor['nome'] ?? '')) !== '') {
            $r = maposApiRequest($db, $cfg, $ctxFull, 'GET',
                'clientes?por_pagina=20&busca=' . urlencode(mb_substr(trim((string)$fornecedor['nome']), 0, 80)));
            $lista = $r['data']['data'] ?? null;
            if ($r['ok'] && is_array($lista)) {
                $nomeNorm = mb_strtolower(trim((string)$fornecedor['nome']));
                foreach ($lista as $c) {
                    if (is_array($c) && mb_strtolower(trim((string)($c['nome'] ?? ''))) === $nomeNorm) {
                        $existente = ['id' => (int)$c['id'], 'nome' => (string)$c['nome'],
                            'documento' => (string)($c['documento'] ?? ''),
                            'fornecedor' => !empty($c['fornecedor']), 'via' => 'nome'];
                        break;
                    }
                }
            }
        }
        $itens = [];
        foreach ($itensNota as $i => $it) {
            $sugerido = null;
            $chaveVinc = $chaveProdutoVinculo($existente['id'] ?? null,
                (string)($it['ean'] ?? ''), (string)($it['codigo'] ?? ''),
                (string)($it['descricao'] ?? ''));
            $prodVinc = $chaveVinc !== '' ? $vinculoGet('produto', $chaveVinc) : null;
            if ($prodVinc) {
                $r = maposApiRequest($db, $cfg, $ctxFull, 'GET', 'produtos/' . $prodVinc);
                if ($r['ok']) $sugerido = ['id' => $prodVinc,
                    'descricao' => (string)($r['data']['data']['descricao'] ?? ''), 'via' => 'vinculo'];
            }
            if (!$sugerido && trim((string)($it['descricao'] ?? '')) !== '') {
                $match = nfeCasarProduto($db, $cfg, $ctxFull, $it);
                if ($match) $sugerido = ['id' => $match['id'], 'descricao' => $match['descricao'], 'via' => $match['via']];
            }
            $it['indice'] = $i;
            $it['produto_sugerido'] = $sugerido;
            $it['acao_sugerida'] = $sugerido ? 'vincular' : 'cadastrar';
            if ((float)($it['quantidade'] ?? 0) > 0
                    && abs((float)$it['quantidade'] - round((float)$it['quantidade'])) > 0.0001) {
                $avisos[] = 'Item "' . $it['descricao'] . '" tem quantidade fracionada ('
                    . $it['quantidade'] . '): o estoque da base é inteiro e a entrada será arredondada.';
            }
            $itens[] = $it;
        }
        if (!$existente) $avisos[] = 'Fornecedor ainda não cadastrado: escolha cadastrar na hora ou vincular a um cadastro existente.';
        $credito = 0.0;
        if (!empty($existente['id'])) {
            $row = $one("SELECT COALESCE(SUM(saldo),0) s FROM `{$p}compras_creditos`
                         WHERE fornecedor_id = ? AND status IN ('disponivel','parcial')", [(int)$existente['id']]);
            $credito = round((float)($row['s'] ?? 0), 2);
        }
        return ['somente_chave' => false, 'layout' => $layout, 'nota' => $nota,
            'fornecedor' => $fornecedor, 'fornecedor_existente' => $existente,
            'itens' => $itens, 'valor_total' => $nota['valor_total'] ?? 0,
            'ja_importada' => $jaImportada ? $resumoCompra($jaImportada) : null,
            'credito_disponivel' => $credito, 'avisos' => $avisos];
    };

    try {
    ensureComprasSchema($conn, $p);
    switch ($route) {
    case 'compras/config': {
        if (!$podeVer) return $negado('pmCompras');
        return [200, ['config' => $config, 'usuario' => [
            'id' => $usuarioId, 'nome' => $usuarioNome, 'pode_ver' => $podeVer,
            'pode_lancar' => $podeLancar, 'pode_confirmar' => $podeConfirmar,
            'pode_admin' => $podeAdmin, 'pode_estornar' => $podeEstornar,
            'pode_exportar' => $podeExportar]]];
    }
    case 'compras/listar': {
        if (!$podeVer) return $negado('pmCompras');
        // RESUMIDO: só últimos registros (fornecedor, número, data,
        // total, status). Detalhe completo só em compras/detalhe.
        $limite = max(1, min(100, (int)($query['limite'] ?? $config['limite_lista'])));
        $where = []; $params = [];
        if (!empty($query['status'])) { $where[] = 'status = ?'; $params[] = (string)$query['status']; }
        if (!empty($query['busca'])) {
            $where[] = '(fornecedor_nome LIKE ? OR numero LIKE ? OR codigo LIKE ? OR chave_nfe = ?)';
            $b = '%' . (string)$query['busca'] . '%';
            array_push($params, $b, $b, $b, nfeDigitos((string)$query['busca']));
        }
        $sql = "SELECT id, codigo, origem, numero, fornecedor_nome, data_compra, data_emissao,
                       valor_total, status, created_at FROM `{$p}compras`"
             . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
             . " ORDER BY id DESC LIMIT {$limite}";
        $rows = array_map($resumoCompra, $all($sql, $params));
        return [200, ['compras' => $rows, 'limite' => $limite]];
    }
    case 'compras/detalhe': {
        if (!$podeVer) return $negado('pmCompras');
        $id = (int)($query['id'] ?? $body['id'] ?? 0);
        $compra = $id ? $detalheCompra($id) : null;
        if (!$compra) return $err('Compra não encontrada nesta base. Atualize a lista e tente de novo.', 404);
        $compra['financeiro'] = $sincronizarFinanceiro($compra['financeiro']);
        return [200, ['compra' => $compra]];
    }
    case 'compras/fornecedores': {
        if (!$podeVer) return $negado('pmCompras');
        $busca = trim((string)($query['busca'] ?? ''));
        $path = 'clientes?pagina=1&por_pagina=20' . ($busca !== '' ? '&busca=' . urlencode($busca) : '');
        $r = maposApiRequest($db, $cfg, $ctxFull, 'GET', $path);
        if (!$r['ok']) return [502, ['code' => 'MAPOS_API_ERROR', 'message' => 'Falha ao buscar fornecedores na base (HTTP ' . $r['status'] . ').']];
        $lista = [];
        foreach ((array)($r['data']['data'] ?? []) as $c) {
            $lista[] = ['id' => (int)($c['id'] ?? 0), 'nome' => (string)($c['nome'] ?? ''),
                'documento' => (string)($c['documento'] ?? ''),
                'telefone' => (string)($c['celular'] ?? '') !== '' ? (string)$c['celular'] : (string)($c['telefone'] ?? ''),
                'fornecedor' => !empty($c['fornecedor'])];
        }
        // Fornecedores primeiro, sem esconder cliente que também fornece.
        usort($lista, fn($a, $b) => ($b['fornecedor'] <=> $a['fornecedor']));
        return [200, ['fornecedores' => $lista, 'busca' => $busca]];
    }
    case 'compras/produtos': {
        if (!$podeVer) return $negado('pmCompras');
        $busca = trim((string)($query['busca'] ?? ''));
        $path = 'produtos?pagina=1&por_pagina=20' . ($busca !== '' ? '&busca=' . urlencode($busca) : '');
        $r = maposApiRequest($db, $cfg, $ctxFull, 'GET', $path);
        if (!$r['ok']) return [502, ['code' => 'MAPOS_API_ERROR', 'message' => 'Falha ao buscar produtos na base (HTTP ' . $r['status'] . ').']];
        $lista = [];
        foreach ((array)($r['data']['data'] ?? []) as $pr) {
            $lista[] = ['id' => (int)($pr['id'] ?? 0),
                'descricao' => (string)($pr['descricao'] ?? ''),
                'codigo_barras' => (string)($pr['codigo_barras'] ?? ''),
                'preco_compra' => (float)($pr['preco_compra'] ?? 0),
                'preco_venda' => (float)($pr['preco_venda'] ?? 0),
                'estoque' => isset($pr['estoque']) ? (float)$pr['estoque'] : null];
        }
        return [200, ['produtos' => $lista, 'busca' => $busca]];
    }
    case 'compras/fornecedor_cadastrar': {
        if (!$podeLancar) return $negado('pmComprasLancar');
        $res = $cadastrarFornecedor($body);
        if (!$res['ok']) return [$res['status'] ?? 422, ['code' => 'VALIDATION', 'message' => $res['erro'], 'base_error' => $res['base_error'] ?? null]];
        if (!empty($res['documento'])) $vinculoSet('fornecedor', 'doc:' . $res['documento'], $res['id']);
        return [201, ['fornecedor' => ['id' => $res['id'], 'nome' => $res['nome'], 'documento' => $res['documento']]]];
    }
    case 'compras/produto_cadastrar': {
        if (!$podeLancar) return $negado('pmComprasLancar');
        $res = $cadastrarProduto($body, (float)($body['preco_compra'] ?? $body['valor_unitario'] ?? 0));
        if (!$res['ok']) return [$res['status'] ?? 422, ['code' => 'VALIDATION', 'message' => $res['erro'], 'base_error' => $res['base_error'] ?? null]];
        return [201, ['produto' => ['id' => $res['id'], 'descricao' => $res['descricao']]]];
    }
    case 'compras/nfe_previa': {
        if (!$podeLancar) return $negado('pmComprasLancar');
        $chaveInformada = trim((string)($body['chave_acesso'] ?? ''));
        $xmlB64 = (string)($body['xml_base64'] ?? '');
        // Colar XML em texto (além do upload): mesmo parser/caminho.
        if ($xmlB64 === '' && trim((string)($body['xml_texto'] ?? '')) !== '') {
            $xmlB64 = base64_encode((string)$body['xml_texto']);
        }
        $avisos = [];
        if ($xmlB64 === '') {
            if ($chaveInformada === '') return $err('Envie o XML da NF-e ou informe a chave de acesso.');
            $parsed = nfeChaveParse($chaveInformada);
            if (!$parsed['ok']) return $err($parsed['erro']);
            $ja = $one("SELECT id, codigo, numero, fornecedor_nome, data_compra, data_emissao, valor_total, status, origem, created_at
                        FROM `{$p}compras` WHERE chave_nfe = ? LIMIT 1", [$parsed['chave']]);
            return [200, ['somente_chave' => true,
                'nota' => ['chave' => $parsed['chave'], 'numero' => $parsed['numero'], 'serie' => $parsed['serie'],
                    'modelo' => $parsed['modelo'], 'uf' => $parsed['uf'], 'ano_mes' => $parsed['ano_mes']],
                'fornecedor' => ['documento' => $parsed['cnpj_emitente'], 'nome' => ''],
                'fornecedor_existente' => nfeBuscarFornecedor($db, $cfg, $ctxFull, $parsed['cnpj_emitente']),
                'itens' => [], 'valor_total' => 0, 'ja_importada' => $ja ? $resumoCompra($ja) : null,
                'avisos' => ['Só com a chave não é possível baixar o XML da SEFAZ: isso exige certificado digital do destinatário e manifestação. Envie o XML da nota para completar fornecedor e itens.']]];
        }
        $xml = base64_decode($xmlB64, true);
        if ($xml === false) return $err('XML enviado não é base64 válido.');
        $nfe = comprasParseXml($xml);
        if (!$nfe['ok']) return $err($nfe['erro']);
        if ($chaveInformada !== '') {
            $parsed = nfeChaveParse($chaveInformada);
            if (!$parsed['ok']) return $err($parsed['erro']);
            if (!empty($nfe['nota']['chave']) && $parsed['chave'] !== $nfe['nota']['chave']) {
                return $err('A chave informada não é a chave deste XML. Confira os dois.');
            }
        }
        $chave = (string)($nfe['nota']['chave'] ?? '');
        $ja = $chave !== '' ? $one("SELECT id, codigo, numero, fornecedor_nome, data_compra, data_emissao, valor_total, status, origem, created_at
            FROM `{$p}compras` WHERE chave_nfe = ? LIMIT 1", [$chave]) : null;
        if ($ja) $avisos[] = 'Esta NF-e já foi importada como compra ' . $ja['codigo']
            . ': confirmar de novo não duplica estoque nem conta a pagar.';
        return [200, $montarPrevia($nfe['nota'], $nfe['fornecedor'], $nfe['itens'],
            $avisos, $ja, (string)($nfe['layout'] ?? 'nfe'))];
    }
    case 'compras/confirmar':
    case 'compras/manual': {
        if (!$podeConfirmar) return $negado('pmComprasConfirmar');
        // Confirmação única (NF-e ou manual): re-lê o XML no Painel
        // (dados da nota não vêm da tela), resolve fornecedor e CADA
        // item (vincular existente / cadastrar novo / ignorar), grava
        // compra+itens, dá entrada no estoque, abate crédito do
        // fornecedor se pedido e gera a conta a pagar. Idempotente
        // pela chave da NF-e ou pelo uuid da compra manual.
        // foto_ia confirma pelo mesmo caminho da manual (itens já
        // conferidos/editados na prévia), com origem própria e a
        // foto guardada como anexo (rascunho_uuid da prévia).
        $origem = in_array(($body['origem'] ?? ''), ['nfe', 'manual', 'foto_ia'], true)
            ? (string)$body['origem']
            : ($route === 'compras/manual' ? 'manual' : 'nfe');
        $uuid = mb_substr(trim((string)($body['uuid'] ?? '')), 0, 64);
        $nota = ['chave' => '', 'numero' => null, 'serie' => null, 'modelo' => null,
            'data_emissao' => null, 'valor_total' => 0.0, 'valor_produtos' => 0.0,
            'valor_desconto' => 0.0, 'valor_frete' => 0.0];
        $fornNota = ['nome' => '', 'documento' => ''];
        $itensNota = []; $xmlHash = null; $avisos = []; $xmlConteudo = null;
        if ($origem === 'nfe') {
            $xml = base64_decode((string)($body['xml_base64'] ?? ''), true);
            if (($xml === false || $xml === '') && trim((string)($body['xml_texto'] ?? '')) !== '') {
                $xml = (string)$body['xml_texto'];
            }
            if ($xml === false || $xml === '') return $err('Envie o XML da NF-e para confirmar (só a chave não traz os itens).');
            $nfe = comprasParseXml($xml);
            if (!$nfe['ok']) return $err($nfe['erro']);
            $nota = $nfe['nota']; $fornNota = $nfe['fornecedor']; $itensNota = $nfe['itens'];
            $xmlHash = hash('sha256', $xml); $xmlConteudo = $xml;
            if (!empty($nota['chave'])) {
                $ja = $one("SELECT id FROM `{$p}compras` WHERE chave_nfe = ? LIMIT 1", [(string)$nota['chave']]);
                if ($ja) {
                    return [200, ['compra' => $detalheCompra((int)$ja['id']), 'ja_importada' => true,
                        'avisos' => ['Esta NF-e já estava importada: nada foi duplicado (estoque e conta a pagar intactos).']]];
                }
            }
        } else {
            if ($uuid === '') return $err('Compra manual/foto exige uuid (idempotência): gere um na tela e repita o mesmo em caso de falha.');
            $ja = $one("SELECT id FROM `{$p}compras` WHERE uuid = ? LIMIT 1", [$uuid]);
            if ($ja) {
                return [200, ['compra' => $detalheCompra((int)$ja['id']), 'ja_importada' => true,
                    'avisos' => ['Esta compra manual já estava registrada: nada foi duplicado.']]];
            }
            $fornNota = ['nome' => trim((string)($body['fornecedor_nome'] ?? '')),
                'documento' => nfeDigitos((string)($body['fornecedor_documento'] ?? ''))];
            $nota['numero'] = trim((string)($body['numero'] ?? '')) ?: null;
            $dataCompra = trim((string)($body['data_compra'] ?? ''));
            $nota['data_emissao'] = preg_match('/^\d{4}-\d{2}-\d{2}$/', $dataCompra) ? $dataCompra . ' 00:00:00' : date('Y-m-d H:i:s');
            $nota['valor_desconto'] = max(0, (float)($body['valor_desconto'] ?? 0));
            $nota['valor_frete'] = max(0, (float)($body['valor_frete'] ?? 0));
            $nota['serie'] = trim((string)($body['serie'] ?? '')) ?: null;
            // Total declarado da notinha (foto/IA): vale p/ conta a
            // pagar; divergência da soma vira aviso, nunca silêncio.
            $nota['valor_total'] = max(0, (float)($body['valor_total_nota'] ?? 0));
            foreach ((array)($body['itens'] ?? []) as $it) {
                if (!is_array($it)) continue;
                $itensNota[] = ['codigo' => trim((string)($it['codigo'] ?? '')),
                    'ean' => trim((string)($it['ean'] ?? '')),
                    'descricao' => trim((string)($it['descricao'] ?? '')),
                    'ncm' => '', 'unidade' => trim((string)($it['unidade'] ?? 'UN')) ?: 'UN',
                    'quantidade' => (float)($it['quantidade'] ?? 0),
                    'valor_unitario' => (float)($it['valor_unitario'] ?? 0),
                    'valor_total' => round((float)($it['quantidade'] ?? 0) * (float)($it['valor_unitario'] ?? 0), 2)];
            }
            if (!$itensNota) return $err('Compra exige ao menos um item.');
        }
        $forn = $resolverFornecedor($body, $fornNota);
        if (!$forn['ok']) {
            return [$forn['status'] ?? 422, ['code' => $forn['code'] ?? 'VALIDATION',
                'message' => $forn['erro'], 'fornecedor_existente' => $forn['fornecedor_existente'] ?? null,
                'base_error' => $forn['base_error'] ?? null]];
        }
        $avisos = array_merge($avisos, $forn['avisos'] ?? []);
        // Decisão por item: body.itens[] na mesma ordem da nota
        // ({indice, acao: vincular|cadastrar|ignorar, produto_id,
        //   produto:{descricao,preco_venda,unidade,ean}}).
        $decisoes = [];
        foreach ((array)($body['itens'] ?? []) as $d) {
            if (is_array($d) && isset($d['indice'])) $decisoes[(int)$d['indice']] = $d;
        }
        $itensFinais = []; $valorProdutos = 0.0;
        foreach ($itensNota as $i => $it) {
            $d = $decisoes[$i] ?? (is_array($body['itens'][$i] ?? null) ? $body['itens'][$i] : []);
            $acao = (string)($d['acao'] ?? '');
            if ($acao === 'ignorar') { $avisos[] = 'Item ignorado (não entra na compra nem no estoque): ' . $it['descricao']; continue; }
            $qtd = isset($d['quantidade']) && (float)$d['quantidade'] > 0 ? (float)$d['quantidade'] : (float)$it['quantidade'];
            $unit = isset($d['valor_unitario']) ? (float)$d['valor_unitario'] : (float)$it['valor_unitario'];
            if (trim((string)$it['descricao']) === '') {
                return $err('Item sem descrição: preencha a descrição na prévia ou ignore o item.');
            }
            if ($qtd <= 0) return $err('Quantidade inválida no item "' . $it['descricao'] . '".');
            $produtoId = null; $criado = false;
            if ($acao === 'cadastrar' || ($acao === '' && empty($d['produto_id']))) {
                $dadosProd = is_array($d['produto'] ?? null) ? $d['produto'] : [];
                $dadosProd += ['descricao' => $it['descricao'], 'unidade' => $it['unidade'], 'ean' => $it['ean']];
                $res = $cadastrarProduto($dadosProd, $unit);
                if (!$res['ok']) return [$res['status'] ?? 422, ['code' => 'VALIDATION', 'message' => $res['erro'], 'base_error' => $res['base_error'] ?? null]];
                $produtoId = $res['id']; $criado = true;
            } elseif (in_array($acao, ['vincular', ''], true)) {
                $produtoId = (int)($d['produto_id'] ?? 0);
                if (!$produtoId) return $err('Item "' . $it['descricao'] . '": vincule um produto existente, cadastre um novo ou ignore o item.');
                if (!empty($config['atualizar_custo'])) {
                    $rCusto = maposApiRequest($db, $cfg, $ctxFull, 'PATCH', 'produtos/' . $produtoId,
                        ['preco_compra' => number_format(max(0, $unit), 2, '.', '')]);
                    if (!$rCusto['ok']) $avisos[] = 'Custo do produto #' . $produtoId . ' não atualizado na base (HTTP ' . $rCusto['status'] . '); a compra segue com o custo da nota.';
                }
            } else {
                return $err('Ação inválida no item "' . $it['descricao'] . '": use vincular, cadastrar ou ignorar.');
            }
            $chaveVinc = $chaveProdutoVinculo($forn['id'], (string)$it['ean'], (string)$it['codigo'], (string)$it['descricao']);
            if ($chaveVinc !== '' && $produtoId) $vinculoSet('produto', $chaveVinc, $produtoId);
            // Conferência recebido × nota: estoque entra pelo recebido.
            $qtdRecebida = isset($d['quantidade_recebida']) && is_numeric($d['quantidade_recebida'])
                ? max(0, (float)$d['quantidade_recebida']) : $qtd;
            if (abs($qtdRecebida - $qtd) > 0.0001) {
                $avisos[] = 'Conferência: "' . $it['descricao'] . '" nota ' . $qtd
                    . ' × recebido ' . $qtdRecebida . ' (diferença de '
                    . round($qtdRecebida - $qtd, 3) . '); estoque pelo recebido, '
                    . 'valor da nota mantido — cobre a diferença do fornecedor.';
            }
            $serializado = !empty($d['serializado']);
            $seriais = [];
            if ($serializado) {
                foreach ((array)($d['seriais'] ?? []) as $serial) {
                    $serial = mb_substr(trim((string)$serial), 0, 70);
                    if ($serial !== '' && !in_array($serial, $seriais, true)) $seriais[] = $serial;
                }
                if (!$seriais) {
                    return $err('Item serializado "' . $it['descricao']
                        . '": informe ao menos um serial/IMEI (um por unidade).');
                }
                if (count($seriais) !== (int)round($qtdRecebida)) {
                    $avisos[] = 'Item serializado "' . $it['descricao'] . '": '
                        . count($seriais) . ' serial(is) para ' . $qtdRecebida
                        . ' unidade(s) recebida(s) — confira a conferência.';
                }
            }
            $qtdEstoque = (int)round($qtdRecebida);
            if (abs($qtdRecebida - $qtdEstoque) > 0.0001) {
                $avisos[] = 'Item "' . $it['descricao'] . '": quantidade recebida ' . $qtdRecebida
                    . ' arredondada para ' . $qtdEstoque . ' no estoque (estoque da base é inteiro).';
            }
            $totalItem = $origem === 'nfe' && !isset($d['quantidade']) && !isset($d['valor_unitario'])
                ? round((float)$it['valor_total'], 2) : round($qtd * $unit, 2);
            $valorProdutos += $totalItem;
            $itensFinais[] = ['produtos_id' => $produtoId, 'codigo_fornecedor' => (string)$it['codigo'],
                'ean' => (string)$it['ean'], 'descricao' => mb_substr((string)$it['descricao'], 0, 255),
                'ncm' => (string)($it['ncm'] ?? ''), 'unidade' => mb_substr((string)$it['unidade'], 0, 10),
                'quantidade' => $qtd, 'quantidade_estoque' => $qtdEstoque,
                'quantidade_recebida' => $qtdRecebida, 'serializado' => $serializado,
                'seriais' => $seriais,
                'valor_unitario' => $unit, 'valor_total' => $totalItem, 'produto_criado' => $criado];
        }
        if (!$itensFinais) return $err('Nenhum item válido: vincule ou cadastre ao menos um item da compra.');
        $valorTotal = in_array($origem, ['nfe', 'foto_ia'], true) && (float)$nota['valor_total'] > 0
            ? round((float)$nota['valor_total'], 2)
            : round($valorProdutos - (float)$nota['valor_desconto'] + (float)$nota['valor_frete'], 2);
        if ($origem === 'foto_ia' && (float)$nota['valor_total'] > 0
                && abs(round($valorProdutos - (float)$nota['valor_desconto']
                    + (float)$nota['valor_frete'], 2) - $valorTotal) > 0.05) {
            $avisos[] = 'Total da notinha (R$ ' . number_format($valorTotal, 2, ',', '.')
                . ') difere da soma dos itens conferidos (R$ '
                . number_format($valorProdutos, 2, ',', '.')
                . '): conta a pagar pelo total da notinha.';
        }
        $dataEmissao = null;
        if (!empty($nota['data_emissao'])) {
            $ts = strtotime((string)$nota['data_emissao']);
            $dataEmissao = $ts ? date('Y-m-d H:i:s', $ts) : null;
        }
        $lockNome = 'pm_compras_' . substr(hash('sha256', ($nota['chave'] ?: $uuid) ?: uniqid('', true)), 0, 24);
        if (!baseDbLock($conn, $lockNome, 10)) {
            return [409, ['code' => 'IN_PROGRESS', 'message' => 'Esta compra já está sendo confirmada em outra tela. Aguarde e confira a lista.']];
        }
        try {
            // Reconfere idempotência dentro do lock.
            if (!empty($nota['chave'])) {
                $ja = $one("SELECT id FROM `{$p}compras` WHERE chave_nfe = ? LIMIT 1", [(string)$nota['chave']]);
                if ($ja) return [200, ['compra' => $detalheCompra((int)$ja['id']), 'ja_importada' => true,
                    'avisos' => ['Esta NF-e já estava importada: nada foi duplicado.']]];
            }
            if ($uuid !== '') {
                $ja = $one("SELECT id FROM `{$p}compras` WHERE uuid = ? LIMIT 1", [$uuid]);
                if ($ja) return [200, ['compra' => $detalheCompra((int)$ja['id']), 'ja_importada' => true,
                    'avisos' => ['Esta compra já estava registrada: nada foi duplicado.']]];
            }
            $compraId = $exec("INSERT INTO `{$p}compras`
                (uuid, origem, chave_nfe, numero, serie, modelo, data_emissao, data_compra,
                 fornecedor_id, fornecedor_nome, fornecedor_documento, valor_produtos,
                 valor_desconto, valor_frete, valor_total, status, usuarios_id, observacoes,
                 xml_hash, confirmado_em)
                VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,'confirmada',?,?,?,NOW())",
                [$uuid !== '' ? $uuid : null, $origem, !empty($nota['chave']) ? (string)$nota['chave'] : null,
                 $nota['numero'] !== null && $nota['numero'] !== '' ? (string)$nota['numero'] : null,
                 !empty($nota['serie']) ? (string)$nota['serie'] : null,
                 !empty($nota['modelo']) ? (string)$nota['modelo'] : null,
                 $dataEmissao, $dataEmissao ? substr($dataEmissao, 0, 10) : date('Y-m-d'),
                 $forn['id'], mb_substr((string)($forn['nome'] ?: $fornNota['nome']), 0, 255),
                 (string)($forn['documento'] ?? ''), round($valorProdutos, 2),
                 round((float)$nota['valor_desconto'], 2), round((float)$nota['valor_frete'], 2),
                 $valorTotal, $usuarioId ?: null,
                 mb_substr(trim((string)($body['observacoes'] ?? '')), 0, 2000) ?: null, $xmlHash]);
            if (!$compraId) return [500, ['code' => 'INTERNAL', 'message' => 'Não foi possível gravar a compra. Tente de novo; se repetir, confira o banco da base.']];
            $codigo = 'CMP-' . str_pad((string)$compraId, 6, '0', STR_PAD_LEFT);
            $exec("UPDATE `{$p}compras` SET codigo = ? WHERE id = ?", [$codigo, $compraId]);
            foreach ($itensFinais as $it) {
                $exec("INSERT INTO `{$p}compras_itens`
                    (compra_id, produtos_id, codigo_fornecedor, ean, descricao, ncm, unidade,
                     quantidade, quantidade_estoque, valor_unitario, valor_total, produto_criado,
                     quantidade_recebida, serializado, seriais_json)
                    VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)",
                    [$compraId, $it['produtos_id'], $it['codigo_fornecedor'], $it['ean'], $it['descricao'],
                     $it['ncm'], $it['unidade'], $it['quantidade'], $it['quantidade_estoque'],
                     $it['valor_unitario'], $it['valor_total'], $it['produto_criado'] ? 1 : 0,
                     $it['quantidade_recebida'], !empty($it['serializado']) ? 1 : 0,
                     !empty($it['seriais']) ? json_encode($it['seriais'], JSON_UNESCAPED_UNICODE) : null]);
            }
            $historico('compra', $compraId, 'confirmada',
                ($origem === 'nfe' ? 'NF-e nº ' . ($nota['numero'] ?? '') . ' importada' : ($origem === 'foto_ia' ? 'Foto da notinha lida por IA e conferida na prévia' : 'Compra manual'))
                . ' · total R$ ' . number_format($valorTotal, 2, ',', '.') . '.');
            // Crédito do fornecedor (devolução anterior): abatimento FIFO.
            $abatido = 0.0;
            $finBody = is_array($body['financeiro'] ?? null) ? $body['financeiro'] : [];
            $usarCredito = !empty($finBody['usar_credito']) || !empty($body['usar_credito']);
            if ($usarCredito && !empty($forn['id'])) {
                $restante = $valorTotal;
                $creditos = $all("SELECT * FROM `{$p}compras_creditos`
                    WHERE fornecedor_id = ? AND status IN ('disponivel','parcial') AND saldo > 0 ORDER BY id",
                    [(int)$forn['id']]);
                foreach ($creditos as $cr) {
                    if ($restante <= 0) break;
                    $uso = round(min((float)$cr['saldo'], $restante), 2);
                    if ($uso <= 0) continue;
                    $novoSaldo = round((float)$cr['saldo'] - $uso, 2);
                    $exec("UPDATE `{$p}compras_creditos` SET saldo = ?, status = ? WHERE id = ?",
                        [$novoSaldo, $novoSaldo <= 0 ? 'usado' : 'parcial', (int)$cr['id']]);
                    $exec("INSERT INTO `{$p}compras_creditos_usos` (credito_id, compra_id, valor) VALUES (?,?,?)",
                        [(int)$cr['id'], $compraId, $uso]);
                    $abatido = round($abatido + $uso, 2);
                    $restante = round($restante - $uso, 2);
                }
                if ($abatido > 0) {
                    $exec("UPDATE `{$p}compras` SET credito_abatido = ? WHERE id = ?", [$abatido, $compraId]);
                    $historico('compra', $compraId, 'credito_abatido',
                        'Crédito do fornecedor abatido: R$ ' . number_format($abatido, 2, ',', '.') . '.');
                    $avisos[] = 'Crédito do fornecedor abatido nesta compra: R$ ' . number_format($abatido, 2, ',', '.') . '.';
                } else {
                    $avisos[] = 'Nenhum crédito disponível deste fornecedor para abater.';
                }
            }
            // XML guardado como anexo + anexos do rascunho vinculados.
            if ($xmlConteudo !== null && $xmlConteudo !== '') {
                $salvarAnexo($compraId, null, 'xml',
                    'nfe-' . ($nota['numero'] ?? $compraId) . '.xml',
                    'text/xml', (string)$xmlConteudo);
            }
            $rascunhoUuid = mb_substr(trim((string)($body['rascunho_uuid'] ?? '')), 0, 64);
            if ($rascunhoUuid !== '') {
                $exec("UPDATE `{$p}compras_anexos` SET compra_id = ?
                    WHERE rascunho_uuid = ? AND compra_id IS NULL", [$compraId, $rascunhoUuid]);
                $exec("UPDATE `{$p}compras_rascunhos` SET status = 'confirmado', compra_id = ?
                    WHERE uuid = ?", [$compraId, $rascunhoUuid]);
            }
            $divergente = false;
            foreach ($itensFinais as $itF) {
                if (abs((float)$itF['quantidade_recebida'] - (float)$itF['quantidade']) > 0.0001) $divergente = true;
            }
            $exec("UPDATE `{$p}compras` SET conferencia_status = ? WHERE id = ?",
                [$divergente ? 'divergente' : 'conferida', $compraId]);
            $estoque = $aplicarEstoqueCompra($compraId);
            $avisos = array_merge($avisos, $estoque['avisos']);
            $eqRes = $gerarEquipamentosCompra($compraId);
            $avisos = array_merge($avisos, $eqRes['avisos']);
            if ($eqRes['equipamentos']) {
                $avisos[] = count($eqRes['equipamentos'])
                    . ' equipamento(s) gerado(s) dos itens serializados.';
            }
            // Conta a pagar (configuração + escolha da tela).
            $gerar = array_key_exists('gerar', $finBody) ? !empty($finBody['gerar']) : !empty($config['gerar_conta_pagar']);
            $financeiro = ['ok' => true, 'lancamentos' => [], 'avisos' => []];
            if ($gerar) {
                $compraRow = $one("SELECT * FROM `{$p}compras` WHERE id = ? LIMIT 1", [$compraId]);
                $financeiro = $gerarLancamentos($compraRow, 'despesa', round($valorTotal - $abatido, 2), $finBody);
                $avisos = array_merge($avisos, $financeiro['avisos']);
                $exec("UPDATE `{$p}compras` SET financeiro_status = ? WHERE id = ?",
                    [$financeiro['ok'] ? ($financeiro['lancamentos'] ? 'gerado' : 'sem_lancamento') : 'pendente', $compraId]);
            } else {
                $exec("UPDATE `{$p}compras` SET financeiro_status = 'desligado' WHERE id = ?", [$compraId]);
                $avisos[] = 'Conta a pagar não gerada (desligada na configuração/tela).';
            }
            return [201, ['compra' => $detalheCompra($compraId), 'ja_importada' => false,
                'credito_abatido' => $abatido, 'avisos' => $avisos]];
        } finally {
            baseDbUnlock($conn, $lockNome);
        }
    }
    case 'compras/aplicar_estoque': {
        if (!$podeConfirmar) return $negado('pmComprasConfirmar');
        $id = (int)($body['compra_id'] ?? $body['id'] ?? 0);
        if (!$id || !$one("SELECT id FROM `{$p}compras` WHERE id = ? LIMIT 1", [$id])) {
            return $err('Compra não encontrada.', 404);
        }
        $res = $aplicarEstoqueCompra($id);
        return [200, ['compra' => $detalheCompra($id), 'avisos' => $res['avisos']]];
    }
    case 'compras/financeiro_gerar': {
        if (!$podeConfirmar) return $negado('pmComprasConfirmar');
        $id = (int)($body['compra_id'] ?? $body['id'] ?? 0);
        $compra = $id ? $one("SELECT * FROM `{$p}compras` WHERE id = ? LIMIT 1", [$id]) : null;
        if (!$compra) return $err('Compra não encontrada.', 404);
        $valor = round((float)$compra['valor_total'] - (float)$compra['credito_abatido'], 2);
        $fin = $gerarLancamentos($compra, 'despesa', $valor, is_array($body['financeiro'] ?? null) ? $body['financeiro'] : $body);
        $exec("UPDATE `{$p}compras` SET financeiro_status = ? WHERE id = ?",
            [$fin['ok'] ? ($fin['lancamentos'] ? 'gerado' : 'sem_lancamento') : 'pendente', $id]);
        return [$fin['ok'] ? 200 : 502, ['compra' => $detalheCompra($id),
            'ja_gerado' => $fin['ja_gerado'], 'avisos' => $fin['avisos']]];
    }
    case 'compras/financeiro': {
        if (!$podeAdmin && !$podeVer) return $negado('pmCompras');
        // Contas a pagar/receber do módulo (resumo + linhas recentes).
        $limite = max(1, min(100, (int)($query['limite'] ?? 30)));
        $linhas = $all("SELECT f.*, c.codigo AS compra_codigo, c.fornecedor_nome AS compra_fornecedor,
                               d.codigo AS devolucao_codigo, d.fornecedor_nome AS dev_fornecedor
                        FROM `{$p}compras_financeiro` f
                        LEFT JOIN `{$p}compras` c ON c.id = f.compra_id
                        LEFT JOIN `{$p}compras_devolucoes` d ON d.id = f.devolucao_id
                        ORDER BY f.vencimento ASC, f.id ASC LIMIT {$limite}");
        $linhas = $sincronizarFinanceiro($linhas);
        $totais = ['a_pagar_pendente' => 0.0, 'a_pagar_vencido' => 0.0, 'a_pagar_pago' => 0.0,
            'a_receber_pendente' => 0.0, 'a_receber_vencido' => 0.0, 'a_receber_pago' => 0.0];
        foreach ($all("SELECT tipo, status, COALESCE(SUM(valor),0) total FROM `{$p}compras_financeiro` GROUP BY tipo, status") as $t) {
            $chave = ($t['tipo'] === 'despesa' ? 'a_pagar_' : 'a_receber_') . $t['status'];
            if (isset($totais[$chave])) $totais[$chave] = round((float)$t['total'], 2);
        }
        foreach ($linhas as &$f) {
            foreach (['id', 'compra_id', 'devolucao_id', 'lancamento_id', 'parcela', 'parcelas_total'] as $k) $f[$k] = $f[$k] === null ? null : (int)$f[$k];
            $f['valor'] = round((float)$f['valor'], 2);
            $f['fornecedor'] = $f['compra_fornecedor'] ?: ($f['dev_fornecedor'] ?? '');
            $f['referencia'] = $f['compra_codigo'] ?: ($f['devolucao_codigo'] ?? '');
            unset($f['compra_fornecedor'], $f['dev_fornecedor'], $f['compra_codigo'], $f['devolucao_codigo']);
        }
        unset($f);
        return [200, ['lancamentos' => $linhas, 'totais' => $totais]];
    }
    case 'compras/creditos': {
        if (!$podeVer) return $negado('pmCompras');
        $where = []; $params = [];
        if (!empty($query['fornecedor_id'])) { $where[] = 'fornecedor_id = ?'; $params[] = (int)$query['fornecedor_id']; }
        $rows = $all("SELECT * FROM `{$p}compras_creditos`"
            . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
            . " ORDER BY id DESC LIMIT 50", $params);
        foreach ($rows as &$r) {
            foreach (['id', 'fornecedor_id', 'devolucao_id'] as $k) $r[$k] = $r[$k] === null ? null : (int)$r[$k];
            $r['valor'] = round((float)$r['valor'], 2); $r['saldo'] = round((float)$r['saldo'], 2);
        }
        unset($r);
        return [200, ['creditos' => $rows]];
    }
    case 'compras/devolucoes/listar': {
        if (!$podeVer) return $negado('pmCompras');
        $limite = max(1, min(100, (int)($query['limite'] ?? $config['limite_lista'])));
        $where = []; $params = [];
        if (!empty($query['status'])) { $where[] = 'status = ?'; $params[] = (string)$query['status']; }
        $rows = $all("SELECT id, codigo, tipo, fornecedor_nome, valor_total, destino_credito, status, created_at
                      FROM `{$p}compras_devolucoes`"
            . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
            . " ORDER BY id DESC LIMIT {$limite}", $params);
        foreach ($rows as &$r) { $r['id'] = (int)$r['id']; $r['valor_total'] = round((float)$r['valor_total'], 2); }
        unset($r);
        return [200, ['devolucoes' => $rows, 'limite' => $limite]];
    }
    case 'compras/devolucoes/detalhe': {
        if (!$podeVer) return $negado('pmCompras');
        $id = (int)($query['id'] ?? $body['id'] ?? 0);
        $dev = $id ? $one("SELECT * FROM `{$p}compras_devolucoes` WHERE id = ? LIMIT 1", [$id]) : null;
        if (!$dev) return $err('Devolução não encontrada nesta base.', 404);
        foreach (['id', 'fornecedor_id', 'compra_id', 'usuarios_id'] as $k) $dev[$k] = $dev[$k] === null ? null : (int)$dev[$k];
        $dev['valor_total'] = round((float)$dev['valor_total'], 2);
        $itens = $all("SELECT * FROM `{$p}compras_devolucoes_itens` WHERE devolucao_id = ? ORDER BY id", [$id]);
        foreach ($itens as &$it) {
            foreach (['id', 'devolucao_id', 'produtos_id', 'quantidade_estoque'] as $k) $it[$k] = $it[$k] === null ? null : (int)$it[$k];
            foreach (['quantidade', 'valor_unitario', 'valor_total'] as $k) $it[$k] = round((float)$it[$k], 4);
            $it['estoque_baixado'] = !empty($it['estoque_baixado']);
        }
        unset($it);
        $dev['itens'] = $itens;
        $fin = $all("SELECT * FROM `{$p}compras_financeiro` WHERE devolucao_id = ? ORDER BY id", [$id]);
        $dev['financeiro'] = $sincronizarFinanceiro($fin);
        $dev['creditos'] = $all("SELECT id, valor, saldo, status, tipo FROM `{$p}compras_creditos` WHERE devolucao_id = ?", [$id]);
        $dev['historico'] = $all("SELECT evento, detalhe, usuarios_id, created_at FROM `{$p}compras_historico`
            WHERE entidade = 'devolucao' AND entidade_id = ? ORDER BY id DESC LIMIT 50", [$id]);
        return [200, ['devolucao' => $dev]];
    }
    case 'compras/devolucoes/criar': {
        if (!$podeLancar) return $negado('pmComprasLancar');
        // Troca/devolução ao fornecedor nasce ABERTA (sem baixar
        // estoque); confirmar baixa e gera crédito/conta a receber.
        $uuid = mb_substr(trim((string)($body['uuid'] ?? '')), 0, 64);
        if ($uuid !== '') {
            $ja = $one("SELECT id FROM `{$p}compras_devolucoes` WHERE uuid = ? LIMIT 1", [$uuid]);
            if ($ja) return [200, ['devolucao_id' => (int)$ja['id'], 'ja_criada' => true, 'avisos' => []]];
        }
        $tipo = in_array(($body['tipo'] ?? ''), ['troca', 'devolucao'], true) ? (string)$body['tipo'] : 'devolucao';
        $destino = in_array(($body['destino_credito'] ?? ''), ['credito', 'conta_receber', 'abatimento'], true)
            ? (string)$body['destino_credito'] : 'credito';
        $fornNota = ['nome' => trim((string)($body['fornecedor_nome'] ?? '')),
            'documento' => nfeDigitos((string)($body['fornecedor_documento'] ?? ''))];
        $forn = $resolverFornecedor($body, $fornNota);
        if (!$forn['ok']) return [$forn['status'] ?? 422, ['code' => 'VALIDATION', 'message' => $forn['erro']]];
        $itens = []; $total = 0.0;
        foreach ((array)($body['itens'] ?? []) as $it) {
            if (!is_array($it)) continue;
            $qtd = (float)($it['quantidade'] ?? 0);
            $unit = (float)($it['valor_unitario'] ?? 0);
            $descricao = mb_substr(trim((string)($it['descricao'] ?? '')), 0, 255);
            if ($qtd <= 0 || $descricao === '') return $err('Item de devolução exige descrição e quantidade maior que zero.');
            $totalItem = round($qtd * $unit, 2);
            $total += $totalItem;
            $itens[] = ['produtos_id' => !empty($it['produto_id']) ? (int)$it['produto_id'] : null,
                'descricao' => $descricao, 'quantidade' => $qtd,
                'quantidade_estoque' => (int)round($qtd), 'valor_unitario' => $unit, 'valor_total' => $totalItem];
        }
        if (!$itens) return $err('Devolução exige ao menos um item.');
        $devId = $exec("INSERT INTO `{$p}compras_devolucoes`
            (uuid, tipo, fornecedor_id, fornecedor_nome, fornecedor_documento, compra_id, motivo,
             valor_total, destino_credito, status, usuarios_id, observacoes)
            VALUES (?,?,?,?,?,?,?,?,?,'aberta',?,?)",
            [$uuid !== '' ? $uuid : null, $tipo, $forn['id'],
             mb_substr((string)($forn['nome'] ?: $fornNota['nome']), 0, 255), (string)($forn['documento'] ?? ''),
             !empty($body['compra_id']) ? (int)$body['compra_id'] : null,
             mb_substr(trim((string)($body['motivo'] ?? '')), 0, 255), round($total, 2), $destino,
             $usuarioId ?: null, mb_substr(trim((string)($body['observacoes'] ?? '')), 0, 2000) ?: null]);
        if (!$devId) return [500, ['code' => 'INTERNAL', 'message' => 'Não foi possível gravar a devolução. Tente de novo.']];
        $codigo = 'DEV-' . str_pad((string)$devId, 6, '0', STR_PAD_LEFT);
        $exec("UPDATE `{$p}compras_devolucoes` SET codigo = ? WHERE id = ?", [$codigo, $devId]);
        foreach ($itens as $it) {
            $exec("INSERT INTO `{$p}compras_devolucoes_itens`
                (devolucao_id, produtos_id, descricao, quantidade, quantidade_estoque, valor_unitario, valor_total)
                VALUES (?,?,?,?,?,?,?)",
                [$devId, $it['produtos_id'], $it['descricao'], $it['quantidade'],
                 $it['quantidade_estoque'], $it['valor_unitario'], $it['valor_total']]);
        }
        $historico('devolucao', $devId, 'criada', ucfirst($tipo) . ' ao fornecedor aberta · total R$ '
            . number_format($total, 2, ',', '.') . ' · destino: ' . $destino . '.');
        return [201, ['devolucao_id' => $devId, 'codigo' => $codigo, 'ja_criada' => false,
            'avisos' => $forn['avisos'] ?? []]];
    }
    case 'compras/devolucoes/cancelar': {
        if (!$podeLancar) return $negado('pmComprasLancar');
        $id = (int)($body['devolucao_id'] ?? $body['id'] ?? 0);
        $dev = $id ? $one("SELECT * FROM `{$p}compras_devolucoes` WHERE id = ? LIMIT 1", [$id]) : null;
        if (!$dev) return $err('Devolução não encontrada.', 404);
        if ((string)$dev['status'] === 'confirmada') {
            return $err('Devolução já confirmada não cancela: o estoque já baixou e o crédito/conta já foi gerado. Registre uma nova compra/ajuste se o fornecedor devolver os itens.', 409);
        }
        $exec("UPDATE `{$p}compras_devolucoes` SET status = 'cancelada' WHERE id = ?", [$id]);
        $historico('devolucao', $id, 'cancelada', 'Cancelada antes da confirmação (estoque intacto).');
        return [200, ['devolucao_id' => $id, 'status' => 'cancelada', 'avisos' => []]];
    }
    case 'compras/devolucoes/confirmar': {
        if (!$podeConfirmar) return $negado('pmComprasConfirmar');
        // Baixa o estoque item a item (flags: repetir não baixa de
        // novo) e gera o destino financeiro uma única vez: crédito
        // (saldo p/ compra futura), abatimento (crédito marcado p/
        // abater a próxima compra) ou conta a receber (lançamento
        // receita na base).
        $id = (int)($body['devolucao_id'] ?? $body['id'] ?? 0);
        $dev = $id ? $one("SELECT * FROM `{$p}compras_devolucoes` WHERE id = ? LIMIT 1", [$id]) : null;
        if (!$dev) return $err('Devolução não encontrada.', 404);
        if ((string)$dev['status'] === 'cancelada') return $err('Devolução cancelada não confirma. Crie uma nova.', 409);
        $lockNome = 'pm_compras_dev_' . $id;
        if (!baseDbLock($conn, $lockNome, 10)) {
            return [409, ['code' => 'IN_PROGRESS', 'message' => 'Esta devolução já está sendo confirmada em outra tela.']];
        }
        try {
            $dev = $one("SELECT * FROM `{$p}compras_devolucoes` WHERE id = ? LIMIT 1", [$id]);
            $avisos = [];
            $itens = $all("SELECT * FROM `{$p}compras_devolucoes_itens`
                           WHERE devolucao_id = ? AND estoque_baixado = 0 ORDER BY id", [$id]);
            foreach ($itens as $it) {
                if (empty($it['produtos_id']) || (int)$it['quantidade_estoque'] <= 0) {
                    $exec("UPDATE `{$p}compras_devolucoes_itens` SET estoque_baixado = 1, estoque_baixado_em = NOW() WHERE id = ?", [(int)$it['id']]);
                    if (empty($it['produtos_id'])) $avisos[] = 'Item sem produto vinculado não baixou do estoque: ' . $it['descricao'];
                    continue;
                }
                $r = maposApiRequest($db, $cfg, $ctxFull, 'POST',
                    'produtos/' . (int)$it['produtos_id'] . '/estoque',
                    ['quantidade' => -(int)$it['quantidade_estoque']]);
                if (!$r['ok']) {
                    $avisos[] = 'Baixa do item "' . $it['descricao'] . '" ainda não entrou (HTTP ' . $r['status']
                        . ' — confira se há estoque suficiente). Confirme de novo para retomar sem duplicar.';
                    continue;
                }
                $exec("UPDATE `{$p}compras_devolucoes_itens` SET estoque_baixado = 1, estoque_baixado_em = NOW() WHERE id = ?", [(int)$it['id']]);
            }
            $restantes = $all("SELECT id FROM `{$p}compras_devolucoes_itens` WHERE devolucao_id = ? AND estoque_baixado = 0", [$id]);
            if ($restantes) {
                $exec("UPDATE `{$p}compras_devolucoes` SET status = 'pendente_estoque' WHERE id = ?", [$id]);
                return [200, ['devolucao_id' => $id, 'status' => 'pendente_estoque', 'avisos' => $avisos]];
            }
            if ((string)$dev['status'] !== 'confirmada') {
                $destino = (string)$dev['destino_credito'];
                $valor = round((float)$dev['valor_total'], 2);
                if (in_array($destino, ['credito', 'abatimento'], true)) {
                    $jaCredito = $one("SELECT id FROM `{$p}compras_creditos` WHERE devolucao_id = ? LIMIT 1", [$id]);
                    if (!$jaCredito && $valor > 0) {
                        $exec("INSERT INTO `{$p}compras_creditos`
                            (fornecedor_id, fornecedor_nome, devolucao_id, tipo, valor, saldo, status)
                            VALUES (?,?,?,?,?,?,'disponivel')",
                            [$dev['fornecedor_id'] !== null ? (int)$dev['fornecedor_id'] : null,
                             (string)$dev['fornecedor_nome'], $id, $destino, $valor, $valor]);
                        $avisos[] = ($destino === 'abatimento'
                            ? 'Crédito de R$ ' . number_format($valor, 2, ',', '.') . ' guardado para abater na próxima compra deste fornecedor (marque "usar crédito" ao confirmar).'
                            : 'Crédito de R$ ' . number_format($valor, 2, ',', '.') . ' disponível para este fornecedor em compra futura.');
                        $historico('devolucao', $id, 'credito_gerado', 'Crédito (' . $destino . ') de R$ ' . number_format($valor, 2, ',', '.') . '.');
                    }
                } elseif ($destino === 'conta_receber') {
                    $fin = $gerarLancamentos($dev, 'receita', $valor,
                        is_array($body['financeiro'] ?? null) ? $body['financeiro'] : []);
                    $avisos = array_merge($avisos, $fin['avisos']);
                    if (!$fin['ok']) {
                        $exec("UPDATE `{$p}compras_devolucoes` SET status = 'pendente_financeiro' WHERE id = ?", [$id]);
                        return [200, ['devolucao_id' => $id, 'status' => 'pendente_financeiro', 'avisos' => $avisos]];
                    }
                    if ($fin['lancamentos']) $avisos[] = 'Conta a receber gerada na base para o fornecedor.';
                }
                $exec("UPDATE `{$p}compras_devolucoes` SET status = 'confirmada', confirmado_em = NOW() WHERE id = ?", [$id]);
                $historico('devolucao', $id, 'confirmada', 'Estoque baixado e destino financeiro gerado (' . $destino . ').');
            } else {
                $avisos[] = 'Devolução já estava confirmada: nada foi duplicado.';
            }
            return [200, ['devolucao_id' => $id, 'status' => 'confirmada', 'avisos' => $avisos]];
        } finally {
            baseDbUnlock($conn, $lockNome);
        }
    }
    case 'compras/texto_previa': {
        if (!$podeLancar) return $negado('pmComprasLancar');
        // Texto de comprovante/OCR colado (foto: OCR no navegador
        // quando houver API nativa; sem OCR, cola-se o texto). Só
        // prévia editável: nada grava aqui; confirmar é compra manual
        // com vínculo item a item.
        $texto = (string)($body['texto'] ?? '');
        if (trim($texto) === '') return $err('Cole o texto do comprovante (OCR da foto ou texto copiado) para extrair os itens.');
        $res = comprasParseTextoComprovante($texto);
        $itens = [];
        foreach ($res['itens'] as $i => $it) {
            $match = nfeCasarProduto($db, $cfg, $ctxFull, $it);
            $it['indice'] = $i;
            $it['produto_sugerido'] = $match ? ['id' => $match['id'], 'descricao' => $match['descricao'], 'via' => $match['via']] : null;
            $it['acao_sugerida'] = $match ? 'vincular' : 'cadastrar';
            $itens[] = $it;
        }
        return [200, ['itens' => $itens, 'fornecedor_nome_sugerido' => $res['fornecedor_nome_sugerido'],
            'total_declarado' => $res['total_declarado'], 'soma_itens' => $res['soma_itens'],
            'avisos' => $res['avisos']]];
    }
    case 'compras/foto_ia_previa': {
        // Foto da notinha -> IA (server-side, chave nunca vai ao
        // navegador) -> mesma prévia editável do XML. Nada grava
        // compra aqui; a(s) foto(s) ficam como anexo do rascunho e
        // vão junto ao confirmar. Só quem pode lançar compra.
        if (!$podeLancar) return $negado('pmComprasLancar');
        $validas = comprasIaValidarImagens((array)($body['imagens'] ?? []));
        if (!$validas['ok']) {
            return [$validas['status'], ['code' => $validas['code'],
                'message' => $validas['erro']]];
        }
        $ia = comprasIaConfig($db, $cfg, $inst, $ctx, $config);
        // Transporte injetável só em teste interno do Core (mock):
        // nunca vem do corpo da requisição.
        $transporte = $GLOBALS['pm_compras_ia_transporte'] ?? null;
        $res = comprasIaExtrair($ia, $validas['imagens'],
            is_callable($transporte) ? $transporte : null);
        comprasIaRegistrarUso($db, $instId, $usuarioId, $usuarioNome,
            (string)($res['provedor'] ?? $ia['provedor']),
            (string)($res['modelo'] ?? $ia['modelo']), 'foto_previa',
            !empty($res['ok']), (string)($res['code'] ?? ''),
            count($validas['imagens']));
        if (empty($res['ok'])) {
            return [(int)$res['status'], ['code' => $res['code'],
                'message' => $res['erro']]];
        }
        $rascunhoUuid = mb_substr(trim((string)($body['rascunho_uuid'] ?? '')), 0, 64);
        if ($rascunhoUuid === '') {
            $rascunhoUuid = bin2hex(random_bytes(16));
        }
        foreach ($validas['imagens'] as $img) {
            $salvarAnexo(null, $rascunhoUuid, 'foto', $img['nome'],
                $img['mime'], $img['bytes']);
        }
        // Mesma foto já confirmada antes? Avisa (não bloqueia:
        // conferir é do usuário; confirmar repetido pelo uuid da
        // prévia continua idempotente).
        $ja = null;
        foreach ($validas['imagens'] as $img) {
            $row = $one("SELECT c.id, c.codigo, c.numero, c.fornecedor_nome,
                    c.data_compra, c.data_emissao, c.valor_total, c.status,
                    c.origem, c.created_at
                 FROM `{$p}compras_anexos` a
                 JOIN `{$p}compras` c ON c.id = a.compra_id
                 WHERE a.hash = ? AND a.compra_id IS NOT NULL LIMIT 1",
                [$img['hash']]);
            if ($row) { $ja = $row; break; }
        }
        $avisos = $res['avisos'];
        if ($ja) $avisos[] = 'Esta foto já foi importada como compra ' . $ja['codigo']
            . ': confira antes de confirmar de novo p/ não duplicar.';
        $avisos[] = 'Leitura por IA: confira fornecedor, itens e valores na prévia — campo ilegível vem vazio p/ preencher.';
        $previa = $montarPrevia($res['nota'], $res['fornecedor'], $res['itens'],
            $avisos, $ja, 'foto_ia');
        $previa['pagamento'] = $res['pagamento'];
        $previa['soma_itens'] = $res['soma_itens'];
        $previa['rascunho_uuid'] = $rascunhoUuid;
        $previa['ia'] = ['provedor' => $res['provedor'], 'modelo' => $res['modelo']];
        return [200, $previa];
    }
    case 'compras/ia_testar': {
        // Só administrador (central de configurações): testa
        // chave+modelo sem mandar foto nenhuma.
        $isAdminBase = ($body['usuario_admin'] ?? null) === true
            || ($body['usuario_admin'] ?? null) === 1
            || ($body['usuario_admin'] ?? null) === '1';
        if (!$podeAdmin && !$isAdminBase) return $negado('pmComprasAdmin');
        $ia = comprasIaConfig($db, $cfg, $inst, $ctx, $config);
        $transporte = $GLOBALS['pm_compras_ia_transporte'] ?? null;
        $res = comprasIaTestarConexao($ia,
            is_callable($transporte) ? $transporte : null);
        comprasIaRegistrarUso($db, $instId, $usuarioId, $usuarioNome,
            (string)($res['provedor'] ?? $ia['provedor']),
            (string)($res['modelo'] ?? $ia['modelo']), 'testar_conexao',
            !empty($res['ok']), (string)($res['code'] ?? ''), 0);
        if (empty($res['ok'])) {
            return [(int)$res['status'], ['code' => $res['code'],
                'message' => $res['erro']]];
        }
        return [200, ['mensagem' => $res['mensagem'],
            'provedor' => $res['provedor'], 'modelo' => $res['modelo']]];
    }
    case 'compras/rascunho_salvar': {
        if (!$podeLancar) return $negado('pmComprasLancar');
        $uuid = mb_substr(trim((string)($body['uuid'] ?? '')), 0, 64);
        if ($uuid === '') return $err('Rascunho exige uuid (o mesmo p/ retomar).');
        $payload = is_array($body['payload'] ?? null) ? $body['payload'] : [];
        $payloadJson = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (strlen((string)$payloadJson) > 8 * 1024 * 1024) return $err('Rascunho grande demais (máx. 8 MB com o XML).');
        $tipo = in_array(($body['tipo'] ?? ''), ['nfe', 'texto', 'manual', 'foto_ia'], true) ? (string)$body['tipo'] : 'nfe';
        $titulo = mb_substr(trim((string)($body['titulo'] ?? '')), 0, 190);
        $existente = $one("SELECT id, status FROM `{$p}compras_rascunhos` WHERE uuid = ? LIMIT 1", [$uuid]);
        if ($existente && (string)$existente['status'] === 'confirmado') {
            return [200, ['rascunho_uuid' => $uuid, 'status' => 'confirmado',
                'avisos' => ['Rascunho já confirmado virou compra: não é mais editável.']]];
        }
        if ($existente) {
            $exec("UPDATE `{$p}compras_rascunhos` SET tipo = ?, titulo = ?, payload_json = ?,
                status = 'aberto', usuarios_id = ?, usuario_nome = ? WHERE uuid = ?",
                [$tipo, $titulo, $payloadJson, $usuarioId ?: null, $usuarioNome, $uuid]);
        } else {
            $exec("INSERT INTO `{$p}compras_rascunhos`
                (uuid, tipo, titulo, payload_json, usuarios_id, usuario_nome)
                VALUES (?, ?, ?, ?, ?, ?)",
                [$uuid, $tipo, $titulo, $payloadJson, $usuarioId ?: null, $usuarioNome]);
        }
        return [200, ['rascunho_uuid' => $uuid, 'status' => 'aberto', 'avisos' => []]];
    }
    case 'compras/rascunhos': {
        if (!$podeVer) return $negado('pmCompras');
        $rows = $all("SELECT uuid, tipo, titulo, status, compra_id, usuario_nome, updated_at
            FROM `{$p}compras_rascunhos` WHERE status = 'aberto'
            ORDER BY updated_at DESC LIMIT 30");
        return [200, ['rascunhos' => $rows]];
    }
    case 'compras/rascunho': {
        if (!$podeVer) return $negado('pmCompras');
        $uuid = mb_substr(trim((string)($query['uuid'] ?? '')), 0, 64);
        $row = $uuid !== '' ? $one("SELECT * FROM `{$p}compras_rascunhos` WHERE uuid = ? LIMIT 1", [$uuid]) : null;
        if (!$row) return $err('Rascunho não encontrado (pode ter sido descartado/confirmado).', 404);
        $payload = json_decode((string)($row['payload_json'] ?? ''), true);
        unset($row['payload_json']);
        $row['payload'] = is_array($payload) ? $payload : [];
        $row['anexos'] = $all("SELECT id, tipo, nome, mime, tamanho, created_at
            FROM `{$p}compras_anexos` WHERE rascunho_uuid = ? ORDER BY id DESC", [$uuid]);
        return [200, ['rascunho' => $row]];
    }
    case 'compras/rascunho_descartar': {
        if (!$podeLancar) return $negado('pmComprasLancar');
        $uuid = mb_substr(trim((string)($body['uuid'] ?? '')), 0, 64);
        if ($uuid === '') return $err('Informe o rascunho (uuid).');
        $exec("UPDATE `{$p}compras_rascunhos` SET status = 'descartado'
            WHERE uuid = ? AND status = 'aberto'", [$uuid]);
        return [200, ['rascunho_uuid' => $uuid, 'status' => 'descartado', 'avisos' => []]];
    }
    case 'compras/anexo_salvar': {
        if (!$podeLancar) return $negado('pmComprasLancar');
        $compraId = (int)($body['compra_id'] ?? 0) ?: null;
        $rascunhoUuid = mb_substr(trim((string)($body['rascunho_uuid'] ?? '')), 0, 64) ?: null;
        if (!$compraId && !$rascunhoUuid) return $err('Anexo precisa da compra ou do rascunho.');
        if ($compraId && !$one("SELECT id FROM `{$p}compras` WHERE id = ? LIMIT 1", [$compraId])) {
            return $err('Compra não encontrada para anexar.', 404);
        }
        $conteudo = base64_decode((string)($body['conteudo_base64'] ?? ''), true);
        if ($conteudo === false || $conteudo === '') return $err('Envie o arquivo (XML, PDF ou foto).');
        if (strlen($conteudo) > 5 * 1024 * 1024) return $err('Anexo acima de 5 MB. Envie um arquivo menor.');
        $mime = mb_substr(trim((string)($body['mime'] ?? '')), 0, 80);
        if (!in_array($mime, ['application/pdf', 'image/jpeg', 'image/png', 'image/webp', 'text/xml', 'application/xml'], true)) {
            return $err('Anexo deve ser XML, PDF ou foto (JPG/PNG/WebP).');
        }
        $tipo = in_array(($body['tipo'] ?? ''), ['xml', 'foto', 'pdf', 'outro'], true)
            ? (string)$body['tipo'] : (str_contains($mime, 'xml') ? 'xml' : (str_starts_with($mime, 'image/') ? 'foto' : 'pdf'));
        $res = $salvarAnexo($compraId, $rascunhoUuid, $tipo,
            mb_substr(trim((string)($body['nome'] ?? 'anexo')), 0, 190), $mime, $conteudo);
        return [$res['ja_existia'] ? 200 : 201, ['anexo' => $res,
            'avisos' => $res['ja_existia'] ? ['Este arquivo já estava anexado.'] : []]];
    }
    case 'compras/anexos': {
        if (!$podeVer) return $negado('pmCompras');
        $compraId = (int)($query['compra_id'] ?? 0);
        $rows = $all("SELECT id, tipo, nome, mime, tamanho, created_at
            FROM `{$p}compras_anexos` WHERE compra_id = ? ORDER BY id DESC", [$compraId]);
        return [200, ['anexos' => $rows]];
    }
    case 'compras/anexo': {
        if (!$podeVer) return $negado('pmCompras');
        $aid = (int)($query['id'] ?? 0);
        $row = $aid ? $one("SELECT id, nome, mime, tamanho, conteudo
            FROM `{$p}compras_anexos` WHERE id = ? LIMIT 1", [$aid]) : null;
        if (!$row) return $err('Anexo não encontrado.', 404);
        return [200, ['anexo' => ['id' => (int)$row['id'], 'nome' => $row['nome'],
            'mime' => $row['mime'], 'tamanho' => (int)$row['tamanho'],
            'conteudo_base64' => base64_encode((string)$row['conteudo'])]]];
    }
    case 'compras/conferencia': {
        // Ajusta o recebido depois da confirmação: delta de estoque
        // aplicado na base (idempotente pelo recebido anterior).
        if (!$podeConfirmar) return $negado('pmComprasConfirmar');
        $compraId = (int)($body['compra_id'] ?? 0);
        $compra = $compraId ? $one("SELECT * FROM `{$p}compras` WHERE id = ? LIMIT 1", [$compraId]) : null;
        if (!$compra) return $err('Compra não encontrada.', 404);
        if (!empty($compra['estornado_em'])) return $err('Compra estornada não confere de novo.', 409);
        $avisos = []; $divergente = false;
        foreach ((array)($body['itens'] ?? []) as $in) {
            if (!is_array($in)) continue;
            $itemId = (int)($in['item_id'] ?? $in['id'] ?? 0);
            if (!$itemId || !isset($in['quantidade_recebida'])) continue;
            $it = $one("SELECT * FROM `{$p}compras_itens` WHERE id = ? AND compra_id = ? LIMIT 1",
                [$itemId, $compraId]);
            if (!$it) continue;
            $novoRecebido = max(0, (float)$in['quantidade_recebida']);
            $anterior = $it['quantidade_recebida'] !== null
                ? (float)$it['quantidade_recebida'] : (float)$it['quantidade'];
            $delta = (int)round($novoRecebido) - (int)round($anterior);
            if ($delta !== 0 && !empty($it['produtos_id']) && !empty($it['estoque_aplicado'])) {
                $r = maposApiRequest($db, $cfg, $ctxFull, 'POST',
                    'produtos/' . (int)$it['produtos_id'] . '/estoque', ['quantidade' => $delta]);
                if (!$r['ok']) {
                    $avisos[] = 'Estoque de "' . $it['descricao'] . '" não ajustado (HTTP '
                        . $r['status'] . ' — confira se há estoque p/ baixar). Recebido não gravado neste item.';
                    continue;
                }
            }
            $exec("UPDATE `{$p}compras_itens` SET quantidade_recebida = ?,
                quantidade_estoque = ? WHERE id = ?",
                [$novoRecebido, (int)round($novoRecebido), $itemId]);
            if (abs($novoRecebido - (float)$it['quantidade']) > 0.0001) $divergente = true;
            $historico('compra', $compraId, 'conferencia',
                '"' . $it['descricao'] . '": nota ' . $it['quantidade']
                . ' × recebido ' . $novoRecebido . '.');
        }
        $exec("UPDATE `{$p}compras` SET conferencia_status = ? WHERE id = ?",
            [$divergente ? 'divergente' : 'conferida', $compraId]);
        return [200, ['compra' => $detalheCompra($compraId), 'avisos' => $avisos]];
    }
    case 'compras/gerar_equipamentos': {
        if (!$podeConfirmar) return $negado('pmComprasConfirmar');
        $compraId = (int)($body['compra_id'] ?? $body['id'] ?? 0);
        if (!$compraId || !$one("SELECT id FROM `{$p}compras` WHERE id = ? LIMIT 1", [$compraId])) {
            return $err('Compra não encontrada.', 404);
        }
        $res = $gerarEquipamentosCompra($compraId);
        return [200, ['compra' => $detalheCompra($compraId),
            'equipamentos' => $res['equipamentos'], 'avisos' => $res['avisos']]];
    }
    case 'compras/estornar': {
        // Estorno guiado de compra confirmada, retomável item a item:
        // 1) baixa o estoque que entrou; 2) exclui contas a pagar
        // (paga só com confirmação de reabrir); 3) devolve crédito do
        // fornecedor usado; 4) equipamentos serializados viram
        // inativos. Repetir continua sem duplicar.
        if (!$podeEstornar) return $negado('pmComprasEstornar');
        $compraId = (int)($body['compra_id'] ?? $body['id'] ?? 0);
        $motivo = mb_substr(trim((string)($body['motivo'] ?? '')), 0, 500);
        if (!$compraId) return $err('Informe a compra (compra_id).');
        if ($motivo === '') return $err('Informe o motivo do estorno.');
        $compra = $one("SELECT * FROM `{$p}compras` WHERE id = ? LIMIT 1", [$compraId]);
        if (!$compra) return $err('Compra não encontrada.', 404);
        if (!empty($compra['estornado_em'])) {
            return [200, ['compra' => $detalheCompra($compraId),
                'avisos' => ['Compra já estava estornada: nada foi estornado de novo.']]];
        }
        $avisos = []; $pendencias = [];
        // 1) Estoque
        $itens = $all("SELECT * FROM `{$p}compras_itens` WHERE compra_id = ? ORDER BY id", [$compraId]);
        foreach ($itens as $it) {
            if (empty($it['estoque_aplicado']) || !empty($it['estoque_estornado'])) continue;
            $qtd = (int)$it['quantidade_estoque'];
            if (empty($it['produtos_id']) || $qtd <= 0) {
                $exec("UPDATE `{$p}compras_itens` SET estoque_estornado = 1 WHERE id = ?", [(int)$it['id']]);
                continue;
            }
            $r = maposApiRequest($db, $cfg, $ctxFull, 'POST',
                'produtos/' . (int)$it['produtos_id'] . '/estoque', ['quantidade' => -$qtd]);
            if (!$r['ok']) {
                $pendencias[] = 'estoque de "' . $it['descricao'] . '" (HTTP ' . $r['status']
                    . ' — pode já ter vendido; ajuste o estoque e repita o estorno)';
                continue;
            }
            $exec("UPDATE `{$p}compras_itens` SET estoque_estornado = 1 WHERE id = ?", [(int)$it['id']]);
        }
        // 2) Financeiro
        $fin = $all("SELECT * FROM `{$p}compras_financeiro` WHERE compra_id = ? ORDER BY id", [$compraId]);
        $fin = $sincronizarFinanceiro($fin);
        foreach ($fin as $f) {
            if (empty($f['lancamento_id']) || (string)$f['status'] === 'estornado') continue;
            if ((string)$f['status'] === 'pago' && empty($body['confirmado_pago'])) {
                $pendencias[] = 'conta a pagar parcela ' . (int)$f['parcela']
                    . ' já paga — confirme "reabrir e excluir" p/ estornar mesmo assim';
                continue;
            }
            if ((string)$f['status'] === 'pago') {
                maposApiRequest($db, $cfg, $ctxFull, 'PATCH',
                    'lancamentos/' . (int)$f['lancamento_id'], ['pago' => false]);
            }
            $r = maposApiRequest($db, $cfg, $ctxFull, 'DELETE', 'lancamentos/' . (int)$f['lancamento_id']);
            if (!$r['ok'] && $r['status'] !== 404) {
                $pendencias[] = 'lançamento #' . (int)$f['lancamento_id'] . ' (HTTP ' . $r['status'] . ')';
                continue;
            }
            $exec("UPDATE `{$p}compras_financeiro` SET status = 'estornado' WHERE id = ?", [(int)$f['id']]);
        }
        if ($pendencias) {
            $historico('compra', $compraId, 'estorno_parcial',
                'Estorno parcial (' . $motivo . '); pendências: ' . implode('; ', $pendencias));
            return [200, ['compra' => $detalheCompra($compraId), 'estorno_completo' => false,
                'avisos' => ['Estorno parcial — falta resolver: ' . implode('; ', $pendencias)
                    . '. Repita o estorno depois; o que já estornou não duplica.']]];
        }
        // 3) Crédito do fornecedor usado volta
        $usos = $all("SELECT * FROM `{$p}compras_creditos_usos`
            WHERE compra_id = ? AND estornado = 0", [$compraId]);
        foreach ($usos as $uso) {
            $credito = $one("SELECT * FROM `{$p}compras_creditos` WHERE id = ? LIMIT 1",
                [(int)$uso['credito_id']]);
            if ($credito) {
                $novoSaldo = round((float)$credito['saldo'] + (float)$uso['valor'], 2);
                $exec("UPDATE `{$p}compras_creditos` SET saldo = ?, status = ? WHERE id = ?",
                    [$novoSaldo, $novoSaldo >= (float)$credito['valor'] - 0.005 ? 'disponivel' : 'parcial',
                     (int)$credito['id']]);
            }
            $exec("UPDATE `{$p}compras_creditos_usos` SET estornado = 1 WHERE id = ?", [(int)$uso['id']]);
        }
        if ($usos) $avisos[] = 'Crédito do fornecedor usado nesta compra foi devolvido.';
        // 4) Equipamentos serializados -> inativo
        foreach ($itens as $it) {
            $eqs = json_decode((string)($it['equipamentos_json'] ?? ''), true);
            if (!is_array($eqs) || !$eqs) continue;
            ensureEquipamentosSchema($conn, $p);
            foreach ($eqs as $serial => $eid) {
                $exec("UPDATE `{$p}equipamentos_ext` SET status = 'inativo'
                    WHERE equipamento_id = ? AND status = 'em_estoque'", [(int)$eid]);
            }
            $avisos[] = 'Equipamento(s) serializado(s) marcados inativos (confira se algum já foi vendido).';
        }
        $exec("UPDATE `{$p}compras` SET status = 'estornada', estornado_em = NOW(),
            estornado_motivo = ?, financeiro_status = 'estornado' WHERE id = ?",
            [$motivo, $compraId]);
        $historico('compra', $compraId, 'estornada', 'Compra estornada: ' . $motivo);
        $avisos[] = 'Compra estornada: estoque baixado, contas excluídas e crédito devolvido.';
        return [200, ['compra' => $detalheCompra($compraId),
            'estorno_completo' => true, 'avisos' => $avisos]];
    }
    case 'compras/exportar': {
        if (!$podeExportar) return $negado('pmComprasExportar');
        $formato = strtolower(trim((string)($query['formato'] ?? 'csv')));
        if (!in_array($formato, ['csv', 'xls'], true)) return $err('Formato inválido: use csv ou xls.');
        $tipoExp = trim((string)($query['tipo'] ?? 'compras'));
        $inicio = trim((string)($query['inicio'] ?? ''));
        $fim = trim((string)($query['fim'] ?? ''));
        $inicioDt = preg_match('/^\d{4}-\d{2}-\d{2}$/', $inicio) ? $inicio . ' 00:00:00' : date('Y-m-d 00:00:00', strtotime('-29 days'));
        $fimDt = preg_match('/^\d{4}-\d{2}-\d{2}$/', $fim) ? $fim . ' 23:59:59' : date('Y-m-d 23:59:59');
        $ini = substr($inicioDt, 0, 10); $fimD = substr($fimDt, 0, 10);
        if ($tipoExp === 'itens') {
            $rows = $all("SELECT c.codigo, c.fornecedor_nome, i.descricao, i.ean, i.quantidade,
                    i.quantidade_recebida, i.valor_unitario, i.valor_total, c.status
                FROM `{$p}compras_itens` i JOIN `{$p}compras` c ON c.id = i.compra_id
                WHERE c.created_at BETWEEN ? AND ? ORDER BY c.id DESC, i.id LIMIT 5000",
                [$inicioDt, $fimDt]);
            $arquivo = $exportarArquivo('compras-itens-' . $ini . '-a-' . $fimD,
                ['Compra', 'Fornecedor', 'Item', 'EAN', 'Qtd nota', 'Qtd recebida', 'Unitário', 'Total', 'Status'],
                array_map(fn($r) => [$r['codigo'], $r['fornecedor_nome'], $r['descricao'], $r['ean'],
                    (float)$r['quantidade'],
                    $r['quantidade_recebida'] === null ? '' : (float)$r['quantidade_recebida'],
                    (float)$r['valor_unitario'], (float)$r['valor_total'], $r['status']], $rows), $formato);
        } elseif ($tipoExp === 'devolucoes') {
            $rows = $all("SELECT codigo, tipo, fornecedor_nome, valor_total, destino_credito,
                    status, created_at FROM `{$p}compras_devolucoes`
                WHERE created_at BETWEEN ? AND ? ORDER BY id DESC LIMIT 5000", [$inicioDt, $fimDt]);
            $arquivo = $exportarArquivo('compras-devolucoes-' . $ini . '-a-' . $fimD,
                ['Código', 'Tipo', 'Fornecedor', 'Valor', 'Destino', 'Status', 'Data'],
                array_map(fn($r) => [$r['codigo'], $r['tipo'], $r['fornecedor_nome'],
                    (float)$r['valor_total'], $r['destino_credito'], $r['status'],
                    $r['created_at']], $rows), $formato);
        } elseif ($tipoExp === 'financeiro') {
            $rows = $all("SELECT f.tipo, f.parcela, f.parcelas_total, f.valor, f.vencimento,
                    f.status, f.forma_pagamento, COALESCE(c.fornecedor_nome, d.fornecedor_nome, '') fornecedor,
                    COALESCE(c.codigo, d.codigo, '') referencia
                FROM `{$p}compras_financeiro` f
                LEFT JOIN `{$p}compras` c ON c.id = f.compra_id
                LEFT JOIN `{$p}compras_devolucoes` d ON d.id = f.devolucao_id
                WHERE f.created_at BETWEEN ? AND ? ORDER BY f.vencimento LIMIT 5000",
                [$inicioDt, $fimDt]);
            $arquivo = $exportarArquivo('compras-financeiro-' . $ini . '-a-' . $fimD,
                ['Tipo', 'Parcela', 'Parcelas', 'Valor', 'Vencimento', 'Status', 'Forma', 'Fornecedor', 'Referência'],
                array_map(fn($r) => [$r['tipo'], (int)$r['parcela'], (int)$r['parcelas_total'],
                    (float)$r['valor'], $r['vencimento'], $r['status'], $r['forma_pagamento'],
                    $r['fornecedor'], $r['referencia']], $rows), $formato);
        } else {
            $rows = $all("SELECT codigo, origem, numero, fornecedor_nome, data_compra,
                    valor_total, credito_abatido, status, conferencia_status, financeiro_status
                FROM `{$p}compras` WHERE created_at BETWEEN ? AND ?
                ORDER BY id DESC LIMIT 5000", [$inicioDt, $fimDt]);
            $arquivo = $exportarArquivo('compras-' . $ini . '-a-' . $fimD,
                ['Código', 'Origem', 'NF-e', 'Fornecedor', 'Data', 'Total', 'Crédito abatido', 'Status', 'Conferência', 'Financeiro'],
                array_map(fn($r) => [$r['codigo'], $r['origem'], $r['numero'], $r['fornecedor_nome'],
                    $r['data_compra'], (float)$r['valor_total'], (float)$r['credito_abatido'],
                    $r['status'], $r['conferencia_status'] ?? '', $r['financeiro_status']], $rows), $formato);
        }
        return [200, ['arquivo' => $arquivo, 'inicio' => $ini, 'fim' => $fimD]];
    }
    case 'compras/relatorios': {
        if (!$podeAdmin) return $negado('pmComprasAdmin');
        $inicio = trim((string)($query['inicio'] ?? ''));
        $fim = trim((string)($query['fim'] ?? ''));
        $inicioDt = preg_match('/^\d{4}-\d{2}-\d{2}$/', $inicio) ? $inicio . ' 00:00:00' : date('Y-m-d 00:00:00', strtotime('-29 days'));
        $fimDt = preg_match('/^\d{4}-\d{2}-\d{2}$/', $fim) ? $fim . ' 23:59:59' : date('Y-m-d 23:59:59');
        $num = function (array $rows): array {
            foreach ($rows as &$r) foreach ($r as $k => $v) if (is_numeric($v) && !in_array($k, ['dia', 'mes', 'fornecedor', 'status', 'origem', 'tipo', 'descricao'], true)) $r[$k] = $v + 0;
            unset($r); return $rows;
        };
        $porFornecedor = $num($all("SELECT fornecedor_nome fornecedor, COUNT(*) quantidade,
            COALESCE(SUM(valor_total),0) total, COALESCE(SUM(credito_abatido),0) credito_abatido
            FROM `{$p}compras` WHERE created_at BETWEEN ? AND ?
            GROUP BY fornecedor_nome ORDER BY total DESC LIMIT 50", [$inicioDt, $fimDt]));
        $porStatus = $num($all("SELECT status, origem, COUNT(*) quantidade, COALESCE(SUM(valor_total),0) total
            FROM `{$p}compras` WHERE created_at BETWEEN ? AND ? GROUP BY status, origem ORDER BY status, origem",
            [$inicioDt, $fimDt]));
        $porDia = $num($all("SELECT DATE(created_at) dia, COUNT(*) quantidade, COALESCE(SUM(valor_total),0) total
            FROM `{$p}compras` WHERE created_at BETWEEN ? AND ? GROUP BY DATE(created_at) ORDER BY dia",
            [$inicioDt, $fimDt]));
        $topProdutos = $num($all("SELECT i.descricao, SUM(i.quantidade) quantidade,
            COALESCE(SUM(i.valor_total),0) total FROM `{$p}compras_itens` i
            JOIN `{$p}compras` c ON c.id = i.compra_id
            WHERE c.created_at BETWEEN ? AND ? GROUP BY i.descricao ORDER BY total DESC LIMIT 20",
            [$inicioDt, $fimDt]));
        $devolucoes = $num($all("SELECT tipo, status, destino_credito, COUNT(*) quantidade,
            COALESCE(SUM(valor_total),0) total FROM `{$p}compras_devolucoes`
            WHERE created_at BETWEEN ? AND ? GROUP BY tipo, status, destino_credito ORDER BY tipo, status",
            [$inicioDt, $fimDt]));
        // Financeiro: sincroniza pendentes recentes antes de somar.
        $pendentes = $all("SELECT * FROM `{$p}compras_financeiro` WHERE status = 'pendente' ORDER BY id DESC LIMIT 50");
        $sincronizarFinanceiro($pendentes);
        $financeiro = $num($all("SELECT tipo, status, COUNT(*) quantidade, COALESCE(SUM(valor),0) total
            FROM `{$p}compras_financeiro` GROUP BY tipo, status ORDER BY tipo, status"));
        $vencendo = $num($all("SELECT f.tipo, f.valor, f.vencimento, f.parcela, f.parcelas_total,
            COALESCE(c.fornecedor_nome, d.fornecedor_nome, '') fornecedor,
            COALESCE(c.codigo, d.codigo, '') referencia
            FROM `{$p}compras_financeiro` f
            LEFT JOIN `{$p}compras` c ON c.id = f.compra_id
            LEFT JOIN `{$p}compras_devolucoes` d ON d.id = f.devolucao_id
            WHERE f.status IN ('pendente','vencido') ORDER BY f.vencimento ASC LIMIT 30"));
        $creditos = $num($all("SELECT fornecedor_nome fornecedor, COUNT(*) quantidade,
            COALESCE(SUM(saldo),0) saldo FROM `{$p}compras_creditos`
            WHERE status IN ('disponivel','parcial') AND saldo > 0
            GROUP BY fornecedor_nome ORDER BY saldo DESC LIMIT 50"));
        $totais = $one("SELECT COUNT(*) quantidade, COALESCE(SUM(valor_total),0) total,
            COALESCE(SUM(credito_abatido),0) credito_abatido FROM `{$p}compras`
            WHERE created_at BETWEEN ? AND ?", [$inicioDt, $fimDt]) ?: [];
        return [200, ['inicio' => substr($inicioDt, 0, 10), 'fim' => substr($fimDt, 0, 10),
            'totais' => ['quantidade' => (int)($totais['quantidade'] ?? 0),
                'total' => round((float)($totais['total'] ?? 0), 2),
                'credito_abatido' => round((float)($totais['credito_abatido'] ?? 0), 2)],
            'por_fornecedor' => $porFornecedor, 'por_status_origem' => $porStatus,
            'por_dia' => $porDia, 'top_produtos' => $topProdutos,
            'devolucoes' => $devolucoes, 'financeiro' => $financeiro,
            'vencendo' => $vencendo, 'creditos_disponiveis' => $creditos]];
    }
    }
    } catch (Throwable $e) {
        error_log('[compras] ' . get_class($e) . ' ' . $e->getMessage() . ' @' . $e->getFile() . ':' . $e->getLine());
        return [500, ['code' => 'INTERNAL', 'message' => 'Erro tratado no Painel ao processar Compras. Tente de novo; se repetir, confira o log do Painel.']];
    } finally {
        $conn->close();
    }
    return [404, ['code' => 'NOT_FOUND', 'message' => 'Rota de Compras não encontrada.']];
}
