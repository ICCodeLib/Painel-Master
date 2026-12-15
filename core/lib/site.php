<?php
declare(strict_types=1);

/**
 * PAINEL Master — domínio: site (1.7.2m)
 * Backend do módulo Site (slug mapos-site): o Painel guarda a
 * configuração do site público de cada instalação, serve a página
 * pública (site.php, sem login), a API pública (api/site.php, p/
 * site hospedado em outro domínio consumir) e recebe pedidos de
 * orçamento. O módulo dentro da base só conversa pelas rotas
 * autenticadas site/* da API de módulos — nunca direto com a base.
 * Privacidade: visita é contador agregado por dia (sem IP/UA);
 * orçamento guarda só o que a pessoa digitou (+ hash do telefone
 * p/ anti-spam, sem IP cru). Contrato: docs/SITE-BACKEND.md.
 * Licença: MIT
 */

const PM_SITE_SLUG = 'mapos-site';

/** Tipos de empresa (extensível: tipo novo = entrada nova aqui). */
function siteTiposEmpresa(): array {
    return [
        [
            'id' => 'assistencia_celulares',
            'nome' => 'Assistência técnica (celulares e eletrônicos)',
            'descricao' => 'Conserto de celular, troca de tela, bateria e placa, com orçamento sem compromisso.',
            'tema_sugerido' => 'moderno_azul_dourado',
            'slogan_padrao' => 'Seu celular de volta, funcionando como novo.',
            'sobre_padrao' => 'A gente conserta celular e eletrônico todo dia: troca de tela, bateria, conector e placa. Você traz o aparelho, a gente avalia na hora e passa o orçamento sem compromisso. Aprovou, a gente faz — e você acompanha tudo pelo WhatsApp.',
            'servicos_padrao' => [
                ['titulo' => 'Troca de tela', 'texto' => 'Tela quebrada ou sem imagem? Trocamos com peça de qualidade e garantia do serviço.', 'icone' => 'smartphone'],
                ['titulo' => 'Bateria', 'texto' => 'Celular descarregando rápido ou estufado: bateria nova e teste de consumo.', 'icone' => 'battery-charging'],
                ['titulo' => 'Conector de carga', 'texto' => 'Não carrega ou só carrega em uma posição? A gente resolve.', 'icone' => 'plug-zap'],
                ['titulo' => 'Placa e molhado', 'texto' => 'Aparelho que não liga ou caiu na água: diagnóstico na placa, sem trocar peça à toa.', 'icone' => 'cpu'],
                ['titulo' => 'Câmera e áudio', 'texto' => 'Câmera embaçada, microfone ou alto-falante falhando: troca e teste na hora.', 'icone' => 'camera'],
                ['titulo' => 'Acessórios', 'texto' => 'Capinha, película, carregador e cabo originais e compatíveis.', 'icone' => 'headphones'],
            ],
            'widgets' => ['carrossel', 'servicos', 'destaques', 'orcamento', 'campanhas', 'mapa', 'contato', 'whatsapp', 'area_cliente', 'itens'],
        ],
        [
            'id' => 'tecnico_refrigeracao',
            'nome' => 'Técnico de refrigeração',
            'descricao' => 'Geladeira, freezer, ar-condicionado e câmara fria: conserto, instalação e manutenção.',
            'tema_sugerido' => 'claro',
            'slogan_padrao' => 'Gelando de novo, sem dor de cabeça.',
            'sobre_padrao' => 'Trabalhamos com refrigeração residencial e comercial: geladeira, freezer, ar-condicionado e câmara fria. A gente avalia, explica o problema em linguagem simples e passa o orçamento antes de mexer. Atendemos na sua casa ou na sua empresa, com garantia do serviço.',
            'servicos_padrao' => [
                ['titulo' => 'Geladeira e freezer', 'texto' => 'Não gela, gela demais ou faz barulho? Diagnóstico e conserto com peça de qualidade.', 'icone' => 'snowflake'],
                ['titulo' => 'Ar-condicionado', 'texto' => 'Instalação, limpeza, carga de gás e conserto de split e janela.', 'icone' => 'fan'],
                ['titulo' => 'Câmara fria', 'texto' => 'Manutenção preventiva e corretiva p/ mercado, açougue e restaurante não parar.', 'icone' => 'thermometer'],
                ['titulo' => 'Carga de gás e vazamento', 'texto' => 'A gente acha o vazamento, corrige e só depois completa o gás — do jeito certo.', 'icone' => 'gauge'],
                ['titulo' => 'Manutenção preventiva', 'texto' => 'Visita programada p/ seu equipamento não quebrar bem no dia de maior movimento.', 'icone' => 'clipboard-check'],
                ['titulo' => 'Atendimento no local', 'texto' => 'Chama no WhatsApp, conta o que aconteceu e a gente agenda a visita.', 'icone' => 'map-pin'],
            ],
            'widgets' => ['carrossel', 'servicos', 'destaques', 'orcamento', 'campanhas', 'mapa', 'contato', 'whatsapp', 'area_cliente', 'itens'],
        ],
        [
            'id' => 'mecanico',
            'nome' => 'Mecânico / oficina',
            'descricao' => 'Revisão, freio, suspensão, injeção e motor, com orçamento antes de mexer no carro.',
            'tema_sugerido' => 'escuro',
            'slogan_padrao' => 'Seu carro em boas mãos.',
            'sobre_padrao' => 'Oficina de confiança, daquelas que mostram a peça trocada e explicam o serviço sem enrolação. Você aprova o orçamento antes, acompanha pelo WhatsApp e retira o carro revisado, com garantia do que foi feito.',
            'servicos_padrao' => [
                ['titulo' => 'Revisão completa', 'texto' => 'Óleo, filtros, freios, correias e o check-up geral do carro, item por item.', 'icone' => 'clipboard-check'],
                ['titulo' => 'Freios e suspensão', 'texto' => 'Pastilha, disco, amortecedor e buchas: segurança em primeiro lugar.', 'icone' => 'disc'],
                ['titulo' => 'Injeção e diagnóstico', 'texto' => 'Luz acesa no painel ou carro falhando? Scanner e diagnóstico antes de trocar peça.', 'icone' => 'cpu'],
                ['titulo' => 'Motor e câmbio', 'texto' => 'Do vazamento de óleo ao serviço maior, com orçamento fechado antes de começar.', 'icone' => 'settings'],
                ['titulo' => 'Ar-condicionado automotivo', 'texto' => 'Carga de gás, higienização e conserto p/ você dirigir no fresquinho.', 'icone' => 'snowflake'],
                ['titulo' => 'Troca de óleo', 'texto' => 'Óleo e filtro certos pro seu carro, rapidinho e com revisão de cortesia.', 'icone' => 'droplet'],
            ],
            'widgets' => ['carrossel', 'servicos', 'destaques', 'orcamento', 'campanhas', 'mapa', 'contato', 'whatsapp', 'area_cliente', 'itens'],
        ],
        [
            'id' => 'atelie_costura_personalizacao',
            'nome' => 'Ateliê de costura e personalização',
            'descricao' => 'Ajustes, consertos, roupas sob medida e peças personalizadas feitas à mão.',
            'tema_sugerido' => 'verde',
            'slogan_padrao' => 'Feito à mão, do seu jeito.',
            'sobre_padrao' => 'Ateliê de costura e personalização: ajuste de roupa, conserto, peça sob medida e aquele presente personalizado que ninguém mais tem. Você traz a ideia (ou a roupa), a gente conversa, tira as medidas e entrega no prazo combinado.',
            'servicos_padrao' => [
                ['titulo' => 'Ajustes e consertos', 'texto' => 'Barra, cintura, zíper, botão e remendo bem feito, que nem parece que mexeu.', 'icone' => 'scissors'],
                ['titulo' => 'Roupa sob medida', 'texto' => 'Vestido, camisa, calça e uniforme feitos nas suas medidas, do seu gosto.', 'icone' => 'ruler'],
                ['titulo' => 'Personalização', 'texto' => 'Bordado, estampa e aplicação em camiseta, bolsa, enxoval e lembrancinha.', 'icone' => 'palette'],
                ['titulo' => 'Festa e ocasião especial', 'texto' => 'Vestido de festa, madrinha, formatura e fantasia sob encomenda.', 'icone' => 'shirt'],
                ['titulo' => 'Encomendas p/ empresas', 'texto' => 'Uniforme, brinde e peça personalizada em quantidade, com prazo combinado.', 'icone' => 'package'],
                ['titulo' => 'Orçamento pelo WhatsApp', 'texto' => 'Manda foto da peça e conta o que você quer: a gente responde com preço e prazo.', 'icone' => 'message-circle'],
            ],
            'widgets' => ['carrossel', 'servicos', 'destaques', 'orcamento', 'campanhas', 'mapa', 'contato', 'whatsapp', 'area_cliente', 'itens'],
        ],
    ];
}

function siteTipoEmpresa(string $id): ?array {
    foreach (siteTiposEmpresa() as $tipo) {
        if ($tipo['id'] === $id) return $tipo;
    }
    return null;
}

/**
 * Imagens padrão geradas de cada tipo de empresa (1.7.7m; conjunto
 * variado por seção na 1.8.7m): fotos originais sem marca/texto,
 * embutidas no Core (assets/site-padrao/) e no módulo Site
 * (files/site/img/, p/ o standalone em outro domínio). Cada seção
 * tem a sua (hero, galeria 1..5, sobre, destaques 1..3) — a mesma
 * foto não se repete pelo site. Sem foto própria, o site abre com
 * elas; foto própria sempre vence e trocar o tipo troca o conjunto
 * sozinho (nada fica gravado na config).
 */
function siteImagemPadraoPrefixo(string $tipo): string {
    return [
        'assistencia_celulares' => 'celulares',
        'tecnico_refrigeracao' => 'refrigeracao',
        'mecanico' => 'mecanico',
        'atelie_costura_personalizacao' => 'atelie',
    ][trim($tipo)] ?? '';
}

/** Arquivos do conjunto padrão do tipo, por seção. [] sem tipo. */
function siteImagensPadraoArquivos(string $tipo): array {
    $prefixo = siteImagemPadraoPrefixo($tipo);
    if ($prefixo === '') return [];
    // Ateliê: 4 de galeria (a 5ª cena virou o "sobre" no tema verde).
    $qtdGaleria = $prefixo === 'atelie' ? 4 : 5;
    $galeria = [];
    for ($i = 1; $i <= $qtdGaleria; $i++) {
        $galeria[] = "padrao-{$prefixo}-galeria-{$i}.jpg";
    }
    return [
        'hero' => "padrao-{$prefixo}-hero.jpg",
        'sobre' => "padrao-{$prefixo}-sobre.jpg",
        'galeria' => $galeria,
        'destaques' => [
            "padrao-{$prefixo}-destaque-1.jpg",
            "padrao-{$prefixo}-destaque-2.jpg",
            "padrao-{$prefixo}-destaque-3.jpg",
        ],
    ];
}

/**
 * Arquivo da imagem padrão da seção ('hero'|'sobre'|'galeria-N'|
 * 'destaque-N'); seção desconhecida cai no hero.
 */
function siteImagemPadraoArquivo(string $tipo, string $secao = 'hero'): string {
    $arquivos = siteImagensPadraoArquivos($tipo);
    if ($arquivos === []) return '';
    $secao = trim($secao);
    if ($secao === 'sobre') return $arquivos['sobre'];
    if (preg_match('/^(galeria|destaque)-(\d+)$/', $secao, $m)) {
        $lista = $m[1] === 'galeria' ? $arquivos['galeria'] : $arquivos['destaques'];
        return $lista[max(1, (int)$m[2]) - 1] ?? $arquivos['hero'];
    }
    return $arquivos['hero'];
}

/** URL pública da imagem padrão (rota do Painel, sem CDN). */
function siteImagemPadraoUrl(string $tipo, string $secao = 'hero'): string {
    if (siteImagemPadraoArquivo($tipo, $secao) === '') return '';
    $base = sitePainelBaseUrl();
    $path = '/index.php?api=site&route=padrao&tipo='
        . rawurlencode(trim($tipo)) . '&img=' . rawurlencode($secao)
        . '&v=' . PAINEL_MASTER_VERSION;
    return $base !== '' ? $base . $path : ltrim($path, '/');
}

/**
 * Conjunto padrão do tipo p/ o site público: hero, sobre, galeria
 * (fotos distintas, aspectos variados) e destaques. [] sem tipo.
 */
function siteImagensPadrao(string $tipo): array {
    if (siteImagemPadraoPrefixo($tipo) === '') return [];
    $aspectos = ['4/3', '3/4', '16/10', '4/3', '3/4'];
    $galeria = [];
    foreach (siteImagensPadraoArquivos($tipo)['galeria'] as $i => $arq) {
        $galeria[] = [
            'imagem' => siteImagemPadraoUrl($tipo, 'galeria-' . ($i + 1)),
            'legenda' => '', 'destaque' => false, 'padrao' => true,
            'foco' => '50% 50%', 'aspecto' => $aspectos[$i % count($aspectos)],
        ];
    }
    $destaques = [];
    for ($i = 1; $i <= 3; $i++) {
        $destaques[] = siteImagemPadraoUrl($tipo, 'destaque-' . $i);
    }
    return [
        'hero' => siteImagemPadraoUrl($tipo, 'hero'),
        'sobre' => siteImagemPadraoUrl($tipo, 'sobre'),
        'galeria' => $galeria,
        'destaques' => $destaques,
    ];
}

/** Arquivo da imagem padrão p/ servir publicamente (whitelist). */
function siteImagemPadraoParaServir(string $tipo, string $secao = 'hero'): ?array {
    $arquivo = siteImagemPadraoArquivo($tipo, $secao);
    if ($arquivo === '') return null;
    $caminho = dirname(__DIR__) . '/assets/site-padrao/' . $arquivo;
    if (!is_file($caminho)) return null;
    return ['arquivo' => $arquivo, 'caminho' => $caminho,
        'mime' => 'image/jpeg'];
}

/** Temas do site público; cor configurada na tela sobrescreve o tema. */
function siteTemas(): array {
    return [
        ['id' => 'moderno_azul_dourado', 'nome' => 'Moderno azul e dourado',
         'cor_primaria' => '#0b2a5b', 'cor_destaque' => '#d4a017',
         'cor_fundo' => '#f6f8fc', 'cor_texto' => '#16233a'],
        ['id' => 'verde', 'nome' => 'Verde',
         'cor_primaria' => '#14532d', 'cor_destaque' => '#22c55e',
         'cor_fundo' => '#f4faf5', 'cor_texto' => '#17251b'],
        ['id' => 'escuro', 'nome' => 'Escuro',
         'cor_primaria' => '#111827', 'cor_destaque' => '#f59e0b',
         'cor_fundo' => '#0b1220', 'cor_texto' => '#e5e7eb'],
        ['id' => 'vermelho', 'nome' => 'Vermelho',
         'cor_primaria' => '#7f1d1d', 'cor_destaque' => '#ef4444',
         'cor_fundo' => '#fdf6f6', 'cor_texto' => '#2a1515'],
        ['id' => 'roxo', 'nome' => 'Roxo',
         'cor_primaria' => '#4c1d95', 'cor_destaque' => '#a78bfa',
         'cor_fundo' => '#f8f6fd', 'cor_texto' => '#211638'],
        ['id' => 'grafite', 'nome' => 'Grafite',
         'cor_primaria' => '#27272a', 'cor_destaque' => '#f59e0b',
         'cor_fundo' => '#f7f7f8', 'cor_texto' => '#1d1d20'],
        ['id' => 'claro', 'nome' => 'Claro',
         'cor_primaria' => '#2563eb', 'cor_destaque' => '#f97316',
         'cor_fundo' => '#ffffff', 'cor_texto' => '#1f2937'],
    ];
}

/** Ids que a tela já enviou em versões anteriores -> id atual. */
function siteTemaIdNormalizar(string $id): string {
    $id = trim($id);
    return ['azul-dourado' => 'moderno_azul_dourado',
        'azul_dourado' => 'moderno_azul_dourado'][$id] ?? $id;
}

function siteTema(string $id): array {
    $id = siteTemaIdNormalizar($id);
    foreach (siteTemas() as $tema) {
        if ($tema['id'] === $id) return $tema;
    }
    return siteTemas()[0];
}

/**
 * As cores gravadas são só o preenchimento automático do tema
 * (vazias ou iguais ao par do tema atual)? Cor diferente do tema é
 * escolha da pessoa e nunca é apagada pela correção de tema.
 */
function siteCoresSaoDoTema(array $cfg, array $tema): bool {
    $prim = siteCor($cfg['cor_primaria'] ?? '');
    $dest = siteCor($cfg['cor_destaque'] ?? '');
    return ($prim === '' || $prim === $tema['cor_primaria'])
        && ($dest === '' || $dest === $tema['cor_destaque']);
}

/**
 * Tema/cores que o site realmente usa. Regra (1.8.7m): o tema do
 * tipo de empresa manda (assistência = azul escuro + dourado,
 * refrigeração = claro, mecânico = escuro, ateliê = verde) quando
 * a pessoa não escolheu outro tema de propósito
 * (tema_personalizado). Config antiga gravada com outro tema sem
 * essa marca — ex.: assistente salvou "escuro" p/ assistência e o
 * site ficou preto, longe do exemplo — volta p/ o tema do tipo;
 * cor personalizada (diferente do tema) é mantida sempre. Quem
 * escolher outro tema na tela marca tema_personalizado e fica.
 */
function siteTemaEfetivo(array $cfg): array {
    $tema = siteTema((string)($cfg['tema'] ?? ''));
    $tipo = siteTipoEmpresa((string)($cfg['tipo_empresa'] ?? ''));
    if ($tipo && empty($cfg['tema_personalizado'])
        && $tema['id'] !== (string)$tipo['tema_sugerido']
        && siteCoresSaoDoTema($cfg, $tema)) {
        $tema = siteTema((string)$tipo['tema_sugerido']);
        return ['tema' => $tema['id'],
            'cor_primaria' => $tema['cor_primaria'],
            'cor_destaque' => $tema['cor_destaque'],
            'cor_fundo' => $tema['cor_fundo'],
            'cor_texto' => $tema['cor_texto']];
    }
    $prim = siteCor($cfg['cor_primaria'] ?? '');
    $dest = siteCor($cfg['cor_destaque'] ?? '');
    return ['tema' => $tema['id'],
        'cor_primaria' => $prim !== '' && $prim !== $tema['cor_primaria']
            ? $prim : $tema['cor_primaria'],
        'cor_destaque' => $dest !== '' && $dest !== $tema['cor_destaque']
            ? $dest : $tema['cor_destaque'],
        'cor_fundo' => $tema['cor_fundo'],
        'cor_texto' => $tema['cor_texto']];
}

/**
 * Config como a tela do módulo deve mostrar: tema efetivo e cor só
 * quando personalizada (vazia = cor do tema), p/ a tela não gravar
 * de novo o preenchimento automático como se fosse escolha.
 */
function siteConfigParaTela(array $cfg): array {
    $efetivo = siteTemaEfetivo($cfg);
    $tema = siteTema($efetivo['tema']);
    $cfg['tema'] = $efetivo['tema'];
    $cfg['cor_primaria'] = $efetivo['cor_primaria'] === $tema['cor_primaria']
        ? '' : $efetivo['cor_primaria'];
    $cfg['cor_destaque'] = $efetivo['cor_destaque'] === $tema['cor_destaque']
        ? '' : $efetivo['cor_destaque'];
    $cfg['tema_personalizado'] = !empty($cfg['tema_personalizado']);
    return $cfg;
}

/** Tabelas do Site no banco do Painel (SQLite e MySQLi, idempotente). */
function ensureSiteSchema(LocalDbAdapter $db): void {
    frenteCExecDdl($db, [
        "CREATE TABLE IF NOT EXISTS ext_site_config (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            installation_id INTEGER NOT NULL UNIQUE,
            slug TEXT NULL UNIQUE,
            dominio TEXT NULL UNIQUE,
            chave_publica_hash TEXT NOT NULL DEFAULT '',
            chave_publica_prefixo TEXT NOT NULL DEFAULT '',
            config_json TEXT NOT NULL DEFAULT '{}',
            rascunho_json TEXT NULL,
            configurado INTEGER NOT NULL DEFAULT 0,
            publicado INTEGER NOT NULL DEFAULT 0,
            created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
        )",
        "CREATE TABLE IF NOT EXISTS ext_site_orcamentos (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            installation_id INTEGER NOT NULL,
            nome TEXT NOT NULL DEFAULT '',
            telefone TEXT NOT NULL DEFAULT '',
            telefone_hash TEXT NOT NULL DEFAULT '',
            email TEXT NOT NULL DEFAULT '',
            servico TEXT NOT NULL DEFAULT '',
            mensagem TEXT NOT NULL DEFAULT '',
            origem TEXT NOT NULL DEFAULT 'site',
            status TEXT NOT NULL DEFAULT 'novo',
            created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
        )",
        "CREATE INDEX IF NOT EXISTS idx_site_orc_inst ON ext_site_orcamentos (installation_id, id)",
        "CREATE TABLE IF NOT EXISTS ext_site_orcamento_anexos (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            installation_id INTEGER NOT NULL,
            orcamento_id INTEGER NOT NULL,
            arquivo TEXT NOT NULL UNIQUE,
            nome_original TEXT NOT NULL DEFAULT '',
            mime TEXT NOT NULL DEFAULT '',
            tamanho_bytes INTEGER NOT NULL DEFAULT 0,
            hash TEXT NOT NULL DEFAULT '',
            os_enviado_em TEXT NULL,
            created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
        )",
        "CREATE INDEX IF NOT EXISTS idx_site_anexo_orc ON ext_site_orcamento_anexos (installation_id, orcamento_id)",
        "CREATE TABLE IF NOT EXISTS ext_site_midia (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            installation_id INTEGER NOT NULL,
            arquivo TEXT NOT NULL UNIQUE,
            nome TEXT NOT NULL DEFAULT '',
            mime TEXT NOT NULL DEFAULT '',
            tamanho_bytes INTEGER NOT NULL DEFAULT 0,
            criado_por TEXT NOT NULL DEFAULT '',
            created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
        )",
        "CREATE INDEX IF NOT EXISTS idx_site_midia_inst ON ext_site_midia (installation_id, id)",
        "CREATE TABLE IF NOT EXISTS ext_site_historico (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            installation_id INTEGER NOT NULL,
            acao TEXT NOT NULL DEFAULT '',
            usuario TEXT NOT NULL DEFAULT '',
            detalhe TEXT NOT NULL DEFAULT '',
            created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
        )",
        "CREATE INDEX IF NOT EXISTS idx_site_hist_inst ON ext_site_historico (installation_id, id)",
        "CREATE TABLE IF NOT EXISTS ext_site_visitas (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            installation_id INTEGER NOT NULL,
            dia TEXT NOT NULL,
            total INTEGER NOT NULL DEFAULT 0,
            UNIQUE (installation_id, dia)
        )",
    ], [
        "CREATE TABLE IF NOT EXISTS ext_site_config (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            installation_id INT NOT NULL,
            slug VARCHAR(80) NULL,
            dominio VARCHAR(190) NULL,
            chave_publica_hash VARCHAR(128) NOT NULL DEFAULT '',
            chave_publica_prefixo VARCHAR(16) NOT NULL DEFAULT '',
            config_json MEDIUMTEXT NOT NULL,
            rascunho_json MEDIUMTEXT NULL,
            configurado TINYINT(1) NOT NULL DEFAULT 0,
            publicado TINYINT(1) NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY uq_site_instalacao (installation_id),
            UNIQUE KEY uq_site_slug (slug),
            UNIQUE KEY uq_site_dominio (dominio)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS ext_site_orcamentos (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            installation_id INT NOT NULL,
            nome VARCHAR(120) NOT NULL DEFAULT '',
            telefone VARCHAR(32) NOT NULL DEFAULT '',
            telefone_hash VARCHAR(64) NOT NULL DEFAULT '',
            email VARCHAR(180) NOT NULL DEFAULT '',
            servico VARCHAR(120) NOT NULL DEFAULT '',
            mensagem TEXT NOT NULL,
            origem VARCHAR(24) NOT NULL DEFAULT 'site',
            status VARCHAR(16) NOT NULL DEFAULT 'novo',
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_site_orc_inst (installation_id, id),
            KEY idx_site_orc_tel (telefone_hash, created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS ext_site_orcamento_anexos (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            installation_id INT NOT NULL,
            orcamento_id INT UNSIGNED NOT NULL,
            arquivo VARCHAR(120) NOT NULL,
            nome_original VARCHAR(190) NOT NULL DEFAULT '',
            mime VARCHAR(80) NOT NULL DEFAULT '',
            tamanho_bytes INT NOT NULL DEFAULT 0,
            hash VARCHAR(64) NOT NULL DEFAULT '',
            os_enviado_em DATETIME NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY uq_site_anexo_arquivo (arquivo),
            KEY idx_site_anexo_orc (installation_id, orcamento_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS ext_site_midia (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            installation_id INT NOT NULL,
            arquivo VARCHAR(120) NOT NULL,
            nome VARCHAR(180) NOT NULL DEFAULT '',
            mime VARCHAR(80) NOT NULL DEFAULT '',
            tamanho_bytes INT NOT NULL DEFAULT 0,
            criado_por VARCHAR(120) NOT NULL DEFAULT '',
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY uq_site_midia_arquivo (arquivo),
            KEY idx_site_midia_inst (installation_id, id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS ext_site_historico (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            installation_id INT NOT NULL,
            acao VARCHAR(32) NOT NULL DEFAULT '',
            usuario VARCHAR(120) NOT NULL DEFAULT '',
            detalhe VARCHAR(240) NOT NULL DEFAULT '',
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_site_hist_inst (installation_id, id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS ext_site_visitas (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            installation_id INT NOT NULL,
            dia DATE NOT NULL,
            total INT NOT NULL DEFAULT 0,
            PRIMARY KEY (id),
            UNIQUE KEY uq_site_visita_dia (installation_id, dia)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    ]);
    // Coluna nova em banco que já existia (rascunho separado do
    // publicado): adiciona 1x, erro de "já existe" é ignorado.
    try {
        $db->query($db->driver === 'sqlite'
            ? 'ALTER TABLE ext_site_config ADD COLUMN rascunho_json TEXT NULL'
            : 'ALTER TABLE ext_site_config ADD COLUMN rascunho_json MEDIUMTEXT NULL');
    } catch (Throwable $e) { /* coluna já existe */ }
    // Conversão do orçamento (cliente/OS/pedido) sem duplicar:
    // ids gerados ficam gravados; repetir devolve os mesmos.
    foreach (['cliente_id', 'os_id', 'pedido_id', 'venda_id', 'produto_id'] as $colConv) {
        try {
            $db->query($db->driver === 'sqlite'
                ? "ALTER TABLE ext_site_orcamentos ADD COLUMN {$colConv} INTEGER NULL"
                : "ALTER TABLE ext_site_orcamentos ADD COLUMN {$colConv} INT NULL");
        } catch (Throwable $e) { /* coluna já existe */ }
    }
    foreach (['convertido_em', 'convertido_por', 'conteudo_hash',
        'criado_por', 'atendido_por'] as $colConv) {
        try {
            $db->query($db->driver === 'sqlite'
                ? "ALTER TABLE ext_site_orcamentos ADD COLUMN {$colConv} TEXT NULL"
                : "ALTER TABLE ext_site_orcamentos ADD COLUMN {$colConv} VARCHAR(120) NULL");
        } catch (Throwable $e) { /* coluna já existe */ }
    }
}

function siteBool($v, bool $padrao = false): bool {
    if ($v === null) return $padrao;
    if (is_bool($v)) return $v;
    if (is_numeric($v)) return (int)$v !== 0;
    return in_array(strtolower(trim((string)$v)), ['1', 'true', 'sim', 'on', 'yes'], true);
}

function siteTexto($v, int $max): string {
    return mb_substr(trim(preg_replace('/\s+/u', ' ', (string)($v ?? ''))), 0, $max);
}

function siteTextoLongo($v, int $max): string {
    $t = trim(str_replace(["\r\n", "\r"], "\n", (string)($v ?? '')));
    $t = preg_replace("/\n{3,}/", "\n\n", $t);
    return mb_substr(trim((string)$t), 0, $max);
}

/** Cor #rgb/#rrggbb normalizada, ou '' se inválida/vazia. */
function siteCor($v): string {
    $c = strtolower(trim((string)($v ?? '')));
    if (preg_match('/^#([0-9a-f]{3})$/', $c, $m)) {
        $c = '#' . $m[1][0] . $m[1][0] . $m[1][1] . $m[1][1] . $m[1][2] . $m[1][2];
    }
    return preg_match('/^#[0-9a-f]{6}$/', $c) ? $c : '';
}

/**
 * URL de imagem/link do site: http(s), relativa (/uploads/...) ou,
 * p/ link, tel:/mailto:. javascript:/data: e espaço/aspas fora.
 */
function siteUrl($v, bool $link = false): string {
    $u = trim((string)($v ?? ''));
    if ($u === '' || mb_strlen($u) > 600 || preg_match('/[\s<>"\']/', $u)) return '';
    if (str_starts_with($u, '//')) $u = 'https:' . $u;
    if (preg_match('#^https?://#i', $u)) return $u;
    if ($link && preg_match('#^(tel:\+?[0-9]+|mailto:[^@\s]+@[^@\s]+)$#i', $u)) return $u;
    if (preg_match('#^[a-z0-9._~/-]+(\?[a-z0-9._~=&%+-]*)?$#i', $u)
        && !str_contains($u, '..')) {
        return $u;
    }
    return '';
}

function siteSlugNormalizar(string $slug): string {
    $slug = mb_strtolower(trim($slug));
    $slug = strtr($slug, ['á'=>'a','à'=>'a','ã'=>'a','â'=>'a','é'=>'e','ê'=>'e',
        'í'=>'i','ó'=>'o','õ'=>'o','ô'=>'o','ú'=>'u','ç'=>'c','ñ'=>'n']);
    $slug = preg_replace('/[^a-z0-9]+/', '-', $slug);
    return mb_substr(trim((string)$slug, '-'), 0, 80);
}

function siteDominioNormalizar(string $dominio): string {
    $d = strtolower(trim($dominio));
    $d = preg_replace('#^https?://#', '', $d);
    $d = explode('/', (string)$d)[0];
    $d = preg_replace('/:\d+$/', '', (string)$d);
    if (str_starts_with((string)$d, 'www.')) $d = substr((string)$d, 4);
    return trim((string)$d, '.');
}

function siteDominioValido(string $dominio): bool {
    if (function_exists('ddnsDominioValido')) return ddnsDominioValido($dominio);
    return (bool)preg_match('/^(?=.{1,190}$)([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,}$/', $dominio);
}

/** Seções que o editor de layout monta (ordem padrão = ordem do site). */
function siteSecoesLayout(): array {
    return [
        ['id' => 'hero', 'nome' => 'Chamada principal', 'titulo' => '', 'subtitulo' => ''],
        ['id' => 'carrossel', 'nome' => 'Carrossel de fotos', 'titulo' => '', 'subtitulo' => ''],
        ['id' => 'servicos', 'nome' => 'Serviços', 'titulo' => 'O que a gente faz',
         'subtitulo' => 'Serviço com garantia e preço combinado antes de começar.'],
        ['id' => 'destaques', 'nome' => 'Destaques', 'titulo' => 'Destaques',
         'subtitulo' => 'Confira as ofertas e novidades.'],
        ['id' => 'itens', 'nome' => 'Produtos e serviços', 'titulo' => 'Produtos e serviços',
         'subtitulo' => 'Selecionados pra você. Chama no WhatsApp p/ saber mais.'],
        ['id' => 'galeria', 'nome' => 'Galeria de fotos', 'titulo' => 'Nosso trabalho',
         'subtitulo' => 'Fotos reais do dia a dia por aqui.'],
        ['id' => 'campanhas', 'nome' => 'Promoções', 'titulo' => 'Promoções',
         'subtitulo' => 'Aproveita que é por tempo limitado.'],
        ['id' => 'depoimentos', 'nome' => 'Depoimentos', 'titulo' => 'Quem já foi atendido',
         'subtitulo' => 'O que os clientes contam da gente.'],
        ['id' => 'sobre', 'nome' => 'Sobre', 'titulo' => 'Sobre nós', 'subtitulo' => ''],
        ['id' => 'faq', 'nome' => 'Perguntas frequentes', 'titulo' => 'Perguntas frequentes',
         'subtitulo' => 'As dúvidas que mais chegam pra gente.'],
        ['id' => 'orcamento', 'nome' => 'Orçamento', 'titulo' => 'Orçamento sem compromisso',
         'subtitulo' => 'Conta o que você precisa. A gente responde rápido, sem custo.'],
        ['id' => 'mapa', 'nome' => 'Mapa', 'titulo' => 'Como chegar', 'subtitulo' => ''],
        ['id' => 'contato', 'nome' => 'Contato', 'titulo' => 'Contato',
         'subtitulo' => 'Chama a gente — respondemos no horário de funcionamento.'],
    ];
}

/**
 * Layout completo e válido: seções conhecidas na ordem salva, cada
 * uma 1x, com ativo/título/subtítulo/fundo; seção nova (versão
 * futura) entra no fim ligada, p/ site antigo não perder bloco.
 */
function siteLayoutNormalizar($in): array {
    $defs = [];
    foreach (siteSecoesLayout() as $d) $defs[$d['id']] = $d;
    $out = [];
    $vistos = [];
    foreach (is_array($in) ? $in : [] as $item) {
        if (!is_array($item)) continue;
        $id = trim((string)($item['id'] ?? ''));
        if (!isset($defs[$id]) || isset($vistos[$id])) continue;
        $vistos[$id] = true;
        $fundo = trim((string)($item['fundo'] ?? 'padrao'));
        $out[] = [
            'id' => $id, 'nome' => $defs[$id]['nome'],
            'ativo' => siteBool($item['ativo'] ?? null, true),
            'titulo' => array_key_exists('titulo', $item)
                ? siteTexto($item['titulo'], 120) : $defs[$id]['titulo'],
            'subtitulo' => array_key_exists('subtitulo', $item)
                ? siteTexto($item['subtitulo'], 240) : $defs[$id]['subtitulo'],
            'fundo' => in_array($fundo, ['padrao', 'claro', 'escuro', 'destaque'], true)
                ? $fundo : 'padrao',
            'cor_fundo' => siteCor($item['cor_fundo'] ?? ''),
        ];
    }
    foreach ($defs as $id => $d) {
        if (!isset($vistos[$id])) {
            $nova = ['id' => $id, 'nome' => $d['nome'], 'ativo' => true,
                'titulo' => $d['titulo'], 'subtitulo' => $d['subtitulo'],
                'fundo' => 'padrao', 'cor_fundo' => ''];
            if ($id === 'faq') {
                // Seção nova em layout antigo: entra antes do
                // orçamento (posição do padrão), não depois do contato.
                $pos = null;
                foreach ($out as $i => $sec) {
                    if ($sec['id'] === 'orcamento') { $pos = $i; break; }
                }
                if ($pos !== null) {
                    array_splice($out, $pos, 0, [$nova]);
                    continue;
                }
            }
            $out[] = $nova;
        }
    }
    return $out;
}

/** Config vazia/padrão (antes de configurar, a tela monta o assistente). */
function siteConfigPadrao(): array {
    return [
        'tipo_empresa' => '', 'tema' => 'moderno_azul_dourado',
        'tema_personalizado' => false,
        'cor_primaria' => '', 'cor_destaque' => '',
        'nome_empresa' => '', 'slogan' => '', 'logo_url' => '',
        'telefone' => '', 'whatsapp' => '', 'email' => '',
        'endereco' => '', 'cidade' => '', 'uf' => '', 'horario' => '',
        'sobre' => '', 'servicos' => [], 'destaques' => [], 'carrossel' => [],
        'itens_site' => [],
        'campanhas_ids' => [], 'dominio_publico' => '', 'slug' => '',
        'publicado' => false, 'seo_titulo' => '', 'seo_descricao' => '',
        'mapa_endereco' => '', 'mostrar_precos' => true, 'area_cliente_url' => '',
        'hero_titulo' => '', 'hero_texto' => '', 'hero_preco_texto' => '',
        'hero_imagem_url' => '', 'instagram' => '', 'facebook' => '',
        'galeria' => [], 'depoimentos' => [], 'layout' => siteLayoutNormalizar([]),
        // Funcionamento/informações da empresa local (1.7.7m).
        'horario_inicio' => '', 'horario_fim' => '',
        'dias_funcionamento' => [1, 2, 3, 4, 5, 6],
        'formas_pagamento' => [], 'area_atendimento' => '',
        'garantia_texto' => '', 'faq' => [], 'privacidade_url' => '',
    ];
}

/**
 * Valida/normaliza a config enviada pelo módulo, mesclando por cima
 * da atual (campo ausente mantém; campo presente, mesmo vazio,
 * substitui — o assistente pode salvar em etapas). Na primeira vez,
 * serviço/slogan/sobre/tema ausentes nascem do tipo de empresa.
 * Retorna [erro|null, config].
 */
function siteConfigNormalizar(array $in, array $atual = []): array {
    $cfg = array_merge(siteConfigPadrao(), $atual);
    // Nomes que a tela do módulo usa -> nome do contrato.
    foreach (['nome' => 'nome_empresa', 'mapa_query' => 'mapa_endereco'] as $de => $para) {
        if (!array_key_exists($para, $in) && array_key_exists($de, $in)) $in[$para] = $in[$de];
    }
    $tem = static fn(string $k): bool => array_key_exists($k, $in);

    if ($tem('tipo_empresa')) {
        $tipoId = trim((string)$in['tipo_empresa']);
        if ($tipoId !== '' && !siteTipoEmpresa($tipoId)) {
            return ['Tipo de empresa inválido.', $cfg];
        }
        $cfg['tipo_empresa'] = $tipoId;
    }
    $tipo = siteTipoEmpresa((string)$cfg['tipo_empresa']);
    if ($tem('tema_personalizado')) {
        $cfg['tema_personalizado'] = siteBool($in['tema_personalizado'], false);
    }
    if ($tem('tema')) {
        $temaId = siteTemaIdNormalizar((string)$in['tema']);
        $ids = array_column(siteTemas(), 'id');
        if ($temaId !== '' && !in_array($temaId, $ids, true)) {
            return ['Tema inválido.', $cfg];
        }
        $cfg['tema'] = $temaId !== '' ? $temaId : (string)($tipo['tema_sugerido'] ?? 'moderno_azul_dourado');
    } elseif ($tipo && empty($atual['tema'])) {
        $cfg['tema'] = (string)$tipo['tema_sugerido'];
    }
    foreach (['cor_primaria', 'cor_destaque'] as $k) {
        if ($tem($k)) {
            $cor = siteCor($in[$k]);
            if (trim((string)$in[$k]) !== '' && $cor === '') {
                return ['Cor inválida em ' . $k . ' (use #rrggbb).', $cfg];
            }
            $cfg[$k] = $cor;
        }
    }
    // Tema gravado sem marca de escolha e com as cores automáticas
    // do próprio tema (tela antiga preenchia a cor do tema no
    // campo) não é escolha: o tema do tipo manda (siteTemaEfetivo).
    // Trocar o tipo sem tema personalizado troca o tema junto.
    $tipoMudou = $tem('tipo_empresa')
        && (string)($atual['tipo_empresa'] ?? '') !== ''
        && (string)$atual['tipo_empresa'] !== (string)$cfg['tipo_empresa'];
    if ($tipo && empty($cfg['tema_personalizado'])
        && ($tipoMudou || siteCoresSaoDoTema($cfg, siteTema((string)$cfg['tema'])))) {
        if ($tipoMudou) {
            $cfg['tema'] = (string)$tipo['tema_sugerido'];
            if (siteCoresSaoDoTema($cfg, siteTema((string)($atual['tema'] ?? '')))) {
                $cfg['cor_primaria'] = '';
                $cfg['cor_destaque'] = '';
            }
        }
    } elseif ($tem('tema') && !$tem('tema_personalizado')
        && !siteCoresSaoDoTema($cfg, siteTema((string)$cfg['tema']))) {
        // Tema + cor própria sem marca: escolha de propósito.
        $cfg['tema_personalizado'] = true;
    }
    $textos = ['nome_empresa' => 120, 'slogan' => 160, 'telefone' => 32,
        'whatsapp' => 32, 'email' => 180, 'endereco' => 240, 'cidade' => 80,
        'horario' => 240, 'seo_titulo' => 120, 'seo_descricao' => 300,
        'mapa_endereco' => 240, 'hero_titulo' => 160,
        'hero_preco_texto' => 80, 'instagram' => 200, 'facebook' => 200];
    foreach ($textos as $k => $max) {
        if ($tem($k)) $cfg[$k] = siteTexto($in[$k], $max);
    }
    if ($tem('uf')) {
        $uf = strtoupper(siteTexto($in['uf'], 2));
        if ($uf !== '' && !preg_match('/^[A-Z]{2}$/', $uf)) return ['UF inválida.', $cfg];
        $cfg['uf'] = $uf;
    }
    if ($tem('email') && $cfg['email'] !== ''
        && !filter_var($cfg['email'], FILTER_VALIDATE_EMAIL)) {
        return ['E-mail inválido.', $cfg];
    }
    if ($tem('logo_url')) {
        $cfg['logo_url'] = siteUrl($in['logo_url']);
        if (trim((string)$in['logo_url']) !== '' && $cfg['logo_url'] === '') {
            return ['URL do logo inválida.', $cfg];
        }
    }
    if ($tem('area_cliente_url')) {
        // Vazio = padrão (endereço da base/instalação, resolvido na
        // leitura pública/estado); preenchido tem que ser link válido.
        $cfg['area_cliente_url'] = siteUrl($in['area_cliente_url'], true);
        if (trim((string)$in['area_cliente_url']) !== '' && $cfg['area_cliente_url'] === '') {
            return ['URL da área do cliente inválida.', $cfg];
        }
    }
    if ($tem('hero_texto')) $cfg['hero_texto'] = siteTextoLongo($in['hero_texto'], 600);
    if ($tem('hero_imagem_url')) {
        $cfg['hero_imagem_url'] = siteUrl($in['hero_imagem_url']);
        if (trim((string)$in['hero_imagem_url']) !== '' && $cfg['hero_imagem_url'] === '') {
            return ['URL da foto em destaque inválida.', $cfg];
        }
    }
    if ($tem('sobre')) {
        $cfg['sobre'] = siteTextoLongo($in['sobre'], 3000);
    } elseif ($tipo && empty($atual['sobre'])) {
        $cfg['sobre'] = (string)$tipo['sobre_padrao'];
    }
    if (!$tem('slogan') && $tipo && empty($atual['slogan'])) {
        $cfg['slogan'] = (string)$tipo['slogan_padrao'];
    }
    if ($tem('servicos')) {
        if (!is_array($in['servicos'])) return ['Serviços inválidos.', $cfg];
        $lista = [];
        foreach (array_slice($in['servicos'], 0, 24) as $s) {
            if (!is_array($s)) continue;
            $titulo = siteTexto($s['titulo'] ?? '', 120);
            if ($titulo === '') continue;
            $icone = preg_replace('/[^a-z0-9-]/', '', strtolower((string)($s['icone'] ?? '')));
            $lista[] = ['titulo' => $titulo,
                'texto' => siteTextoLongo($s['texto'] ?? '', 600),
                'icone' => mb_substr((string)$icone, 0, 40) ?: 'check'];
        }
        $cfg['servicos'] = $lista;
    } elseif ($tipo && empty($atual['servicos'])) {
        $cfg['servicos'] = $tipo['servicos_padrao'];
    }
    foreach (['destaques' => 12, 'carrossel' => 8] as $k => $limite) {
        if (!$tem($k)) continue;
        if (!is_array($in[$k])) return [ucfirst($k) . ' inválidos.', $cfg];
        $lista = [];
        foreach (array_slice($in[$k], 0, $limite) as $d) {
            if (!is_array($d)) continue;
            $titulo = siteTexto($d['titulo'] ?? '', 140);
            $imagem = siteUrl($d['imagem'] ?? $d['imagem_url'] ?? '');
            if ($titulo === '' && $imagem === '') continue;
            $item = ['titulo' => $titulo,
                'texto' => siteTextoLongo($d['texto'] ?? '', 600),
                'imagem' => $imagem, 'link' => siteUrl($d['link'] ?? '', true)];
            if ($k === 'destaques') $item['preco'] = siteTexto($d['preco'] ?? '', 60);
            // Ordem do contrato: titulo, texto, preco, imagem, link.
            $lista[] = $k === 'destaques'
                ? ['titulo' => $item['titulo'], 'texto' => $item['texto'],
                   'preco' => $item['preco'], 'imagem' => $item['imagem'], 'link' => $item['link']]
                : $item;
        }
        $cfg[$k] = $lista;
    }
    if ($tem('itens_site')) {
        if (!is_array($in['itens_site'])) return ['Itens do site inválidos.', $cfg];
        $lista = [];
        $vistos = [];
        foreach (array_slice($in['itens_site'], 0, 60) as $i => $item) {
            if (!is_array($item)) continue;
            $tipoItem = trim((string)($item['tipo'] ?? 'produto'));
            if (!in_array($tipoItem, ['produto', 'servico'], true)) {
                return ['Tipo de item inválido (produto ou servico).', $cfg];
            }
            $titulo = siteTexto($item['titulo'] ?? '', 140);
            if ($titulo === '') continue;
            $refId = isset($item['ref_id']) && (int)$item['ref_id'] > 0
                ? (int)$item['ref_id'] : null;
            if ($refId !== null) {
                $chaveItem = $tipoItem . ':' . $refId;
                if (isset($vistos[$chaveItem])) continue; // selecionado 1x só
                $vistos[$chaveItem] = true;
            }
            $precoCentavos = isset($item['preco_centavos'])
                ? max(0, (int)$item['preco_centavos'])
                : (isset($item['preco']) && is_numeric($item['preco'])
                    ? (int)round(max(0, (float)$item['preco']) * 100) : 0);
            $lista[] = [
                'tipo' => $tipoItem, 'ref_id' => $refId, 'titulo' => $titulo,
                'descricao' => siteTextoLongo($item['descricao'] ?? '', 600),
                'imagem' => siteUrl($item['imagem'] ?? ''),
                'preco_centavos' => $precoCentavos,
                'mostrar_preco' => siteBool($item['mostrar_preco'] ?? null, true),
                'ordem' => isset($item['ordem']) ? (int)$item['ordem'] : $i,
                'ativo' => siteBool($item['ativo'] ?? null, true),
            ];
        }
        usort($lista, static fn(array $a, array $b): int => $a['ordem'] <=> $b['ordem']);
        $cfg['itens_site'] = $lista;
    }
    if ($tem('galeria')) {
        if (!is_array($in['galeria'])) return ['Galeria inválida.', $cfg];
        $lista = [];
        foreach (array_slice($in['galeria'], 0, 60) as $i => $g) {
            if (!is_array($g)) continue;
            $imagem = siteUrl($g['imagem'] ?? $g['imagem_url'] ?? '');
            if ($imagem === '') continue;
            $lista[] = [
                'imagem' => $imagem,
                'legenda' => siteTexto($g['legenda'] ?? $g['titulo'] ?? '', 180),
                'ordem' => isset($g['ordem']) ? (int)$g['ordem'] : $i,
                'ativo' => siteBool($g['ativo'] ?? null, true),
                'destaque' => siteBool($g['destaque'] ?? null, false),
            ];
        }
        usort($lista, static fn(array $a, array $b): int => $a['ordem'] <=> $b['ordem']);
        // Capa é uma só: a primeira marcada vence.
        $capaVista = false;
        foreach ($lista as $i => $g) {
            if ($g['destaque'] && $capaVista) $lista[$i]['destaque'] = false;
            if ($g['destaque']) $capaVista = true;
        }
        $cfg['galeria'] = $lista;
    }
    if ($tem('depoimentos')) {
        if (!is_array($in['depoimentos'])) return ['Depoimentos inválidos.', $cfg];
        $lista = [];
        foreach (array_slice($in['depoimentos'], 0, 24) as $d) {
            if (!is_array($d)) continue;
            $nomeDep = siteTexto($d['nome'] ?? '', 80);
            $textoDep = siteTextoLongo($d['texto'] ?? '', 600);
            if ($nomeDep === '' || $textoDep === '') continue;
            $lista[] = ['nome' => $nomeDep, 'texto' => $textoDep,
                'nota' => max(1, min(5, (int)($d['nota'] ?? 5))),
                'detalhe' => siteTexto($d['detalhe'] ?? '', 80)];
        }
        $cfg['depoimentos'] = $lista;
    }
    if ($tem('layout')) {
        if (!is_array($in['layout'])) return ['Layout inválido.', $cfg];
        $cfg['layout'] = siteLayoutNormalizar($in['layout']);
    }
    if ($tem('campanhas_ids')) {
        if (!is_array($in['campanhas_ids'])) return ['Campanhas inválidas.', $cfg];
        $cfg['campanhas_ids'] = array_values(array_slice(array_unique(
            array_filter(array_map('intval', $in['campanhas_ids']))), 0, 50));
    }
    foreach (['horario_inicio', 'horario_fim'] as $k) {
        if (!$tem($k)) continue;
        $hora = trim((string)$in[$k]);
        if ($hora !== '' && !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $hora)) {
            return ['Horário inválido (use HH:MM).', $cfg];
        }
        $cfg[$k] = $hora;
    }
    if ($tem('dias_funcionamento')) {
        if (!is_array($in['dias_funcionamento'])) {
            return ['Dias de funcionamento inválidos.', $cfg];
        }
        $dias = array_values(array_unique(array_filter(
            array_map('intval', $in['dias_funcionamento']),
            static fn(int $d): bool => $d >= 1 && $d <= 7)));
        sort($dias);
        $cfg['dias_funcionamento'] = $dias;
    }
    if ($tem('formas_pagamento')) {
        if (!is_array($in['formas_pagamento'])) {
            return ['Formas de pagamento inválidas.', $cfg];
        }
        $aceitas = ['Pix', 'Cartão de crédito', 'Cartão de débito',
            'Dinheiro', 'Boleto', 'Crediário', 'Transferência'];
        $cfg['formas_pagamento'] = array_values(array_filter($aceitas,
            static fn(string $f): bool => in_array($f,
                array_map('strval', $in['formas_pagamento']), true)));
    }
    if ($tem('area_atendimento')) {
        $cfg['area_atendimento'] = siteTexto($in['area_atendimento'], 240);
    }
    if ($tem('garantia_texto')) {
        $cfg['garantia_texto'] = siteTextoLongo($in['garantia_texto'], 600);
    }
    if ($tem('faq')) {
        if (!is_array($in['faq'])) return ['Perguntas frequentes inválidas.', $cfg];
        $lista = [];
        foreach (array_slice($in['faq'], 0, 12) as $f) {
            if (!is_array($f)) continue;
            $pergunta = siteTexto($f['pergunta'] ?? '', 180);
            $resposta = siteTextoLongo($f['resposta'] ?? '', 800);
            if ($pergunta === '' || $resposta === '') continue;
            $lista[] = ['pergunta' => $pergunta, 'resposta' => $resposta];
        }
        $cfg['faq'] = $lista;
    }
    if ($tem('privacidade_url')) {
        $cfg['privacidade_url'] = siteUrl($in['privacidade_url'], true);
        if (trim((string)$in['privacidade_url']) !== ''
            && $cfg['privacidade_url'] === '') {
            return ['URL da política de privacidade inválida.', $cfg];
        }
    }
    if ($tem('dominio_publico')) {
        $dom = siteDominioNormalizar((string)$in['dominio_publico']);
        if ($dom !== '' && !siteDominioValido($dom)) {
            return ['Domínio público inválido. Use algo como www.suaempresa.com.br.', $cfg];
        }
        $cfg['dominio_publico'] = $dom;
    }
    if ($tem('slug')) $cfg['slug'] = siteSlugNormalizar((string)$in['slug']);
    if ($cfg['slug'] === '' && $cfg['nome_empresa'] !== '') {
        $cfg['slug'] = siteSlugNormalizar((string)$cfg['nome_empresa']);
    }
    if ($tem('publicado')) $cfg['publicado'] = siteBool($in['publicado']);
    if ($tem('mostrar_precos')) $cfg['mostrar_precos'] = siteBool($in['mostrar_precos'], true);
    if ($cfg['publicado'] && $cfg['nome_empresa'] === '') {
        return ['Informe o nome da empresa antes de publicar.', $cfg];
    }
    return [null, $cfg];
}

/** Linha de ext_site_config da instalação (ou null). */
function siteConfigLinha(LocalDbAdapter $db, int $installationId): ?array {
    ensureSiteSchema($db);
    $rows = frenteCDbAll($db,
        'SELECT * FROM ext_site_config WHERE installation_id = ? LIMIT 1',
        'i', [$installationId]);
    return $rows[0] ?? null;
}

/** Config decodificada da linha (padrão quando não há linha). */
function siteConfigDaLinha(?array $linha): array {
    if (!$linha) return siteConfigPadrao();
    $cfg = json_decode((string)($linha['config_json'] ?? ''), true);
    $cfg = array_merge(siteConfigPadrao(), is_array($cfg) ? $cfg : []);
    // Colunas vencem o JSON (slug/domínio/publicado são a fonte).
    $cfg['slug'] = (string)($linha['slug'] ?? $cfg['slug']);
    $cfg['dominio_publico'] = (string)($linha['dominio'] ?? $cfg['dominio_publico']);
    $cfg['publicado'] = !empty($linha['publicado']);
    return $cfg;
}

/** Base pública do Painel (esquema+host+caminho), '' fora de HTTP. */
function sitePainelBaseUrl(): string {
    $host = trim((string)($_SERVER['HTTP_HOST'] ?? ''));
    if ($host === '') return '';
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['SERVER_PORT'] ?? null) == 443)
        || (strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https');
    $script = (string)($_SERVER['SCRIPT_NAME'] ?? '');
    $dir = str_replace('\\', '/', dirname($script));
    if (str_ends_with($dir, '/api')) $dir = substr($dir, 0, -4);
    if ($dir === '.' || $dir === '/') $dir = '';
    return ($https ? 'https' : 'http') . '://' . $host . $dir;
}

function siteUrlPublica(array $cfg): string {
    $dominio = siteDominioNormalizar((string)($cfg['dominio_publico'] ?? ''));
    if ($dominio !== '') return 'https://' . $dominio . '/';
    $slug = (string)($cfg['slug'] ?? '');
    $base = sitePainelBaseUrl();
    $path = '/site.php' . ($slug !== '' ? '?s=' . rawurlencode($slug) : '');
    return $base !== '' ? $base . $path : ltrim($path, '/');
}

function siteUrlApiPublica(array $cfg): string {
    $base = sitePainelBaseUrl();
    $slug = (string)($cfg['slug'] ?? '');
    $path = '/index.php?api=site&route=dados'
        . ($slug !== '' ? '&slug=' . rawurlencode($slug) : '');
    return $base !== '' ? $base . $path : ltrim($path, '/');
}

function siteChaveMascarada(?array $linha): string {
    if (!$linha || empty($linha['chave_publica_hash'])) return '';
    $prefixo = trim((string)($linha['chave_publica_prefixo'] ?? ''));
    return ($prefixo !== '' ? $prefixo : 'pm-site') . '••••••••';
}

/**
 * Dados da empresa que o sistema já tem (instalação + emitente da
 * base, lidos pelo Painel) p/ pré-preencher o assistente. Sem
 * credencial, sem documento. Falha de banco da base não derruba:
 * volta o nome da instalação e o resto vazio.
 */
function siteEmpresaBase(LocalDbAdapter $db, int $installationId): array {
    // Fonte única: emitente da base (pmEmpresaBase). Editor do Site
    // pré-preenche nome/logo/contato/endereço/cidade/UF daqui e só
    // pede o que a base não tem; escolha salva nunca é sobrescrita.
    $empresa = pmEmpresaBase($db, $installationId);
    $empresa['url'] = siteUrl($empresa['url'] ?? '', true);
    if ($empresa['url'] !== '' && !str_ends_with($empresa['url'], '/')) $empresa['url'] .= '/';
    return $empresa;
}

/** Imagem de campanha relativa vira absoluta na URL da base. */
function siteImagemAbsoluta(string $url, string $baseUrl): string {
    $url = trim($url);
    if ($url === '' || preg_match('#^(https?:)?//#i', $url)
        || str_starts_with($url, 'data:')) {
        return $url;
    }
    $base = rtrim($baseUrl, '/');
    return $base !== '' ? $base . '/' . ltrim($url, '/') : $url;
}

/**
 * Produtos/serviços da base p/ selecionar p/ o site (só nome, preço
 * de venda e imagem quando houver — sem custo, estoque ou dado
 * interno). Colunas detectadas na base; sem banco/tabela: vazio.
 * $busca filtra pelo nome (estado?busca=...). Limite 200 por tipo.
 */
function siteCatalogoBase(LocalDbAdapter $db, int $installationId, string $busca = ''): array {
    $out = ['produtos' => [], 'servicos' => []];
    try {
        $rows = frenteCDbAll($db,
            'SELECT * FROM ext_installations WHERE id = ? LIMIT 1',
            'i', [$installationId]);
        $inst = $rows[0] ?? [];
        $conn = $inst && function_exists('baseDbConnection')
            ? baseDbConnection($inst) : null;
        if (!$conn || !function_exists('pdvDbAll') || !function_exists('equipColunas')) {
            return $out;
        }
        try {
            $defs = [
                'produtos' => ['tabela' => 'produtos', 'tipo' => 'produto',
                    'id' => ['idprodutos', 'id'], 'titulo' => ['descricao', 'nome'],
                    'preco' => ['precovenda', 'preco_venda', 'preco'],
                    'imagem' => ['url_foto', 'foto', 'imagem', 'url_imagem'],
                    'estoque' => ['estoque', 'estoque_atual', 'quantidade']],
                'servicos' => ['tabela' => 'servicos', 'tipo' => 'servico',
                    'id' => ['idservicos', 'id'], 'titulo' => ['nome', 'descricao'],
                    'preco' => ['preco', 'valor', 'precovenda', 'preco_venda'],
                    'imagem' => ['url_foto', 'foto', 'imagem', 'url_imagem']],
            ];
            foreach ($defs as $chave => $def) {
                $cols = equipColunas($conn, $def['tabela']);
                if (!$cols) continue;
                $pick = static function (array $candidatas) use ($cols): ?string {
                    foreach ($candidatas as $c) {
                        if (isset($cols[$c])) return $cols[$c];
                    }
                    return null;
                };
                $colId = $pick($def['id']);
                $colTitulo = $pick($def['titulo']);
                if (!$colId || !$colTitulo) continue;
                $colPreco = $pick($def['preco']);
                $colImagem = $pick($def['imagem']);
                $colEstoque = isset($def['estoque']) ? $pick($def['estoque']) : null;
                $sel = [$colId . ' AS ref_id', $colTitulo . ' AS titulo'];
                $sel[] = $colPreco ? $colPreco . ' AS preco' : 'NULL AS preco';
                $sel[] = $colImagem ? $colImagem . ' AS imagem' : "'' AS imagem";
                $sel[] = $colEstoque ? $colEstoque . ' AS estoque' : 'NULL AS estoque';
                $sql = 'SELECT ' . implode(', ', $sel)
                    . ' FROM `' . $def['tabela'] . '`';
                $params = [];
                if (trim($busca) !== '') {
                    $sql .= ' WHERE ' . $colTitulo . ' LIKE ?';
                    $params[] = '%' . trim($busca) . '%';
                }
                $sql .= ' ORDER BY ' . $colTitulo . ' LIMIT 200';
                foreach (pdvDbAll($conn, $sql, $params) as $r) {
                    $titulo = trim((string)($r['titulo'] ?? ''));
                    if ($titulo === '') continue;
                    $out[$chave][] = [
                        'tipo' => $def['tipo'],
                        'ref_id' => (int)$r['ref_id'],
                        'titulo' => $titulo,
                        'preco_centavos' => isset($r['preco']) && is_numeric($r['preco'])
                            ? (int)round(max(0, (float)$r['preco']) * 100) : 0,
                        'imagem' => siteImagemAbsoluta(
                            trim((string)($r['imagem'] ?? '')),
                            (string)($inst['url'] ?? '')),
                        'estoque' => isset($r['estoque']) && is_numeric($r['estoque'])
                            ? (int)$r['estoque'] : null,
                    ];
                }
            }
            return $out;
        } finally {
            $conn->close();
        }
    } catch (Throwable $e) {
        return $out;
    }
}


/**
 * Promoção pública da campanha (site): produto, de/por, desconto %,
 * cupom, vigência, banner e link/CTA. Precedência de preço: o que a
 * campanha gravou > preço promocional vigente de Preços/Estoque
 * (tabela geral) > preço de venda do produto na base. Sem promoção,
 * volta tudo vazio/nulo e a campanha segue só título/texto/imagem.
 * $extra: produto_nome/imagem_produto/preco_base/preco_tabela_de/
 * preco_promocional/preco_fim vindos da base (siteCampanhasTv).
 */
function siteCampanhaPromocaoPublica(array $c, array $extra, string $baseUrl,
    ?string $inicio, ?string $fim): array {
    $promo = function_exists('tvCampanhaPromocaoNormalizar')
        ? tvCampanhaPromocaoNormalizar($c)
        : ['produto_id' => null, 'produto_nome' => '', 'preco_de' => null,
           'preco_por' => null, 'desconto_pct' => null, 'cupom' => '',
           'banner_url' => '', 'link' => '', 'cta' => ''];
    $produtoNome = $promo['produto_nome'] !== '' ? $promo['produto_nome']
        : trim((string)($extra['produto_nome'] ?? ''));
    $de = $promo['preco_de'];
    $por = $promo['preco_por'];
    $pct = $promo['desconto_pct'];
    $fonte = ($de !== null || $por !== null) ? 'campanha' : null;
    $precoBase = isset($extra['preco_base']) && is_numeric($extra['preco_base'])
        && (float)$extra['preco_base'] > 0 ? round((float)$extra['preco_base'], 2) : null;
    $precoPromo = isset($extra['preco_promocional'])
        && is_numeric($extra['preco_promocional'])
        && (float)$extra['preco_promocional'] > 0
        ? round((float)$extra['preco_promocional'], 2) : null;
    if ($por === null && $precoPromo !== null) {
        $por = $precoPromo;
        $de = $de ?? (isset($extra['preco_tabela_de'])
            && is_numeric($extra['preco_tabela_de'])
            && (float)$extra['preco_tabela_de'] > $por
            ? round((float)$extra['preco_tabela_de'], 2) : $precoBase);
        $fonte = 'precos_estoque';
    }
    if ($de === null && $pct !== null && $precoBase !== null) $de = $precoBase;
    if ($por === null && $de !== null && $pct !== null) {
        $por = round($de * (1 - $pct / 100), 2);
        $fonte = $fonte ?? 'campanha';
    }
    if ($por === null && $precoBase !== null && $promo['produto_id'] !== null) {
        $por = $precoBase;
        $fonte = 'produto';
    }
    if ($de !== null && $por !== null && $por >= $de) { $de = null; $pct = null; }
    if ($pct === null && $de !== null && $por !== null) {
        $pct = round((1 - $por / $de) * 100, 2);
    }
    $banner = $promo['banner_url'] !== ''
        ? siteImagemAbsoluta($promo['banner_url'], $baseUrl) : '';
    $deCent = $de !== null ? (int)round($de * 100) : null;
    $porCent = $por !== null ? (int)round($por * 100) : null;
    // Fim exibido: o da campanha; sem ele, o fim do preço promocional.
    $fimExibido = $fim ?? (!empty($extra['preco_fim'])
        ? substr((string)$extra['preco_fim'], 0, 10) : null);
    return [
        'produto_id' => $promo['produto_id'],
        'produto_nome' => $produtoNome,
        'produto' => ['id' => $promo['produto_id'], 'nome' => $produtoNome],
        'preco_de_centavos' => $deCent,
        'preco_por_centavos' => $porCent,
        'preco_de_formatado' => $deCent !== null ? formatBRL($deCent) : '',
        'preco_por_formatado' => $porCent !== null ? formatBRL($porCent) : '',
        'desconto_pct' => $pct,
        'cupom' => $promo['cupom'],
        'inicio' => $inicio, 'fim' => $fimExibido,
        'vigencia' => ['inicio' => $inicio, 'fim' => $fimExibido],
        'banner' => $banner,
        'link' => $promo['link'],
        'cta_texto' => $promo['cta'] !== '' ? $promo['cta'] : 'Aproveitar',
        'fonte_preco' => $fonte,
        'tem_promocao' => $produtoNome !== '' || $porCent !== null
            || $promo['cupom'] !== '',
    ];
}

/**
 * Produto + preço promocional vigente (Preços/Estoque, tabela geral)
 * da base p/ enriquecer a campanha. Tabela/módulo ausente ou erro:
 * volta vazio — nunca cria tabela de outro módulo nem derruba o site.
 */
function siteCampanhaProdutoBase($conn, string $p, int $produtoId, string $hoje): array {
    $extra = [];
    try {
        if (function_exists('equipColunas')) {
            $cols = equipColunas($conn, 'produtos');
            $pick = static function (array $cand) use ($cols): ?string {
                foreach ($cand as $c) if (isset($cols[$c])) return $cols[$c];
                return null;
            };
            $colId = $pick(['idprodutos', 'id']);
            $colNome = $pick(['descricao', 'nome']);
            if ($colId && $colNome) {
                $colPreco = $pick(['precovenda', 'preco_venda', 'preco']);
                $colImagem = $pick(['url_foto', 'foto', 'imagem', 'url_imagem']);
                $row = pdvDbOne($conn, 'SELECT ' . $colNome . ' AS nome, '
                    . ($colPreco ? $colPreco . ' AS preco' : 'NULL AS preco') . ', '
                    . ($colImagem ? $colImagem . ' AS imagem' : "'' AS imagem")
                    . ' FROM `produtos` WHERE ' . $colId . ' = ? LIMIT 1',
                    [$produtoId]);
                if ($row) {
                    $extra['produto_nome'] = trim((string)($row['nome'] ?? ''));
                    $extra['preco_base'] = $row['preco'] ?? null;
                    $extra['imagem_produto'] = trim((string)($row['imagem'] ?? ''));
                }
            }
            // Preços/Estoque só se as tabelas já existirem na base.
            if (!equipColunas($conn, $p . 'precos_tabelas')
                || !equipColunas($conn, $p . 'precos_tabela_itens')) {
                return $extra;
            }
        }
        $row = pdvDbOne($conn,
            "SELECT i.preco AS preco_tabela_de, i.preco_promocional,
                    i.vigencia_fim AS item_fim, t.vigencia_fim AS tabela_fim
             FROM `{$p}precos_tabelas` t
             JOIN `{$p}precos_tabela_itens` i
               ON i.tabela_id = t.id AND i.produtos_id = ?
              AND i.preco_promocional IS NOT NULL AND i.preco_promocional > 0
              AND (i.vigencia_inicio IS NULL OR i.vigencia_inicio <= ?)
              AND (i.vigencia_fim IS NULL OR i.vigencia_fim >= ?)
             WHERE t.ativa = 1 AND t.tipo = 'geral'
               AND (t.vigencia_inicio IS NULL OR t.vigencia_inicio <= ?)
               AND (t.vigencia_fim IS NULL OR t.vigencia_fim >= ?)
             ORDER BY t.prioridade DESC, t.id DESC LIMIT 1",
            [$produtoId, $hoje, $hoje, $hoje, $hoje]);
        if ($row) {
            $extra['preco_tabela_de'] = $row['preco_tabela_de'] ?? null;
            $extra['preco_promocional'] = $row['preco_promocional'] ?? null;
            $fins = array_filter([$row['item_fim'] ?? null, $row['tabela_fim'] ?? null]);
            $extra['preco_fim'] = $fins ? min($fins) : null;
        }
    } catch (Throwable $e) {
        return $extra;
    }
    return $extra;
}

/**
 * Campanhas da TV da instalação (tabela da base, pelo Painel).
 * $somenteSite=true: só ativas, vigentes e marcadas destino_site=1
 * (o que o site público mostra — campanha se faz no módulo TV,
 * marcando o destino site). false: ativas c/ a marca exposta.
 * A coluna destino_site nasce idempotente aqui e no ensureTvSchema.
 */
function siteCampanhasTv(LocalDbAdapter $db, int $installationId,
    bool $somenteSite, array $idsSelecionados = []): array {
    try {
        $rows = frenteCDbAll($db,
            'SELECT * FROM ext_installations WHERE id = ? LIMIT 1',
            'i', [$installationId]);
        $inst = $rows[0] ?? [];
        $conn = $inst && function_exists('baseDbConnection')
            ? baseDbConnection($inst) : null;
        if (!$conn || !function_exists('pdvDbAll')) return [];
        try {
            $p = sanitizeMaposTablePrefix(getMaposTablePrefix($db));
            if (function_exists('ensureTvSchema')) {
                try { ensureTvSchema($conn, $p); } catch (Throwable $e) {}
            }
            $hoje = date('Y-m-d');
            $where = 'ativa = 1';
            if ($somenteSite) {
                $where .= ' AND destino_site = 1'
                    . " AND (inicio IS NULL OR inicio <= '{$hoje}')"
                    . " AND (fim IS NULL OR fim >= '{$hoje}')";
            }
            $campanhas = pdvDbAll($conn,
                "SELECT * FROM `{$p}tv_campanhas` WHERE {$where}"
                . ' ORDER BY prioridade DESC, id DESC LIMIT 50');
            $out = [];
            foreach ($campanhas as $c) {
                $id = (int)$c['id'];
                if ($somenteSite && $idsSelecionados
                    && !in_array($id, $idsSelecionados, true)) {
                    continue;
                }
                $itens = pdvDbAll($conn,
                    "SELECT * FROM `{$p}tv_campanha_itens`"
                    . ' WHERE campanha_id = ? AND ativo = 1 ORDER BY ordem, id LIMIT 1',
                    [$id]);
                $item = $itens[0] ?? [];
                $inicio = !empty($c['inicio']) ? substr((string)$c['inicio'], 0, 10) : null;
                $fim = !empty($c['fim']) ? substr((string)$c['fim'], 0, 10) : null;
                $baseUrl = (string)($inst['url'] ?? '');
                $produtoId = (int)($c['promo_produto_id'] ?? 0);
                $extra = $produtoId > 0
                    ? siteCampanhaProdutoBase($conn, $p, $produtoId, $hoje) : [];
                $promocao = siteCampanhaPromocaoPublica($c, $extra, $baseUrl,
                    $inicio, $fim);
                $imagem = $promocao['banner']
                    ?: trim((string)($item['midia_url'] ?? ''))
                    ?: trim((string)($c['fundo_imagem_url'] ?? ''))
                    ?: trim((string)($extra['imagem_produto'] ?? ''));
                $out[] = [
                    'id' => $id,
                    'titulo' => trim((string)($item['titulo'] ?? ''))
                        ?: trim((string)($c['nome'] ?? '')),
                    'texto' => trim((string)($item['texto'] ?? ''))
                        ?: trim((string)($c['descricao'] ?? '')),
                    'imagem' => siteImagemAbsoluta($imagem, $baseUrl),
                    'banner' => siteImagemAbsoluta($imagem, $baseUrl),
                    'link' => $promocao['link'],
                    'cta_texto' => $promocao['cta_texto'],
                    'produto_id' => $promocao['produto_id'],
                    'produto_nome' => $promocao['produto_nome'],
                    'produto' => $promocao['produto'],
                    'preco_de_centavos' => $promocao['preco_de_centavos'],
                    'preco_por_centavos' => $promocao['preco_por_centavos'],
                    'preco_de_formatado' => $promocao['preco_de_formatado'],
                    'preco_por_formatado' => $promocao['preco_por_formatado'],
                    'desconto_pct' => $promocao['desconto_pct'],
                    'cupom' => $promocao['cupom'],
                    'inicio' => $promocao['inicio'],
                    'fim' => $promocao['fim'],
                    'vigencia' => $promocao['vigencia'],
                    'promocao' => $promocao,
                    'destino_site' => !empty($c['destino_site']),
                    'ativa' => !empty($c['ativa']),
                    'vigente' => ($inicio === null || $inicio <= $hoje)
                        && ($fim === null || $fim >= $hoje),
                ];
            }
            return $out;
        } finally {
            $conn->close();
        }
    } catch (Throwable $e) {
        return [];
    }
}

function siteOrcamentoNormalizar(array $row): array {
    return [
        'id' => (int)$row['id'],
        'nome' => (string)($row['nome'] ?? ''),
        'telefone' => (string)($row['telefone'] ?? ''),
        'email' => (string)($row['email'] ?? ''),
        'servico' => (string)($row['servico'] ?? ''),
        'mensagem' => (string)($row['mensagem'] ?? ''),
        'origem' => (string)($row['origem'] ?? 'site'),
        'status' => (string)($row['status'] ?? 'novo'),
        'cliente_id' => !empty($row['cliente_id']) ? (int)$row['cliente_id'] : null,
        'os_id' => !empty($row['os_id']) ? (int)$row['os_id'] : null,
        'pedido_id' => !empty($row['pedido_id']) ? (int)$row['pedido_id'] : null,
        'venda_id' => !empty($row['venda_id']) ? (int)$row['venda_id'] : null,
        'produto_id' => !empty($row['produto_id']) ? (int)$row['produto_id'] : null,
        'anexos' => is_array($row['anexos'] ?? null) ? $row['anexos'] : [],
        'tem_anexo' => !empty($row['anexos'])
            || (int)($row['anexos_total'] ?? 0) > 0,
        'convertido' => !empty($row['os_id']) || !empty($row['venda_id'])
            || !empty($row['pedido_id']),
        'destino' => !empty($row['os_id']) ? 'os'
            : (!empty($row['venda_id']) ? 'venda'
            : (!empty($row['pedido_id']) ? 'pedido' : null)),
        'criado_por' => (string)($row['criado_por'] ?? ''),
        'atendido_por' => (string)($row['atendido_por'] ?? ''),
        'created_at' => $row['created_at'] ?? null,
    ];
}

function siteResumo(LocalDbAdapter $db, int $installationId): array {
    ensureSiteSchema($db);
    $desde = date('Y-m-d', strtotime('-29 days'));
    $v = frenteCDbAll($db,
        'SELECT COALESCE(SUM(total), 0) AS n FROM ext_site_visitas'
        . ' WHERE installation_id = ? AND dia >= ?',
        'is', [$installationId, $desde]);
    $o = frenteCDbAll($db,
        'SELECT COUNT(*) AS n FROM ext_site_orcamentos'
        . ' WHERE installation_id = ? AND created_at >= ?',
        'is', [$installationId, $desde]);
    $novos = frenteCDbAll($db,
        "SELECT COUNT(*) AS n FROM ext_site_orcamentos"
        . " WHERE installation_id = ? AND status = 'novo'",
        'i', [$installationId]);
    return [
        'visitas_30d' => (int)($v[0]['n'] ?? 0),
        'orcamentos_30d' => (int)($o[0]['n'] ?? 0),
        'orcamentos_novos' => (int)($novos[0]['n'] ?? 0),
    ];
}

/** Visitas/orçamentos por dia (30d, dia sem dado entra zerado) + origem. */
function siteRelatorios(LocalDbAdapter $db, int $installationId): array {
    ensureSiteSchema($db);
    $desde = date('Y-m-d', strtotime('-29 days'));
    $visitas = [];
    foreach (frenteCDbAll($db,
        'SELECT dia, total FROM ext_site_visitas'
        . ' WHERE installation_id = ? AND dia >= ?',
        'is', [$installationId, $desde]) as $r) {
        $visitas[substr((string)$r['dia'], 0, 10)] = (int)$r['total'];
    }
    $orcamentos = [];
    foreach (frenteCDbAll($db,
        'SELECT substr(created_at, 1, 10) AS dia, COUNT(*) AS n'
        . ' FROM ext_site_orcamentos'
        . ' WHERE installation_id = ? AND created_at >= ?'
        . ' GROUP BY substr(created_at, 1, 10)',
        'is', [$installationId, $desde]) as $r) {
        $orcamentos[(string)$r['dia']] = (int)$r['n'];
    }
    $porDia = [];
    for ($i = 29; $i >= 0; $i--) {
        $dia = date('Y-m-d', strtotime("-{$i} days"));
        $porDia[] = ['dia' => $dia, 'visitas' => $visitas[$dia] ?? 0,
            'orcamentos' => $orcamentos[$dia] ?? 0];
    }
    $porOrigem = [];
    foreach (frenteCDbAll($db,
        'SELECT origem, COUNT(*) AS n FROM ext_site_orcamentos'
        . ' WHERE installation_id = ? AND created_at >= ?'
        . ' GROUP BY origem ORDER BY n DESC',
        'is', [$installationId, $desde]) as $r) {
        $porOrigem[] = ['origem' => (string)$r['origem'], 'total' => (int)$r['n']];
    }
    $resumo = siteResumo($db, $installationId);
    $resumo['conversao_pct'] = $resumo['visitas_30d'] > 0
        ? round($resumo['orcamentos_30d'] * 100 / $resumo['visitas_30d'], 1)
        : 0.0;
    return ['por_dia' => $porDia, 'por_origem' => $porOrigem,
        'resumo' => $resumo];
}

/** Contador agregado de visita (1 linha por instalação/dia, sem IP/UA). */
function siteRegistrarVisita(LocalDbAdapter $db, int $installationId): void {
    ensureSiteSchema($db);
    $dia = date('Y-m-d');
    if ($db->driver === 'sqlite') {
        frenteCDbExec($db,
            'INSERT INTO ext_site_visitas (installation_id, dia, total) VALUES (?, ?, 1)'
            . ' ON CONFLICT(installation_id, dia) DO UPDATE SET total = total + 1',
            'is', [$installationId, $dia]);
    } else {
        frenteCDbExec($db,
            'INSERT INTO ext_site_visitas (installation_id, dia, total) VALUES (?, ?, 1)'
            . ' ON DUPLICATE KEY UPDATE total = total + 1',
            'is', [$installationId, $dia]);
    }
}

/** Rascunho gravado (config ainda não publicada) ou null. */
function siteConfigRascunhoDaLinha(?array $linha): ?array {
    if (!$linha || trim((string)($linha['rascunho_json'] ?? '')) === '') {
        return null;
    }
    $cfg = json_decode((string)$linha['rascunho_json'], true);
    if (!is_array($cfg) || $cfg === []) return null;
    $cfg = array_merge(siteConfigPadrao(), $cfg);
    $cfg['publicado'] = !empty($linha['publicado']);
    return $cfg;
}

/** Registra no histórico (publicar/despublicar/rascunho), best-effort. */
function siteHistoricoRegistrar(LocalDbAdapter $db, int $installationId,
    string $acao, string $usuario = '', string $detalhe = ''): void {
    try {
        ensureSiteSchema($db);
        frenteCDbExec($db,
            'INSERT INTO ext_site_historico (installation_id, acao, usuario, detalhe)'
            . ' VALUES (?, ?, ?, ?)', 'isss',
            [$installationId, mb_substr($acao, 0, 32),
             mb_substr($usuario, 0, 120), mb_substr($detalhe, 0, 240)]);
    } catch (Throwable $e) { /* histórico é acessório */ }
}

function siteHistoricoListar(LocalDbAdapter $db, int $installationId): array {
    try {
        ensureSiteSchema($db);
        return array_map(static fn(array $r): array => [
            'acao' => (string)$r['acao'],
            'usuario' => (string)($r['usuario'] ?? ''),
            'detalhe' => (string)($r['detalhe'] ?? ''),
            'created_at' => $r['created_at'] ?? null,
        ], frenteCDbAll($db,
            'SELECT * FROM ext_site_historico WHERE installation_id = ?'
            . ' ORDER BY id DESC LIMIT 10', 'i', [$installationId]));
    } catch (Throwable $e) {
        return [];
    }
}

/**
 * Aberto agora? null = horário de abertura/fechamento não
 * configurado (só o texto livre). Fuso America/Sao_Paulo (empresa
 * local); fecha depois da meia-noite (fim < início) é aceito.
 */
function siteAbertoAgora(array $cfg, ?DateTimeImmutable $agora = null): ?bool {
    $inicio = trim((string)($cfg['horario_inicio'] ?? ''));
    $fim = trim((string)($cfg['horario_fim'] ?? ''));
    if (!preg_match('/^\d{2}:\d{2}$/', $inicio)
        || !preg_match('/^\d{2}:\d{2}$/', $fim) || $inicio === $fim) {
        return null;
    }
    $agora = ($agora ?? new DateTimeImmutable('now'))
        ->setTimezone(new DateTimeZone('America/Sao_Paulo'));
    $dias = array_map('intval', (array)($cfg['dias_funcionamento'] ?? []));
    if ($dias === []) $dias = [1, 2, 3, 4, 5, 6];
    $dia = (int)$agora->format('N');
    $hora = $agora->format('H:i');
    if ($fim > $inicio) {
        return in_array($dia, $dias, true) && $hora >= $inicio && $hora < $fim;
    }
    // Vira a noite: aberto no dia que começa até o fim do dia seguinte.
    $ontem = $dia === 1 ? 7 : $dia - 1;
    return (in_array($dia, $dias, true) && $hora >= $inicio)
        || (in_array($ontem, $dias, true) && $hora < $fim);
}

/**
 * Módulo Site desativado nesta base = site fora do ar. Sem linha
 * de implantação (instalação manual/teste) não bloqueia: quem
 * manda é o publicado. Inadimplência segue a política do Painel
 * (desativar o módulo tira o site do ar pelo mesmo caminho).
 */
function siteModuloAtivo(LocalDbAdapter $db, int $installationId): bool {
    try {
        $rows = frenteCDbAll($db,
            'SELECT d.status FROM ext_module_deployments d'
            . ' JOIN ext_modules m ON m.id = d.module_id'
            . ' WHERE m.slug = ? AND d.installation_id = ? LIMIT 1',
            'si', [PM_SITE_SLUG, $installationId]);
        if (!$rows) return true;
        return (string)$rows[0]['status'] === 'active';
    } catch (Throwable $e) {
        return true;
    }
}

/**
 * Salva a config da instalação. Retorna [http, payload].
 * $acao: 'rascunho' (não vaza p/ o público), 'publicar' (aplica o
 * rascunho/config e põe no ar), 'despublicar' (tira do ar sem
 * apagar), 'descartar_rascunho' ou 'salvar' (legado: aplica já,
 * respeitando cfg.publicado). Gera a chave pública na primeira
 * publicação e devolve ela inteira SÓ nessa resposta.
 */
function siteConfigSalvar(LocalDbAdapter $db, int $installationId, array $in,
    string $acao = 'salvar', string $usuario = ''): array {
    ensureSiteSchema($db);
    if (!in_array($acao, ['rascunho', 'publicar', 'despublicar',
        'descartar_rascunho', 'salvar'], true)) {
        return [422, ['code' => 'VALIDATION', 'message' => 'Ação inválida.']];
    }
    $linha = siteConfigLinha($db, $installationId);
    $live = $linha ? siteConfigDaLinha($linha) : [];
    $rascunhoAtual = siteConfigRascunhoDaLinha($linha);
    if ($acao === 'descartar_rascunho') {
        if ($linha) {
            frenteCDbExec($db,
                'UPDATE ext_site_config SET rascunho_json = NULL WHERE installation_id = ?',
                'i', [$installationId]);
        }
        siteHistoricoRegistrar($db, $installationId, 'descartar_rascunho', $usuario);
        $cfgLive = $live !== [] ? $live : siteConfigPadrao();
        return [200, ['config' => $cfgLive, 'tem_rascunho' => false,
            'publicado' => !empty($linha['publicado']),
            'url_publica' => siteUrlPublica($cfgLive),
            'api_publica' => siteUrlApiPublica($cfgLive),
            'chave_publica_mascarada' => siteChaveMascarada($linha),
            'historico' => siteHistoricoListar($db, $installationId)]];
    }
    if ($acao === 'despublicar') {
        if (!$linha || empty($linha['configurado'])) {
            return [422, ['code' => 'VALIDATION',
                'message' => 'Site ainda não foi publicado.']];
        }
        // Despublicar não aplica edição pendente: só tira do ar.
        frenteCDbExec($db,
            'UPDATE ext_site_config SET publicado = 0,'
            . ' updated_at = CURRENT_TIMESTAMP WHERE installation_id = ?',
            'i', [$installationId]);
        siteHistoricoRegistrar($db, $installationId, 'despublicar', $usuario);
        $cfgLive = $live;
        $cfgLive['publicado'] = false;
        return [200, ['config' => $rascunhoAtual ?? $cfgLive,
            'tem_rascunho' => $rascunhoAtual !== null, 'publicado' => false,
            'url_publica' => siteUrlPublica($cfgLive),
            'api_publica' => siteUrlApiPublica($cfgLive),
            'chave_publica_mascarada' => siteChaveMascarada($linha),
            'historico' => siteHistoricoListar($db, $installationId)]];
    }
    // Merge por cima do rascunho (o que a tela está editando).
    $atual = $rascunhoAtual ?? $live;
    if ($acao === 'rascunho') {
        // Rascunho pode estar incompleto: publicado não é exigido.
        $in['publicado'] = false;
    } elseif ($acao === 'publicar') {
        $in['publicado'] = true;
    }
    [$erro, $cfg] = siteConfigNormalizar($in, $atual);
    if ($erro) return [422, ['code' => 'VALIDATION', 'message' => $erro]];
    if ($cfg['slug'] === '') $cfg['slug'] = 'site-' . $installationId;
    // Slug/domínio são únicos entre instalações (URL pública é uma só).
    $dono = frenteCDbAll($db,
        'SELECT installation_id FROM ext_site_config WHERE slug = ? LIMIT 1',
        's', [$cfg['slug']]);
    if ($dono && (int)$dono[0]['installation_id'] !== $installationId) {
        return [409, ['code' => 'CONFLICT',
            'message' => 'Esse endereço (slug) já é de outro site. Escolha outro.']];
    }
    $dominio = $cfg['dominio_publico'] !== '' ? $cfg['dominio_publico'] : null;
    if ($dominio !== null) {
        $donoDom = frenteCDbAll($db,
            'SELECT installation_id FROM ext_site_config WHERE dominio = ? LIMIT 1',
            's', [$dominio]);
        if ($donoDom && (int)$donoDom[0]['installation_id'] !== $installationId) {
            return [409, ['code' => 'CONFLICT',
                'message' => 'Esse domínio já está ligado a outro site neste Painel.']];
        }
    }
    if ($acao === 'rascunho') {
        $cfg['publicado'] = !empty($linha['publicado']);
        $jsonRascunho = json_encode($cfg,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        try {
            if ($linha) {
                frenteCDbExec($db,
                    'UPDATE ext_site_config SET rascunho_json = ?,'
                    . ' updated_at = CURRENT_TIMESTAMP WHERE installation_id = ?',
                    'si', [$jsonRascunho, $installationId]);
            } else {
                frenteCDbExec($db,
                    'INSERT INTO ext_site_config (installation_id, slug, dominio,'
                    . ' chave_publica_hash, chave_publica_prefixo, config_json,'
                    . ' rascunho_json, configurado, publicado)'
                    . " VALUES (?, ?, NULL, '', '', '{}', ?, 0, 0)",
                    'iss', [$installationId, $cfg['slug'], $jsonRascunho]);
            }
        } catch (Throwable $e) {
            return [409, ['code' => 'CONFLICT',
                'message' => 'Não salvou o rascunho: endereço (slug) já em uso.']];
        }
        siteHistoricoRegistrar($db, $installationId, 'rascunho', $usuario);
        return [200, ['config' => $cfg, 'tem_rascunho' => true,
            'publicado' => !empty($linha['publicado']),
            'url_publica' => siteUrlPublica($live !== [] ? $live : $cfg),
            'api_publica' => siteUrlApiPublica($live !== [] ? $live : $cfg),
            'chave_publica_mascarada' => siteChaveMascarada($linha),
            'historico' => siteHistoricoListar($db, $installationId)]];
    }
    $chaveNova = null;
    $hash = (string)($linha['chave_publica_hash'] ?? '');
    $prefixo = (string)($linha['chave_publica_prefixo'] ?? '');
    if ($hash === '') {
        $chaveNova = 'pm-site-' . bin2hex(random_bytes(18));
        $hash = hash('sha256', $chaveNova);
        $prefixo = substr($chaveNova, 0, 12);
    }
    $json = json_encode($cfg, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $publicado = $cfg['publicado'] ? 1 : 0;
    try {
        if ($linha) {
            frenteCDbExec($db,
                'UPDATE ext_site_config SET slug = ?, dominio = ?,'
                . ' chave_publica_hash = ?, chave_publica_prefixo = ?,'
                . ' config_json = ?, rascunho_json = NULL, configurado = 1, publicado = ?,'
                . ' updated_at = CURRENT_TIMESTAMP WHERE installation_id = ?',
                'sssssii',
                [$cfg['slug'], $dominio, $hash, $prefixo, $json, $publicado, $installationId]);
        } else {
            frenteCDbExec($db,
                'INSERT INTO ext_site_config (installation_id, slug, dominio,'
                . ' chave_publica_hash, chave_publica_prefixo, config_json,'
                . ' configurado, publicado) VALUES (?, ?, ?, ?, ?, ?, 1, ?)',
                'isssssi',
                [$installationId, $cfg['slug'], $dominio, $hash, $prefixo, $json, $publicado]);
        }
    } catch (Throwable $e) {
        return [409, ['code' => 'CONFLICT',
            'message' => 'Não salvou: slug ou domínio já em uso.']];
    }
    siteHistoricoRegistrar($db, $installationId,
        $acao === 'publicar' ? 'publicar' : 'salvar', $usuario,
        $publicado ? 'no ar' : 'fora do ar');
    $payload = ['config' => $cfg, 'tem_rascunho' => false,
        'publicado' => (bool)$publicado,
        'url_publica' => siteUrlPublica($cfg),
        'api_publica' => siteUrlApiPublica($cfg),
        'chave_publica_mascarada' => $prefixo . '••••••••',
        'historico' => siteHistoricoListar($db, $installationId)];
    if ($chaveNova !== null) {
        // Única vez que a chave inteira aparece (banco guarda só o hash).
        $payload['chave_publica'] = $chaveNova;
    }
    return [200, $payload];
}


/* ================= Biblioteca de mídia do Site =================
 * Imagem importada fica no Painel (storage/site-media/, fora do
 * alcance direto: quem serve é api/site.php?route=midia) e entra
 * numa biblioteca por instalação, reaproveitável em hero, galeria,
 * carrossel, produto/serviço e logo. Também registra na biblioteca
 * única da TV quando a base responde (best-effort). */

function siteMidiaLimites(): array {
    return ['max_bytes' => 10 * 1024 * 1024,
        'extensoes' => ['jpg', 'jpeg', 'png', 'gif', 'webp']];
}

function siteMidiaDir(): string {
    $dir = dirname(__DIR__) . '/storage/site-media';
    if (!is_dir($dir)) @mkdir($dir, 0755, true);
    if (is_dir($dir) && !is_file($dir . '/index.php')) {
        @file_put_contents($dir . '/index.php',
            "<?php\nhttp_response_code(403);\nexit('403 Forbidden');\n");
    }
    return $dir;
}

/** URL pública da imagem (pelo Painel; funciona em outro domínio). */
function siteMidiaUrl(string $arquivo): string {
    $base = sitePainelBaseUrl();
    $path = '/index.php?api=site&route=midia&arquivo=' . rawurlencode($arquivo);
    return $base !== '' ? $base . $path : ltrim($path, '/');
}

function siteMidiaNormalizar(array $row): array {
    return [
        'id' => (int)$row['id'],
        'arquivo' => (string)$row['arquivo'],
        'nome' => (string)($row['nome'] ?? ''),
        'url' => siteMidiaUrl((string)$row['arquivo']),
        'tamanho_bytes' => (int)($row['tamanho_bytes'] ?? 0),
        'created_at' => $row['created_at'] ?? null,
    ];
}

function siteMidiaListar(LocalDbAdapter $db, int $installationId): array {
    ensureSiteSchema($db);
    return array_map('siteMidiaNormalizar', frenteCDbAll($db,
        'SELECT * FROM ext_site_midia WHERE installation_id = ?'
        . ' ORDER BY id DESC LIMIT 200', 'i', [$installationId]));
}

/**
 * Importa uma imagem (base64, mesmo padrão da TV). Nome pelo
 * conteúdo: importar a mesma foto de novo reaproveita. Retorna
 * [http, payload]. Só imagem de verdade (mime conferido).
 */
function siteMidiaImportar(LocalDbAdapter $db, int $installationId,
    array $in, string $criadoPor = ''): array {
    ensureSiteSchema($db);
    $nome = trim((string)($in['nome'] ?? ''));
    $b64 = trim((string)($in['conteudo_base64'] ?? $in['base64'] ?? ''));
    if ($nome === '' || $b64 === '') {
        return [422, ['code' => 'VALIDATION',
            'message' => 'Envie a imagem de novo (nome e conteúdo).']];
    }
    if (preg_match('#^data:[^;]+;base64,#', $b64)) {
        $b64 = (string)preg_replace('#^data:[^;]+;base64,#', '', $b64);
    }
    $limites = siteMidiaLimites();
    $ext = strtolower(pathinfo($nome, PATHINFO_EXTENSION));
    if (!in_array($ext, $limites['extensoes'], true)) {
        return [422, ['code' => 'VALIDATION',
            'message' => 'Formato não aceito. Use JPG, PNG, GIF ou WEBP.']];
    }
    if (strlen($b64) > (int)(($limites['max_bytes'] * 4 / 3) + 1024)) {
        return [413, ['code' => 'TOO_LARGE',
            'message' => 'Imagem acima de 10 MB. Reduza e tente de novo.']];
    }
    $binario = base64_decode($b64, true);
    if ($binario === false || $binario === '') {
        return [422, ['code' => 'VALIDATION', 'message' => 'Imagem inválida.']];
    }
    if (strlen($binario) > $limites['max_bytes']) {
        return [413, ['code' => 'TOO_LARGE',
            'message' => 'Imagem acima de 10 MB. Reduza e tente de novo.']];
    }
    $mime = '';
    if (class_exists('finfo')) {
        $mime = (string)(new finfo(FILEINFO_MIME_TYPE))->buffer($binario);
        $esperado = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg',
            'png' => 'image/png', 'gif' => 'image/gif', 'webp' => 'image/webp'][$ext];
        if ($mime !== $esperado) {
            return [422, ['code' => 'VALIDATION',
                'message' => 'O arquivo não é uma imagem ' . strtoupper($ext) . ' de verdade.']];
        }
    }
    $arquivo = 'site-' . $installationId . '-'
        . substr(sha1($binario), 0, 20) . '.' . $ext;
    $dir = siteMidiaDir();
    $caminho = $dir . '/' . $arquivo;
    $reutilizada = is_file($caminho);
    if (!$reutilizada) {
        $gravou = function_exists('safeWriteFile')
            ? safeWriteFile($caminho, $binario)
            : @file_put_contents($caminho, $binario) !== false;
        if (!$gravou) {
            return [502, ['code' => 'UPLOAD_WRITE_FAILED',
                'message' => 'Não deu para guardar a imagem no Painel (permissão de escrita em storage/).']];
        }
    }
    $titulo = mb_substr(trim((string)($in['titulo'] ?? '')) ?: $nome, 0, 180);
    $existente = frenteCDbAll($db,
        'SELECT * FROM ext_site_midia WHERE arquivo = ? LIMIT 1', 's', [$arquivo]);
    if (!$existente) {
        frenteCDbExec($db,
            'INSERT INTO ext_site_midia (installation_id, arquivo, nome, mime,'
            . ' tamanho_bytes, criado_por) VALUES (?, ?, ?, ?, ?, ?)',
            'isssis', [$installationId, $arquivo, $titulo, $mime,
                strlen($binario), mb_substr($criadoPor, 0, 120)]);
        $existente = frenteCDbAll($db,
            'SELECT * FROM ext_site_midia WHERE arquivo = ? LIMIT 1', 's', [$arquivo]);
    }
    // Biblioteca única: registra também na da TV, se a base responder.
    try {
        $rows = frenteCDbAll($db,
            'SELECT * FROM ext_installations WHERE id = ? LIMIT 1',
            'i', [$installationId]);
        $inst = $rows[0] ?? [];
        $conn = $inst && function_exists('baseDbConnection')
            ? baseDbConnection($inst) : null;
        if ($conn) {
            try {
                if (function_exists('ensureTvSchema')) {
                    ensureTvSchema($conn,
                        sanitizeMaposTablePrefix(getMaposTablePrefix($db)));
                }
                if (function_exists('tvMidiaRegistrar')) {
                    tvMidiaRegistrar($conn,
                        sanitizeMaposTablePrefix(getMaposTablePrefix($db)),
                        siteMidiaUrl($arquivo), $titulo, 'upload');
                }
            } finally {
                $conn->close();
            }
        }
    } catch (Throwable $e) { /* biblioteca da TV é acessória aqui */ }
    return [201, ['midia' => siteMidiaNormalizar($existente[0]),
        'reutilizada' => $reutilizada]];
}

/** Apaga da biblioteca (arquivo + registro). Não mexe na config. */
function siteMidiaExcluir(LocalDbAdapter $db, int $installationId, int $id): array {
    ensureSiteSchema($db);
    $rows = frenteCDbAll($db,
        'SELECT * FROM ext_site_midia WHERE id = ? AND installation_id = ? LIMIT 1',
        'ii', [$id, $installationId]);
    if (!$rows) {
        return [404, ['code' => 'NOT_FOUND', 'message' => 'Imagem não encontrada.']];
    }
    frenteCDbExec($db, 'DELETE FROM ext_site_midia WHERE id = ?', 'i', [$id]);
    $caminho = siteMidiaDir() . '/' . basename((string)$rows[0]['arquivo']);
    if (is_file($caminho)) @unlink($caminho);
    return [200, ['ok' => true]];
}

/** Linha da mídia p/ servir publicamente (só arquivo conhecido). */
function siteMidiaParaServir(LocalDbAdapter $db, string $arquivo): ?array {
    $arquivo = basename(trim($arquivo));
    if (!preg_match('/^site-\d+-[a-f0-9]{20}\.(jpg|jpeg|png|gif|webp)$/', $arquivo)) {
        return null;
    }
    ensureSiteSchema($db);
    $rows = frenteCDbAll($db,
        'SELECT * FROM ext_site_midia WHERE arquivo = ? LIMIT 1', 's', [$arquivo]);
    if (!$rows) return null;
    $caminho = siteMidiaDir() . '/' . $arquivo;
    if (!is_file($caminho)) return null;
    $rows[0]['caminho'] = $caminho;
    return $rows[0];
}

/** Rotas autenticadas site/* (API de módulos; slug mapos-site). */

/**
 * Permissões do Site separadas por ação, reconferidas na base:
 * pmSite = ver/responder/exportar orçamentos e relatórios;
 * pmSiteEditar = rascunho e mídia; pmSitePublicar = publicar,
 * nova chave, domínio e pacote. Admin da base passa em tudo.
 * Sem usuario_id (chamada interna) mantém o comportamento antigo:
 * só a flag usuario_admin decide nas ações de administração.
 */
function sitePermissoesUsuario(LocalDbAdapter $db, int $instId, array $body, array $query): array {
    $admin = siteBool($body['usuario_admin'] ?? $query['usuario_admin'] ?? false);
    $usuarioId = (int)($body['usuario_id'] ?? $query['usuario_id'] ?? 0);
    $perms = ['admin' => $admin, 'pode_ver' => true,
        'pode_editar' => $admin, 'pode_publicar' => $admin,
        'pode_orcamentos' => true];
    if ($admin || $usuarioId <= 0) return $perms;
    try {
        $inst = frenteCDbOne($db, 'SELECT * FROM ext_installations WHERE id = ? LIMIT 1',
            'i', [$instId]);
        $conn = $inst && function_exists('baseDbConnection') ? baseDbConnection($inst) : null;
        if ($conn && function_exists('inventarioUsuarioTemPermissao')) {
            $perms['pode_editar'] = inventarioUsuarioTemPermissao($conn, $usuarioId, 'pmSiteEditar');
            $perms['pode_publicar'] = inventarioUsuarioTemPermissao($conn, $usuarioId, 'pmSitePublicar');
            $perms['pode_orcamentos'] = inventarioUsuarioTemPermissao($conn, $usuarioId, 'pmOrcamentos')
                || inventarioUsuarioTemPermissao($conn, $usuarioId, 'pmSite');
            if (method_exists($conn, 'close')) $conn->close();
        }
    } catch (Throwable $e) { /* sem base: fica só o ver/responder */ }
    return $perms;
}

/** Filtro compartilhado da lista/exportação de orçamentos. */
function siteOrcamentosFiltro(array $in): array {
    $onde = ['installation_id = ?']; $tipos = 'i'; $params = [];
    $busca = trim((string)($in['busca'] ?? ''));
    if ($busca !== '') {
        $onde[] = '(nome LIKE ? OR telefone LIKE ? OR email LIKE ?'
            . ' OR servico LIKE ? OR mensagem LIKE ?)';
        $like = '%' . $busca . '%';
        $tipos .= 'sssss'; array_push($params, $like, $like, $like, $like, $like);
    }
    $status = trim((string)($in['status'] ?? ''));
    if (in_array($status, ['novo', 'em_atendimento', 'atendido', 'arquivado'], true)) {
        $onde[] = 'status = ?'; $tipos .= 's'; $params[] = $status;
    }
    $origem = trim((string)($in['origem'] ?? ''));
    if ($origem !== '') { $onde[] = 'origem = ?'; $tipos .= 's'; $params[] = $origem; }
    foreach (['inicio' => '>=', 'fim' => '<='] as $campo => $op) {
        $dia = trim((string)($in[$campo] ?? ''));
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $dia)) {
            $onde[] = "DATE(created_at) {$op} ?"; $tipos .= 's'; $params[] = $dia;
        }
    }
    return [implode(' AND ', $onde), $tipos, $params];
}

/**
 * Conferência de DNS/SSL do domínio público, do ponto de vista do
 * servidor do Painel: resolve A/AAAA/CNAME, tenta HTTPS e lê a
 * validade do certificado. Limite: propagação de DNS e a rede do
 * visitante podem enxergar outra coisa; é conferência, não garantia.
 */
function siteDominioConferir(string $dominio): array {
    $dominio = siteDominioNormalizar($dominio);
    if ($dominio === '' || !siteDominioValido($dominio)) {
        return ['ok' => false, 'dominio' => $dominio,
            'erro' => 'Informe um domínio válido (ex.: www.suaempresa.com.br).'];
    }
    $registros = [];
    foreach (['A' => DNS_A, 'AAAA' => DNS_AAAA, 'CNAME' => DNS_CNAME] as $tipo => $const) {
        foreach (@dns_get_record($dominio, $const) ?: [] as $r) {
            $registros[] = ['tipo' => $tipo,
                'valor' => (string)($r['ip'] ?? $r['ipv6'] ?? $r['target'] ?? '')];
        }
    }
    $ips = array_values(array_filter(array_map(
        fn($r) => in_array($r['tipo'], ['A', 'AAAA'], true) ? $r['valor'] : '', $registros)));
    $interno = false;
    foreach ($ips as $ip) {
        if (!filter_var($ip, FILTER_VALIDATE_IP,
                FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) $interno = true;
    }
    $https = ['respondeu' => false, 'status' => 0, 'certificado_valido' => false,
        'certificado_expira_em' => null, 'erro' => null];
    if ($ips !== [] && !$interno) {
        $ctx = stream_context_create(['ssl' => ['capture_peer_cert' => true,
            'verify_peer' => true, 'verify_peer_name' => true, 'SNI_enabled' => true,
            'peer_name' => $dominio],
            'http' => ['method' => 'HEAD', 'timeout' => 6, 'ignore_errors' => true,
                'follow_location' => 0, 'header' => "User-Agent: PainelMaster-Site/1.0\r\n"]]);
        $resp = @file_get_contents('https://' . $dominio . '/', false, $ctx, 0, 1);
        foreach ($http_response_header ?? [] as $h) {
            if (preg_match('#^HTTP/\S+\s+(\d{3})#', $h, $m)) $https['status'] = (int)$m[1];
        }
        $https['respondeu'] = $https['status'] > 0;
        $cert = stream_context_get_params($ctx)['options']['ssl']['peer_certificate'] ?? null;
        if ($cert) {
            $info = @openssl_x509_parse($cert);
            if ($info && !empty($info['validTo_time_t'])) {
                $https['certificado_expira_em'] = date('Y-m-d', (int)$info['validTo_time_t']);
                $https['certificado_valido'] = (int)$info['validTo_time_t'] > time();
            }
        }
        if (!$https['respondeu']) {
            $https['erro'] = 'HTTPS não respondeu (certificado, hospedagem ou propagação).';
        }
    } elseif ($interno) {
        $https['erro'] = 'Domínio aponta para rede interna; conferência HTTPS recusada.';
    } else {
        $https['erro'] = 'Domínio ainda não resolve no DNS.';
    }
    return ['ok' => $ips !== [] && $https['respondeu'] && $https['certificado_valido'],
        'dominio' => $dominio, 'registros' => $registros, 'https' => $https,
        'limite' => 'Conferência feita do servidor do Painel; propagação de DNS pode levar horas e a rede do visitante pode ver outro resultado.'];
}

/**
 * Pacote pronto p/ outro domínio: index.php standalone que busca o
 * site publicado no Painel pelo slug (e repassa o orçamento),
 * .htaccess e README. Sem segredo interno: só slug + endereço do
 * Painel (a chave pública é opcional e não vai no pacote, pois o
 * banco guarda só o hash dela). Limite: o site continua dependendo
 * do Painel no ar para conteúdo e orçamento.
 */
function sitePacoteOutroDominio(array $cfg): array {
    if (!class_exists('ZipArchive')) {
        return [501, ['code' => 'ZIP_INDISPONIVEL',
            'message' => 'Este servidor não tem a extensão zip do PHP; peça à hospedagem para ativar.']];
    }
    $slug = (string)($cfg['slug'] ?? '');
    $painel = sitePainelBaseUrl();
    if ($slug === '' || $painel === '') {
        return [422, ['code' => 'VALIDATION',
            'message' => 'Publique o site antes de baixar o pacote (slug e endereço do Painel são necessários).']];
    }
    $index = "<?php\n"
        . "/** Site da empresa — pacote p/ outro domínio (Painel Master).\n"
        . " * Busca o site publicado no Painel e repassa o orçamento.\n"
        . " * Não edite: conteúdo se muda na tela Site do sistema. */\n"
        . "define('PM_SITE_PAINEL', " . var_export($painel, true) . ");\n"
        . "define('PM_SITE_SLUG', " . var_export($slug, true) . ");\n"
        . <<<'PHP'
$url = PM_SITE_PAINEL . '/site.php?s=' . urlencode(PM_SITE_SLUG);
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => http_build_query($_POST), CURLOPT_TIMEOUT => 15,
        CURLOPT_FOLLOWLOCATION => false]);
    curl_exec($ch);
    $destino = curl_getinfo($ch, CURLINFO_REDIRECT_URL) ?: '/?orcamento=ok#orcamento';
    curl_close($ch);
    header('Location: ' . (str_contains($destino, 'orcamento=') ? '/?' . substr($destino, strpos($destino, 'orcamento=')) : $destino), true, 303);
    exit;
}
$ch = curl_init($url);
curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15]);
$html = curl_exec($ch);
curl_close($ch);
if ($html === false || $html === '') {
    http_response_code(503);
    echo 'Site em preparação. Tente de novo em instantes.';
    exit;
}
// Links/formulário relativos apontam p/ o Painel; o POST volta p/ cá.
$html = preg_replace('/<head([^>]*)>/i', '<head$1><base href="' . PM_SITE_PAINEL . '/">', $html, 1);
$html = preg_replace('/(<form[^>]*\saction=")[^"]*(")/i', '$1/$2', $html);
header('Content-Type: text/html; charset=utf-8');
echo $html;
PHP;
    $readme = "Site em outro domínio — como instalar\n"
        . "1) Suba index.php e .htaccess na pasta pública do domínio (public_html).\n"
        . "2) Aponte o DNS do domínio para esta hospedagem e ative o SSL (https).\n"
        . "3) Na tela Site do sistema, informe o domínio e confira DNS/SSL.\n"
        . "O conteúdo vem do Painel Master (slug {$slug}); editar é lá.\n"
        . "Limite: se o Painel estiver fora do ar, esta página mostra 'em preparação'.\n";
    $tmp = tempnam(sys_get_temp_dir(), 'pm-site-pacote-');
    $zip = new ZipArchive();
    if ($tmp === false || $zip->open($tmp, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
        return [500, ['code' => 'INTERNAL', 'message' => 'Não foi possível montar o pacote.']];
    }
    $zip->addFromString('index.php', $index);
    $zip->addFromString('.htaccess',
        "Options -Indexes\n<FilesMatch \"\\.(json|log|md)$\">\n  Require all denied\n</FilesMatch>\n");
    $zip->addFromString('README.txt', $readme);
    $zip->close();
    $conteudo = (string)file_get_contents($tmp);
    @unlink($tmp);
    return [200, ['arquivo' => ['nome' => 'site-' . $slug . '-outro-dominio.zip',
        'mime' => 'application/zip', 'formato' => 'zip',
        'conteudo_base64' => base64_encode($conteudo)],
        'limite' => 'O pacote busca o conteúdo no Painel; sem Painel no ar, mostra "em preparação".']];
}

/**
 * Converte o pedido do site (orçamento) em cliente/produto
 * (cadastros idempotentes) ou pedido/OS/venda (conversão ÚNICA
 * entre os três: id já gravado devolve o mesmo; outro destino =
 * 409). Anexo vai p/ a OS na conversão; no pedido fica vinculado
 * no Painel (origem_tipo=site) p/ baixar na tela de Pedidos.
 * Quem chama de Pedidos já conferiu pmPedidosConverter e passa
 * $conferirPermissaoOrcamentos=false.
 */
function siteOrcamentoConverter(LocalDbAdapter $db, array $cfg, array $ctx,
    int $instId, array $body, bool $conferirPermissaoOrcamentos = true): array {

    $id = (int)($body['id'] ?? 0);
    if ($conferirPermissaoOrcamentos) {
        $perms = sitePermissoesUsuario($db, $instId, $body, []);
        if (!$perms['pode_orcamentos']) {
            return [403, ['code' => 'FORBIDDEN',
                'message' => 'Exige a permissão Orçamentos (pmOrcamentos) ou administrador.']];
        }
    }
    $destino = trim((string)($body['destino'] ?? 'cliente'));
    if (!$id || !in_array($destino, ['cliente', 'os', 'venda', 'pedido', 'produto'], true)) {
        return [422, ['code' => 'VALIDATION',
            'message' => 'Informe id e destino (cliente, os, venda, pedido ou produto).']];
    }
    $orc = frenteCDbOne($db,
        'SELECT * FROM ext_site_orcamentos WHERE id = ? AND installation_id = ? LIMIT 1',
        'ii', [$id, $instId]);
    if (!$orc) return [404, ['code' => 'NOT_FOUND', 'message' => 'Orçamento não encontrado.']];
    $coluna = ['cliente' => 'cliente_id', 'os' => 'os_id',
        'venda' => 'venda_id', 'pedido' => 'pedido_id',
        'produto' => 'produto_id'][$destino];
    if (!empty($orc[$coluna])) {
        // Retry da OS retoma o envio dos anexos que faltaram.
        $avisosRetry = $destino === 'os'
            ? siteAnexosEnviarParaOs($db, $cfg, array_merge($ctx,
                ['installation_id' => $instId]), $instId, $id, (int)$orc[$coluna])
            : [];
        return [200, ['orcamento' => siteOrcamentoComAnexos($db, $instId, $orc),
            'destino' => $destino, 'destino_id' => (int)$orc[$coluna],
            'ja_existia' => true, 'avisos' => $avisosRetry]];
    }
    // Conversão única: já virou OS/venda/pedido não vira outro.
    // Cliente e produto são cadastros (idempotentes): cadastrar o
    // produto da arte NÃO impede abrir a OS/pedido depois, e vice-versa.
    foreach (['os' => 'os_id', 'venda' => 'venda_id',
              'pedido' => 'pedido_id'] as $destFeito => $colFeita) {
        if (in_array($destino, ['os', 'venda', 'pedido'], true) && !empty($orc[$colFeita])) {
            $rotuloFeito = ['os' => 'OS', 'venda' => 'venda',
                'pedido' => 'pedido'][$destFeito];
            return [409, ['code' => 'JA_CONVERTIDO',
                'message' => 'Orçamento já convertido para ' . $rotuloFeito
                    . ' #' . (int)$orc[$colFeita]
                    . '. Conversão é única: não é possível converter de novo.',
                'destino' => $destFeito,
                'destino_id' => (int)$orc[$colFeita],
                'orcamento' => siteOrcamentoComAnexos($db, $instId, $orc)]];
        }
    }
    if ($destino === 'pedido' && function_exists('pmModuloAtivoNaBase')
            && !pmModuloAtivoNaBase($db, $instId, 'mapos-pedidos-trocas')) {
        return [409, ['code' => 'MODULO_AUSENTE',
            'message' => 'Módulo Pedidos não está instalado/ativo nesta base; converta para cliente ou OS.']];
    }
    $inst = frenteCDbOne($db, 'SELECT * FROM ext_installations WHERE id = ? LIMIT 1',
        'i', [$instId]);
    if (!$inst) return [502, ['code' => 'BASE_UNREACHABLE', 'message' => 'Base não encontrada.']];
    $ctxFull = array_merge($ctx, $inst);
    $usuarioId = (int)($body['usuario_id'] ?? 0);
    $clienteId = !empty($orc['cliente_id']) ? (int)$orc['cliente_id'] : 0;
    if ($clienteId <= 0) {
        $cadastro = ['nome' => mb_substr((string)$orc['nome'], 0, 255)];
        $tel = mb_substr(trim((string)$orc['telefone']), 0, 20);
        if ($tel !== '') $cadastro['celular'] = $tel;
        $email = mb_substr(trim((string)$orc['email']), 0, 100);
        if ($email !== '') $cadastro['email'] = $email;
        $r = maposApiRequest($db, $cfg, $ctxFull, 'POST', 'clientes', $cadastro);
        $clienteId = (int)($r['data']['data']['id'] ?? 0);
        if (!$r['ok'] || !$clienteId) {
            return [502, ['code' => 'MAPOS_API_ERROR',
                'message' => 'Cadastro do cliente recusado pela base (HTTP ' . $r['status'] . ').']];
        }
        frenteCDbExec($db, 'UPDATE ext_site_orcamentos SET cliente_id = ?'
            . ' WHERE id = ? AND installation_id = ?', 'iii', [$clienteId, $id, $instId]);
        $orc['cliente_id'] = $clienteId;
    }
    $destinoId = $clienteId;
    $avisos = [];
    if ($destino === 'os') {
        $corpoOs = ['cliente_id' => $clienteId,
            'data_final' => date('Y-m-d', strtotime('+7 days')),
            'descricao_produto' => mb_substr('Orçamento nº ' . $id
                . ((string)$orc['servico'] !== '' ? ' — ' . $orc['servico'] : ''), 0, 200),
            'observacoes' => '[Painel Master] OS do orçamento nº ' . $id
                . ' (' . (string)($orc['origem'] ?? 'site') . '). '
                . trim((string)$orc['nome'] . ' · ' . (string)$orc['telefone']
                    . ((string)$orc['servico'] !== '' ? ' · ' . $orc['servico'] : '')
                    . '. ' . (string)$orc['mensagem'])];
        if ($usuarioId > 0) $corpoOs['tecnico_id'] = $usuarioId;
        $r = maposApiRequest($db, $cfg, $ctxFull, 'POST', 'os', $corpoOs);
        $destinoId = (int)($r['data']['data']['id'] ?? 0);
        if (!$r['ok'] || !$destinoId) {
            return [502, ['code' => 'MAPOS_API_ERROR',
                'message' => 'Cliente criado (#' . $clienteId . '), mas a OS falhou (HTTP '
                    . $r['status'] . '). Tente de novo: o cliente não duplica.']];
        }
        // Anexo do site vai junto p/ a OS (APIv2, via Painel).
        $avisos = array_merge($avisos, siteAnexosEnviarParaOs(
            $db, $cfg, $ctxFull, $instId, $id, $destinoId));
    } elseif ($destino === 'venda') {
        $r = maposApiRequest($db, $cfg, $ctxFull, 'POST', 'vendas',
            ['cliente_id' => $clienteId]);
        $destinoId = (int)($r['data']['data']['id'] ?? 0);
        if (!$r['ok'] || !$destinoId) {
            return [502, ['code' => 'MAPOS_API_ERROR',
                'message' => 'Cliente criado (#' . $clienteId . '), mas a venda falhou (HTTP '
                    . $r['status'] . '). Tente de novo: o cliente não duplica.']];
        }
        if (!empty($orc['produto_id'])) {
            $rItem = maposApiRequest($db, $cfg, $ctxFull, 'POST',
                'vendas/' . $destinoId . '/produtos',
                ['produto_id' => (int)$orc['produto_id'], 'quantidade' => 1]);
            if (!$rItem['ok']) {
                $avisos[] = 'Venda criada, mas o produto #' . (int)$orc['produto_id']
                    . ' não entrou como item (HTTP ' . $rItem['status']
                    . '); lance na venda.';
            }
        }
    } elseif ($destino === 'produto') {
        // Cadastrar produto a partir do pedido do site (arte/foto
        // anexada fica no Painel, vinculada; a APIv2 de produtos não
        // tem campo de imagem conhecido — nada é inventado p/ a base).
        $prodIn = is_array($body['produto'] ?? null) ? $body['produto'] : $body;
        $anexosProd = siteAnexosDoOrcamento($db, $instId, $id);
        $descProd = trim((string)($prodIn['descricao'] ?? ''));
        if ($descProd === '') {
            $descProd = trim((string)$orc['servico']);
        }
        if ($descProd === '' && $anexosProd) {
            $descProd = trim((string)pathinfo(
                (string)$anexosProd[0]['nome'], PATHINFO_FILENAME));
        }
        if ($descProd === '') $descProd = 'Produto do site nº ' . $id;
        $numProd = static fn($v): float => max(0.0, (float)str_replace(
            ',', '.', (string)($v ?? 0)));
        $corpoProd = [
            'descricao' => mb_substr($descProd, 0, 180),
            'unidade' => mb_substr(trim((string)($prodIn['unidade'] ?? 'UN')) ?: 'UN', 0, 10),
            'preco_compra' => $numProd($prodIn['preco_compra'] ?? 0),
            'preco_venda' => $numProd($prodIn['preco_venda'] ?? 0),
            'estoque' => $numProd($prodIn['estoque'] ?? 0),
        ];
        $r = maposApiRequest($db, $cfg, $ctxFull, 'POST', 'produtos', $corpoProd);
        $destinoId = (int)($r['data']['data']['id'] ?? 0);
        if (!$r['ok'] || !$destinoId) {
            return [502, ['code' => 'MAPOS_API_ERROR',
                'message' => 'Cadastro do produto recusado pela base (HTTP '
                    . $r['status'] . '). Tente de novo: nada foi duplicado.']];
        }
        if ($anexosProd) {
            $avisos[] = 'Produto #' . $destinoId . ' cadastrado. O anexo continua '
                . 'guardado no Painel, vinculado a este pedido do site '
                . '(baixe na tela de Pedidos quando precisar da arte/foto).';
        }
    } elseif ($destino === 'pedido') {
        $conn = function_exists('baseDbConnection') ? baseDbConnection($inst) : null;
        if (!$conn) return [502, ['code' => 'BASE_DB_UNREACHABLE',
            'message' => 'Banco da base inacessível ao Painel no momento.']];
        $p = sanitizeMaposTablePrefix(getMaposTablePrefix($db));
        try {
            $codigo = 'PED-' . date('ymd') . '-'
                . strtoupper(substr(bin2hex(random_bytes(3)), 0, 5));
            $anexosPed = siteAnexosDoOrcamento($db, $instId, $id);
            $obs = '[Painel Master] Pedido do site nº ' . $id
                . (!empty($orc['servico']) ? ' — ' . (string)$orc['servico'] : '')
                . '. ' . (string)$orc['mensagem']
                . ($anexosPed ? ' Anexo(s) no Painel: ' . implode(', ',
                    array_map(static fn(array $a): string => (string)$a['nome'],
                        $anexosPed)) . ' (baixar na tela de Pedidos).' : '');
            if (function_exists('ensurePedidosBancadaSchema')) {
                ensurePedidosBancadaSchema($conn, $p);
            }
            $st = $conn->prepare("INSERT INTO `{$p}pedidos`"
                . ' (codigo, tipo, status, clientes_id, usuarios_id,'
                . ' origem_tipo, origem_id, observacoes)'
                . ' VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
            $tipoPed = 'cliente'; $statusPed = 'Aberto';
            $uidPed = $usuarioId > 0 ? $usuarioId : null;
            $origemPed = 'site';
            $st->bind_param('sssiisis', $codigo, $tipoPed, $statusPed,
                $clienteId, $uidPed, $origemPed, $id, $obs);
            $st->execute();
            $destinoId = (int)$conn->insert_id;
            $st->close();
            // Produto já cadastrado entra vinculado (preço do cadastro);
            // sem produto, item livre com o que a pessoa pediu.
            $prodPedId = !empty($orc['produto_id']) ? (int)$orc['produto_id'] : null;
            $precoPed = 0.0; $descPed = '';
            if ($prodPedId) {
                $rProd = maposApiRequest($db, $cfg, $ctxFull, 'GET',
                    'produtos/' . $prodPedId);
                $dProd = is_array($rProd['data']['data'] ?? null)
                    ? $rProd['data']['data'] : [];
                $descPed = mb_substr(trim((string)($dProd['descricao'] ?? '')), 0, 180);
                $precoPed = max(0.0, (float)($dProd['preco_venda'] ?? $dProd['preco'] ?? 0));
            }
            if ($descPed === '') {
                $descPed = mb_substr(trim((string)$orc['servico']) !== ''
                    ? (string)$orc['servico'] : 'Pedido do site nº ' . $id, 0, 180);
            }
            $catPed = $prodPedId ? 'produto' : 'servico';
            $st = $conn->prepare("INSERT INTO `{$p}pedidos_itens`"
                . ' (pedido_id, produtos_id, categoria_item, descricao, quantidade,'
                . ' preco_custo, preco_unitario, subtotal)'
                . ' VALUES (?, ?, ?, ?, 1, 0, ?, ?)');
            $st->bind_param('iissdd', $destinoId, $prodPedId, $catPed,
                $descPed, $precoPed, $precoPed);
            $st->execute();
            $st->close();
            if ($precoPed > 0) {
                $st = $conn->prepare("UPDATE `{$p}pedidos` SET valor_bruto = ?,"
                    . ' valor_liquido = ? WHERE id = ?');
                $st->bind_param('ddi', $precoPed, $precoPed, $destinoId);
                $st->execute(); $st->close();
            }
            if (function_exists('pedidosHistoricoRegistrar')) pedidosHistoricoRegistrar($conn, $p, $destinoId, null, 'criado',
                'Pedido recebido do site (nº ' . $id . ')'
                . ($anexosPed ? ' com ' . count($anexosPed) . ' anexo(s) no Painel.' : '.'),
                $usuarioId);
        } catch (Throwable $e) {
            return [502, ['code' => 'BASE_DB_ERROR',
                'message' => 'Cliente criado (#' . $clienteId . '), mas o pedido falhou: '
                    . $e->getMessage() . ' Tente de novo: o cliente não duplica.']];
        } finally {
            if (method_exists($conn, 'close')) $conn->close();
        }
    }
    if (in_array($destino, ['os', 'venda', 'pedido'], true)) {
        frenteCDbExec($db, "UPDATE ext_site_orcamentos SET {$coluna} = ?,"
            . " status = 'atendido', convertido_em = CURRENT_TIMESTAMP,"
            . ' convertido_por = ? WHERE id = ? AND installation_id = ?',
            'isii', [$destinoId, (string)($body['usuario_nome'] ?? ''), $id, $instId]);
        $orc['status'] = 'atendido';
    } else {
        // Cadastro (cliente/produto): grava o id sem fechar o pedido
        // do site — ele ainda pode virar pedido/OS/venda.
        frenteCDbExec($db, "UPDATE ext_site_orcamentos SET {$coluna} = ?"
            . ' WHERE id = ? AND installation_id = ?',
            'iii', [$destinoId, $id, $instId]);
    }
    $orc[$coluna] = $destinoId;
    siteHistoricoRegistrar($db, $instId, 'orcamento_converter',
        (string)($body['usuario_nome'] ?? ''),
        'orçamento #' . $id . ' -> ' . $destino . ' #' . $destinoId);
    return [201, ['orcamento' => siteOrcamentoComAnexos($db, $instId, $orc),
        'destino' => $destino, 'destino_id' => $destinoId,
        'cliente_id' => $clienteId, 'avisos' => $avisos]];
}

function moduleApiSite(LocalDbAdapter $db, array $cfg, array $ctx,
    string $route, string $method, array $body, array $query): ?array {
    if (!str_starts_with($route, 'site/')) return null;
    $slug = (string)($ctx['module_slug'] ?? '');
    // Módulo Orçamentos usa só as rotas de orçamento (mesma fila).
    $rotasOrcamentos = ['site/orcamentos', 'site/orcamentos/exportar',
        'site/orcamentos_resumo', 'site/orcamento_criar',
        'site/orcamento_status', 'site/orcamento_converter'];
    if ($slug !== '' && $slug !== PM_SITE_SLUG
        && !($slug === 'mapos-orcamentos'
            && in_array($route, $rotasOrcamentos, true))) {
        return [403, ['code' => 'FORBIDDEN',
            'message' => 'Rotas site/* são do módulo Site (orçamentos: módulo Orçamentos).']];
    }
    $metodos = ['site/estado' => ['GET'], 'site/configurar' => ['POST'],
        'site/orcamento_status' => ['POST'], 'site/relatorios' => ['GET'],
        'site/orcamento_criar' => ['POST'],
        'site/orcamentos_resumo' => ['GET'],
        'site/midia/upload' => ['POST'], 'site/midia/excluir' => ['POST'],
        'site/orcamentos' => ['GET'], 'site/orcamentos/exportar' => ['GET'],
        'site/orcamento_converter' => ['POST'], 'site/chave/gerar' => ['POST'],
        'site/dominio/conferir' => ['POST'], 'site/pacote' => ['GET']];
    if (!isset($metodos[$route])) {
        return [404, ['code' => 'NOT_FOUND', 'message' => 'Rota do Site não encontrada.']];
    }
    if (!in_array($method, $metodos[$route], true)) {
        return [405, ['code' => 'METHOD_NOT_ALLOWED',
            'message' => 'Use ' . implode(' ou ', $metodos[$route]) . ' nesta rota.']];
    }
    $instId = (int)($ctx['installation_id'] ?? 0);
    if ($instId <= 0) {
        return [422, ['code' => 'VALIDATION', 'message' => 'Instalação não identificada.']];
    }
    ensureSiteSchema($db);

    if ($route === 'site/estado') {
        $linha = siteConfigLinha($db, $instId);
        $rascunho = siteConfigRascunhoDaLinha($linha);
        // Tela edita o rascunho; público continua no publicado.
        $config = siteConfigParaTela($rascunho ?? siteConfigDaLinha($linha));
        $orcamentos = siteOrcamentosComAnexos($db, $instId, frenteCDbAll($db,
            'SELECT * FROM ext_site_orcamentos WHERE installation_id = ?'
            . ' ORDER BY id DESC LIMIT 20', 'i', [$instId]));
        return [200, [
            'configurado' => $linha
                ? (!empty($linha['configurado']) || $rascunho !== null) : false,
            'publicado' => $linha ? !empty($linha['publicado']) : false,
            'tem_rascunho' => $rascunho !== null,
            'historico' => siteHistoricoListar($db, $instId),
            'config' => $config,
            'tipos' => array_map(static fn(array $t): array => [
                'id' => $t['id'], 'nome' => $t['nome'],
                'descricao' => $t['descricao'],
                'servicos_padrao' => $t['servicos_padrao'],
                'widgets' => $t['widgets'],
                'tema_sugerido' => $t['tema_sugerido'],
                'slogan_padrao' => $t['slogan_padrao'],
                'sobre_padrao' => $t['sobre_padrao'],
                'imagem_padrao' => siteImagemPadraoUrl($t['id']),
            ], siteTiposEmpresa()),
            // Foto padrão de cada tipo (prévia na tela; campo vazio
            // = usa a do tipo, trocar o tipo troca a foto).
            'imagens_padrao' => array_column(array_map(
                static fn(array $t): array => [$t['id'],
                    siteImagemPadraoUrl($t['id'])],
                siteTiposEmpresa()), 1, 0),
            // Conjunto padrão por seção de cada tipo (prévia sem
            // repetir a mesma foto em hero/galeria/sobre/destaques).
            'imagens_padrao_secoes' => array_column(array_map(
                static fn(array $t): array => [$t['id'],
                    siteImagensPadrao($t['id'])],
                siteTiposEmpresa()), 1, 0),
            'tipos_empresa' => siteTiposEmpresa(),
            'temas' => siteTemas(),
            'empresa_base' => siteEmpresaBase($db, $instId),
            'campanhas_site' => siteCampanhasTv($db, $instId, false),
            'midia_biblioteca' => siteMidiaListar($db, $instId),
            'secoes_layout' => siteSecoesLayout(),
            'catalogo_base' => siteCatalogoBase($db, $instId,
                (string)($query['busca'] ?? '')),
            'orcamentos' => $orcamentos,
            'orcamentos_novos' => (int)(siteResumo($db, $instId)['orcamentos_novos'] ?? 0),
            'pedidos_disponivel' => function_exists('pmModuloAtivoNaBase')
                ? pmModuloAtivoNaBase($db, $instId, 'mapos-pedidos-trocas') : false,
            'usuario' => sitePermissoesUsuario($db, $instId, $body, $query),
            'resumo' => siteResumo($db, $instId),
            'url_publica' => siteUrlPublica($config),
            'api_publica' => siteUrlApiPublica($config),
            'chave_publica_mascarada' => siteChaveMascarada($linha),
            // Padrão do botão quando config.area_cliente_url está
            // vazio (endereço da base); '' = sem botão até configurar.
            'area_cliente_url_padrao' => siteAreaClienteUrl($db, $linha,
                array_merge($config, ['area_cliente_url' => '']), $instId),
        ]];
    }

    if ($route === 'site/configurar') {
        // Editar rascunho ≠ publicar: pmSiteEditar x pmSitePublicar
        // (admin passa; usuario_admin já reconferido antes do despacho).
        $in = is_array($body['config'] ?? null) ? $body['config'] : $body;
        $acao = trim((string)($body['acao'] ?? $in['acao'] ?? 'salvar'));
        $perms = sitePermissoesUsuario($db, $instId, $body, $query);
        $precisaPublicar = in_array($acao, ['publicar', 'despublicar', 'salvar'], true);
        if ($precisaPublicar && !$perms['pode_publicar']) {
            return [403, ['code' => 'FORBIDDEN',
                'message' => 'Publicar/tirar do ar exige a permissão Site: publicar (pmSitePublicar) ou administrador.']];
        }
        if (!$precisaPublicar && !$perms['pode_editar'] && !$perms['pode_publicar']) {
            return [403, ['code' => 'FORBIDDEN',
                'message' => 'Editar o site exige a permissão Site: editar (pmSiteEditar) ou administrador.']];
        }
        unset($in['usuario_id'], $in['usuario_admin'], $in['usuario_nome'], $in['acao']);
        return siteConfigSalvar($db, $instId, $in, $acao,
            (string)($body['usuario_nome'] ?? ''));
    }

    if ($route === 'site/orcamento_status') {
        $perms = sitePermissoesUsuario($db, $instId, $body, $query);
        if (!$perms['pode_orcamentos']) {
            return [403, ['code' => 'FORBIDDEN',
                'message' => 'Exige a permissão Orçamentos (pmOrcamentos) ou administrador.']];
        }
        $id = (int)($body['id'] ?? 0);
        $status = trim((string)($body['status'] ?? ''));
        if (!$id || !in_array($status,
            ['novo', 'em_atendimento', 'atendido', 'arquivado'], true)) {
            return [422, ['code' => 'VALIDATION',
                'message' => 'Informe id e status (novo, em_atendimento, atendido ou arquivado).']];
        }
        $rows = frenteCDbAll($db,
            'SELECT * FROM ext_site_orcamentos WHERE id = ? AND installation_id = ? LIMIT 1',
            'ii', [$id, $instId]);
        if (!$rows) {
            return [404, ['code' => 'NOT_FOUND', 'message' => 'Orçamento não encontrado.']];
        }
        if ($status === 'novo' && (!empty($rows[0]['os_id'])
            || !empty($rows[0]['venda_id']) || !empty($rows[0]['pedido_id']))) {
            return [409, ['code' => 'JA_CONVERTIDO',
                'message' => 'Orçamento já convertido não volta para novo.']];
        }
        frenteCDbExec($db,
            'UPDATE ext_site_orcamentos SET status = ?, atendido_por = ?'
            . ' WHERE id = ? AND installation_id = ?',
            'ssii', [$status, (string)($body['usuario_nome'] ?? ''), $id, $instId]);
        $rows[0]['status'] = $status;
        $rows[0]['atendido_por'] = (string)($body['usuario_nome'] ?? '');
        return [200, ['orcamento' => siteOrcamentoComAnexos($db, $instId, $rows[0])]];
    }

    if ($route === 'site/orcamento_criar') {
        // Orçamento manual (balcão/telefone/WhatsApp) na mesma fila.
        $perms = sitePermissoesUsuario($db, $instId, $body, $query);
        if (!$perms['pode_orcamentos']) {
            return [403, ['code' => 'FORBIDDEN',
                'message' => 'Exige a permissão Orçamentos (pmOrcamentos) ou administrador.']];
        }
        $dados = siteOrcamentoValidar($body);
        if (isset($dados['erro'])) {
            return [422, ['code' => 'VALIDATION', 'message' => $dados['erro']]];
        }
        $gravado = siteOrcamentoGravar($db, $instId, $dados, 'manual',
            (string)($body['usuario_nome'] ?? ''), 20);
        if (isset($gravado['erro'])) {
            return [429, ['code' => 'RATE_LIMIT', 'message' => $gravado['erro']]];
        }
        $row = frenteCDbOne($db,
            'SELECT * FROM ext_site_orcamentos WHERE id = ? AND installation_id = ?',
            'ii', [$gravado['id'], $instId]);
        return [$gravado['duplicado'] ? 200 : 201, [
            'orcamento' => $row ? siteOrcamentoComAnexos($db, $instId, $row) : null,
            'duplicado' => $gravado['duplicado'],
            'orcamentos_novos' => (int)(siteResumo($db, $instId)['orcamentos_novos'] ?? 0),
        ]];
    }

    if ($route === 'site/orcamentos_resumo') {
        // Botão flutuante na lista de OS: contador + fila resumida.
        $perms = sitePermissoesUsuario($db, $instId, $body, $query);
        if (!$perms['pode_orcamentos']) {
            return [403, ['code' => 'FORBIDDEN',
                'message' => 'Exige a permissão Orçamentos (pmOrcamentos) ou administrador.']];
        }
        $limite = max(1, min(30, (int)($query['limite'] ?? 10)));
        $rows = frenteCDbAll($db,
            'SELECT * FROM ext_site_orcamentos WHERE installation_id = ?'
            . " AND status IN ('novo', 'em_atendimento')"
            . " ORDER BY CASE WHEN status = 'novo' THEN 0 ELSE 1 END, id DESC"
            . " LIMIT {$limite}", 'i', [$instId]);
        $novos = frenteCDbOne($db,
            'SELECT COUNT(*) AS n FROM ext_site_orcamentos'
            . " WHERE installation_id = ? AND status = 'novo'", 'i', [$instId]);
        return [200, [
            'orcamentos_novos' => (int)($novos['n'] ?? 0),
            'orcamentos' => siteOrcamentosComAnexos($db, $instId, $rows),
        ]];
    }

    if ($route === 'site/midia/upload' || $route === 'site/midia/excluir') {
        $perms = sitePermissoesUsuario($db, $instId, $body, $query);
        if (!$perms['pode_editar'] && !$perms['pode_publicar']) {
            return [403, ['code' => 'FORBIDDEN',
                'message' => 'Importar/apagar imagens exige Site: editar (pmSiteEditar) ou administrador.']];
        }
        if ($route === 'site/midia/upload') {
            return siteMidiaImportar($db, $instId, $body,
                (string)($body['usuario_nome'] ?? ''));
        }
        return siteMidiaExcluir($db, $instId, (int)($body['id'] ?? 0));
    }

    if ($route === 'site/orcamentos' || $route === 'site/orcamentos/exportar') {
        [$onde, $tipos, $params] = siteOrcamentosFiltro($query);
        $params = array_merge([$instId], $params);
        if ($route === 'site/orcamentos/exportar') {
            $formato = strtolower(trim((string)($query['formato'] ?? ''))) === 'xls' ? 'xls' : 'csv';
            $linhas = [];
            $rowsExp = frenteCDbAll($db, "SELECT * FROM ext_site_orcamentos WHERE {$onde}"
                    . ' ORDER BY id DESC LIMIT 5000', $tipos, $params);
            foreach (siteOrcamentosComAnexos($db, $instId, $rowsExp) as $o) {
                $linhas[] = [$o['id'], $o['created_at'], $o['nome'], $o['telefone'],
                    $o['email'], $o['servico'], $o['mensagem'], $o['origem'], $o['status'],
                    $o['cliente_id'] ?? '', $o['os_id'] ?? '', $o['venda_id'] ?? '',
                    $o['pedido_id'] ?? '', $o['produto_id'] ?? '',
                    implode(', ', array_map(static fn(array $a): string =>
                        (string)$a['nome'], $o['anexos'] ?? [])),
                    $o['criado_por'] ?? ''];
            }
            $arq = pmExportarArquivo('site-orcamentos',
                ['id', 'recebido_em', 'nome', 'telefone', 'email', 'servico',
                 'mensagem', 'origem', 'status', 'cliente_id', 'os_id', 'venda_id',
                 'pedido_id', 'produto_id', 'anexos', 'criado_por'],
                $linhas, $formato);
            return [200, ['arquivo' => ['nome' => $arq['nome_arquivo'],
                'mime' => $arq['mime'], 'formato' => $formato,
                'conteudo_base64' => base64_encode($arq['conteudo'])]]];
        }
        $limite = max(1, min(200, (int)($query['limite'] ?? 50)));
        $offset = max(0, (int)($query['offset'] ?? 0));
        $total = frenteCDbOne($db,
            "SELECT COUNT(*) AS n FROM ext_site_orcamentos WHERE {$onde}", $tipos, $params);
        $rows = frenteCDbAll($db, "SELECT * FROM ext_site_orcamentos WHERE {$onde}"
            . " ORDER BY id DESC LIMIT {$limite} OFFSET {$offset}", $tipos, $params);
        return [200, ['orcamentos' => siteOrcamentosComAnexos($db, $instId, $rows),
            'total' => (int)($total['n'] ?? 0), 'limite' => $limite, 'offset' => $offset,
            'orcamentos_novos' => (int)(siteResumo($db, $instId)['orcamentos_novos'] ?? 0)]];
    }

    if ($route === 'site/orcamento_converter') {
        return siteOrcamentoConverter($db, $cfg, $ctx, $instId, $body);
    }

    if ($route === 'site/chave/gerar' || $route === 'site/dominio/conferir'
            || $route === 'site/pacote') {
        $perms = sitePermissoesUsuario($db, $instId, $body, $query);
        if (!$perms['pode_publicar']) {
            return [403, ['code' => 'FORBIDDEN',
                'message' => 'Exige Site: publicar (pmSitePublicar) ou administrador.']];
        }
        $linha = siteConfigLinha($db, $instId);
        $cfgAtual = siteConfigDaLinha($linha);
        if ($route === 'site/dominio/conferir') {
            $dominio = trim((string)($body['dominio'] ?? ''))
                ?: (string)($cfgAtual['dominio_publico'] ?? '');
            return [200, siteDominioConferir($dominio)];
        }
        if ($route === 'site/pacote') {
            return sitePacoteOutroDominio($cfgAtual);
        }
        if (!$linha) {
            return [422, ['code' => 'VALIDATION',
                'message' => 'Configure/publique o site antes de gerar a chave.']];
        }
        $chaveNova = 'pm-site-' . bin2hex(random_bytes(18));
        frenteCDbExec($db, 'UPDATE ext_site_config SET chave_publica_hash = ?,'
            . ' chave_publica_prefixo = ?, updated_at = CURRENT_TIMESTAMP'
            . ' WHERE installation_id = ?',
            'ssi', [hash('sha256', $chaveNova), substr($chaveNova, 0, 12), $instId]);
        siteHistoricoRegistrar($db, $instId, 'chave_gerar',
            (string)($body['usuario_nome'] ?? ''));
        // Única vez que a chave inteira aparece; a anterior morreu.
        return [200, ['chave_publica' => $chaveNova,
            'chave_publica_mascarada' => substr($chaveNova, 0, 12) . '••••••••',
            'aviso' => 'Chave anterior invalidada. Atualize onde ela estava (pacote de outro domínio/integrações).']];
    }

    // site/relatorios
    return [200, siteRelatorios($db, $instId)];
}

/**
 * Resolve o site público por slug, chave pública ou domínio (Host).
 * Retorna a linha de ext_site_config ou null. Não confere publicado:
 * quem chama decide (página "em preparação" vs JSON 404).
 */
function siteResolverPublico(LocalDbAdapter $db, string $slug = '',
    string $chave = '', string $host = ''): ?array {
    ensureSiteSchema($db);
    $slug = siteSlugNormalizar($slug);
    if ($slug !== '') {
        $rows = frenteCDbAll($db,
            'SELECT * FROM ext_site_config WHERE slug = ? LIMIT 1', 's', [$slug]);
        return $rows[0] ?? null;
    }
    $chave = trim($chave);
    if ($chave !== '') {
        $rows = frenteCDbAll($db,
            'SELECT * FROM ext_site_config WHERE chave_publica_hash = ? LIMIT 1',
            's', [hash('sha256', $chave)]);
        return $rows[0] ?? null;
    }
    $dominio = siteDominioNormalizar($host);
    if ($dominio !== '') {
        $rows = frenteCDbAll($db,
            'SELECT * FROM ext_site_config WHERE dominio = ? LIMIT 1',
            's', [$dominio]);
        return $rows[0] ?? null;
    }
    return null;
}

/** Config só com o que pode ir p/ a rua (sem ids internos/chave). */
function siteConfigPublica(array $cfg): array {
    $efetivo = siteTemaEfetivo($cfg);
    $publica = $cfg;
    unset($publica['campanhas_ids']);
    $publica['tema'] = $efetivo['tema'];
    $publica['cor_primaria'] = $efetivo['cor_primaria'];
    $publica['cor_destaque'] = $efetivo['cor_destaque'];
    $publica['cor_fundo'] = $efetivo['cor_fundo'];
    $publica['cor_texto'] = $efetivo['cor_texto'];
    // Slogan/sobre vazios nascem do tipo (hero com título forte,
    // nunca só o nome da empresa repetido).
    $tipoPub = siteTipoEmpresa((string)($cfg['tipo_empresa'] ?? ''));
    if ($tipoPub) {
        if (trim((string)($publica['slogan'] ?? '')) === '') {
            $publica['slogan'] = (string)$tipoPub['slogan_padrao'];
        }
        if (trim((string)($publica['sobre'] ?? '')) === '') {
            $publica['sobre'] = (string)$tipoPub['sobre_padrao'];
        }
        if (empty($publica['servicos'])) {
            $publica['servicos'] = $tipoPub['servicos_padrao'];
        }
    }
    if (empty($cfg['mostrar_precos'])) {
        foreach ($publica['destaques'] as $i => $d) {
            $publica['destaques'][$i]['preco'] = '';
        }
    }
    // Só item selecionado e ativo, na ordem; preço só com os dois
    // interruptores ligados (do item e o geral mostrar_precos).
    $itens = array_values(array_filter((array)($cfg['itens_site'] ?? []),
        static fn($i): bool => is_array($i) && !empty($i['ativo'])));
    usort($itens, static fn(array $a, array $b): int =>
        ((int)($a['ordem'] ?? 0)) <=> ((int)($b['ordem'] ?? 0)));
    $publica['itens_site'] = array_map(static function (array $i) use ($cfg): array {
        $mostra = !empty($cfg['mostrar_precos']) && !empty($i['mostrar_preco'])
            && (int)($i['preco_centavos'] ?? 0) > 0;
        return [
            'tipo' => (string)($i['tipo'] ?? 'produto'),
            'ref_id' => isset($i['ref_id']) ? (int)$i['ref_id'] : null,
            'titulo' => (string)($i['titulo'] ?? ''),
            'descricao' => (string)($i['descricao'] ?? ''),
            'imagem' => (string)($i['imagem'] ?? ''),
            'preco_centavos' => $mostra ? (int)$i['preco_centavos'] : 0,
            'preco_formatado' => $mostra ? formatBRL((int)$i['preco_centavos']) : '',
            'mostrar_preco' => $mostra,
            'ordem' => (int)($i['ordem'] ?? 0),
            'ativo' => true,
        ];
    }, $itens);
    $galeria = array_values(array_filter((array)($cfg['galeria'] ?? []),
        static fn($g): bool => is_array($g) && !empty($g['ativo'])
            && trim((string)($g['imagem'] ?? '')) !== ''));
    usort($galeria, static fn(array $a, array $b): int =>
        ((int)($a['ordem'] ?? 0)) <=> ((int)($b['ordem'] ?? 0)));
    $publica['galeria'] = array_map(static fn(array $g): array => [
        'imagem' => (string)$g['imagem'],
        'legenda' => (string)($g['legenda'] ?? ''),
        'destaque' => !empty($g['destaque']),
    ], $galeria);
    $publica['depoimentos'] = array_values(array_filter(
        (array)($cfg['depoimentos'] ?? []),
        static fn($d): bool => is_array($d)
            && trim((string)($d['nome'] ?? '')) !== ''
            && trim((string)($d['texto'] ?? '')) !== ''));
    $publica['layout'] = siteLayoutNormalizar($cfg['layout'] ?? []);
    // Calculado (não gravado): foto padrão do tipo p/ hero/galeria/
    // destaques/sobre quando não há foto própria. Standalone pode
    // trocar pela cópia local em site/img/ (mesmo arquivo).
    $publica['imagens_padrao'] = siteImagensPadrao(
        (string)($cfg['tipo_empresa'] ?? ''));
    $publica['aberto_agora'] = siteAbertoAgora($cfg);
    $publica['faq'] = array_values(array_filter(
        (array)($cfg['faq'] ?? []),
        static fn($f): bool => is_array($f)
            && trim((string)($f['pergunta'] ?? '')) !== ''
            && trim((string)($f['resposta'] ?? '')) !== ''));
    return $publica;
}

/**
 * Área do cliente do MapOS é o controller Mine: base +
 * /index.php/mine. A raiz da base sozinha cai no login de
 * usuários do sistema — nunca é o link certo p/ o cliente.
 */
function siteAreaClienteMine(string $baseUrl): string {
    $baseUrl = siteUrl($baseUrl, true);
    if ($baseUrl === '') return '';
    $partes = parse_url($baseUrl);
    if (!is_array($partes) || empty($partes['host'])) return $baseUrl;
    $path = rtrim((string)($partes['path'] ?? ''), '/');
    if (str_ends_with($path, '/index.php/mine')) {
        $mine = $path;
    } elseif (str_ends_with($path, '/index.php')) {
        $mine = $path . '/mine';
    } else {
        $mine = $path . '/index.php/mine';
    }
    $porta = isset($partes['port']) ? ':' . (int)$partes['port'] : '';
    return ($partes['scheme'] ?? 'https') . '://' . $partes['host']
        . $porta . $mine;
}

/** A URL é só a raiz conhecida da base (ou o index dela)? */
function siteUrlEhRaizDaBase(string $url, string $baseUrl): bool {
    $u = parse_url($url);
    $b = parse_url($baseUrl);
    if (!is_array($u) || !is_array($b) || empty($u['host']) || empty($b['host'])) {
        return false;
    }
    if (strtolower((string)$u['host']) !== strtolower((string)$b['host'])) {
        return false;
    }
    $pathU = rtrim((string)($u['path'] ?? ''), '/');
    $pathB = rtrim((string)($b['path'] ?? ''), '/');
    return $pathU === $pathB || $pathU === $pathB . '/index.php';
}

/**
 * Link efetivo da área do cliente: o configurado (respeitado,
 * exceto quando é só a raiz da base — aí corrige p/ /index.php/
 * mine) ou, vazio, o padrão base + /index.php/mine. Sem base
 * conhecida nem config: '' (botão some).
 */
function siteAreaClienteUrl(LocalDbAdapter $db, ?array $linha, array $cfg,
    int $installationId = 0): string {
    $instId = $linha ? (int)$linha['installation_id'] : $installationId;
    $baseUrl = '';
    if ($instId > 0) {
        try {
            $rows = frenteCDbAll($db,
                'SELECT url FROM ext_installations WHERE id = ? LIMIT 1',
                'i', [$instId]);
            $baseUrl = siteUrl($rows[0]['url'] ?? '', true);
        } catch (Throwable $e) {
            $baseUrl = '';
        }
    }
    $url = siteUrl($cfg['area_cliente_url'] ?? '', true);
    if ($url !== '') {
        return $baseUrl !== '' && siteUrlEhRaizDaBase($url, $baseUrl)
            ? siteAreaClienteMine($baseUrl) : $url;
    }
    return $baseUrl !== '' ? siteAreaClienteMine($baseUrl) : '';
}

/** JSON público (api/site.php?route=dados): config publicada + campanhas. */
function siteDadosPublicos(LocalDbAdapter $db, ?array $linha): ?array {
    if (!$linha || empty($linha['configurado']) || empty($linha['publicado'])) {
        return null;
    }
    $cfg = siteConfigDaLinha($linha);
    $instId = (int)$linha['installation_id'];
    if (!siteModuloAtivo($db, $instId)) return null;
    $publica = siteConfigPublica($cfg);
    // Preço/estoque vivos da base: item selecionado não fica com
    // preço velho; produto que sumiu da base sai do site.
    if (!empty($publica['itens_site'])) {
        $catalogo = siteCatalogoBase($db, $instId);
        $vivos = [];
        foreach (array_merge($catalogo['produtos'], $catalogo['servicos']) as $c) {
            $vivos[$c['tipo'] . ':' . $c['ref_id']] = $c;
        }
        if ($vivos !== []) {
            $itens = [];
            foreach ($publica['itens_site'] as $item) {
                $chave = ($item['tipo'] ?? 'produto') . ':' . ($item['ref_id'] ?? '');
                if (($item['ref_id'] ?? null) !== null && !isset($vivos[$chave])) {
                    continue;
                }
                if (isset($vivos[$chave])) {
                    $item['estoque'] = $vivos[$chave]['estoque'] ?? null;
                    if (!empty($item['mostrar_preco'])
                        && ($vivos[$chave]['preco_centavos'] ?? 0) > 0) {
                        $item['preco_centavos'] = $vivos[$chave]['preco_centavos'];
                        $item['preco_formatado'] = formatBRL($item['preco_centavos']);
                    }
                }
                $itens[] = $item;
            }
            $publica['itens_site'] = $itens;
        }
    }
    // Efetivo (configurado ou endereço da base) p/ botão do site
    // renderizado aqui e p/ site externo consumir igual.
    $publica['area_cliente_url'] = siteAreaClienteUrl($db, $linha, $cfg);
    return [
        'slug' => (string)$cfg['slug'],
        'config' => $publica,
        // Campanha do site é só a marcada na TV (destino_site);
        // a tela do Site não seleciona campanha.
        'campanhas' => siteCampanhasTv($db, $instId, true),
        'url_publica' => siteUrlPublica($cfg),
    ];
}


/* ================= Anexo do pedido do site =================
 * Arquivo que o visitante anexa (arte, foto do aparelho, PDF):
 * fica SÓ no Painel (storage/site-anexos/, nome aleatório, sem URL
 * pública) e só sai pela API de módulos p/ usuário logado da base
 * (Pedidos/Orçamentos/Site) ou p/ a OS, na conversão, via Painel.
 * Nunca vai direto do navegador do visitante p/ a base. */

function siteAnexoLimites(): array {
    return ['max_arquivos' => 3, 'max_bytes' => 10 * 1024 * 1024,
        'max_total_bytes' => 15 * 1024 * 1024,
        'extensoes' => ['jpg', 'jpeg', 'png', 'gif', 'webp', 'pdf']];
}

function siteAnexoDir(): string {
    $dir = dirname(__DIR__) . '/storage/site-anexos';
    if (!is_dir($dir)) @mkdir($dir, 0755, true);
    if (is_dir($dir) && !is_file($dir . '/index.php')) {
        @file_put_contents($dir . '/index.php',
            "<?php\nhttp_response_code(403);\nexit('403 Forbidden');\n");
    }
    if (is_dir($dir) && !is_file($dir . '/.htaccess')) {
        @file_put_contents($dir . '/.htaccess',
            "Require all denied\nDeny from all\n");
    }
    return $dir;
}

/** Nome original seguro p/ exibir/baixar (sem caminho, sem controle). */
function siteAnexoNomeSeguro(string $nome): string {
    $nome = basename(str_replace('\\', '/', trim($nome)));
    $nome = (string)preg_replace('/[\x00-\x1F\x7F]+/u', '', $nome);
    $nome = trim((string)preg_replace('/\s+/u', ' ', $nome));
    return mb_substr($nome !== '' ? $nome : 'anexo', 0, 190);
}

/**
 * Valida UM anexo pelo conteúdo (não confia na extensão nem no
 * mime que veio): imagem de verdade (finfo + getimagesize) ou PDF
 * (%PDF- + finfo). SVG/executável/zip = recusado. Retorna
 * ['nome','ext','mime','conteudo','hash','tamanho'] ou ['erro'].
 */
function siteAnexoValidarBinario(string $nome, string $conteudo): array {
    $limites = siteAnexoLimites();
    $nome = siteAnexoNomeSeguro($nome);
    $ext = strtolower(pathinfo($nome, PATHINFO_EXTENSION));
    if (!in_array($ext, $limites['extensoes'], true)) {
        return ['erro' => 'Anexo "' . $nome . '": formato não aceito. '
            . 'Envie imagem (JPG, PNG, GIF ou WEBP) ou PDF.'];
    }
    if ($conteudo === '') {
        return ['erro' => 'Anexo "' . $nome . '" veio vazio. Envie de novo.'];
    }
    if (strlen($conteudo) > $limites['max_bytes']) {
        return ['erro' => 'Anexo "' . $nome . '" acima de 10 MB. '
            . 'Reduza o arquivo e envie de novo.'];
    }
    $esperado = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg',
        'png' => 'image/png', 'gif' => 'image/gif',
        'webp' => 'image/webp', 'pdf' => 'application/pdf'][$ext];
    $mime = '';
    if (class_exists('finfo')) {
        $mime = (string)(new finfo(FILEINFO_MIME_TYPE))->buffer($conteudo);
    }
    if ($ext === 'pdf') {
        if (!str_starts_with(ltrim($conteudo), '%PDF-')
                || ($mime !== '' && $mime !== 'application/pdf')) {
            return ['erro' => 'Anexo "' . $nome . '" não é um PDF de verdade.'];
        }
        $mime = 'application/pdf';
    } else {
        $info = @getimagesizefromstring($conteudo);
        if ($info === false || ($mime !== '' && $mime !== $esperado)) {
            return ['erro' => 'Anexo "' . $nome . '" não é uma imagem '
                . strtoupper($ext) . ' de verdade.'];
        }
        $mime = $esperado;
    }
    return ['nome' => $nome, 'ext' => $ext === 'jpeg' ? 'jpg' : $ext,
        'mime' => $mime, 'conteudo' => $conteudo,
        'hash' => hash('sha256', $conteudo),
        'tamanho' => strlen($conteudo)];
}

/**
 * Valida a lista de anexos recebida ([['nome','conteudo'], ...]):
 * teto de arquivos/total e duplicado idêntico entra 1x.
 * Retorna ['anexos' => [...]] ou ['erro' => ...].
 */
function siteAnexosValidar(array $arquivos): array {
    $limites = siteAnexoLimites();
    $validos = []; $total = 0; $hashes = [];
    foreach ($arquivos as $arq) {
        if (!is_array($arq)) continue;
        $v = siteAnexoValidarBinario((string)($arq['nome'] ?? ''),
            (string)($arq['conteudo'] ?? ''));
        if (isset($v['erro'])) return $v;
        if (isset($hashes[$v['hash']])) continue;
        $hashes[$v['hash']] = true;
        $total += $v['tamanho'];
        if (count($validos) >= $limites['max_arquivos']) {
            return ['erro' => 'No máximo ' . $limites['max_arquivos']
                . ' arquivos por pedido. Tire algum e envie de novo.'];
        }
        if ($total > $limites['max_total_bytes']) {
            return ['erro' => 'Anexos somando mais de 15 MB. '
                . 'Reduza os arquivos e envie de novo.'];
        }
        $validos[] = $v;
    }
    return ['anexos' => $validos];
}

/** Anexos (só metadados) de um orçamento, p/ as telas logadas. */
function siteAnexosDoOrcamento(LocalDbAdapter $db, int $instId,
    int $orcamentoId): array {
    ensureSiteSchema($db);
    return array_map(static fn(array $r): array => [
        'id' => (int)$r['id'],
        'nome' => (string)($r['nome_original'] ?? ''),
        'mime' => (string)($r['mime'] ?? ''),
        'tamanho_bytes' => (int)($r['tamanho_bytes'] ?? 0),
        'eh_imagem' => str_starts_with((string)($r['mime'] ?? ''), 'image/'),
        'os_enviado' => !empty($r['os_enviado_em']),
        'created_at' => $r['created_at'] ?? null,
    ], frenteCDbAll($db,
        'SELECT * FROM ext_site_orcamento_anexos'
        . ' WHERE installation_id = ? AND orcamento_id = ? ORDER BY id',
        'ii', [$instId, $orcamentoId]));
}

/** Orçamento normalizado já com os anexos (metadados). */
function siteOrcamentoComAnexos(LocalDbAdapter $db, int $instId,
    array $row): array {
    $row['anexos'] = siteAnexosDoOrcamento($db, $instId, (int)$row['id']);
    return siteOrcamentoNormalizar($row);
}

/** Lista normalizada com anexos em 1 consulta (sem N+1). */
function siteOrcamentosComAnexos(LocalDbAdapter $db, int $instId,
    array $rows): array {
    if (!$rows) return [];
    ensureSiteSchema($db);
    $ids = array_map(static fn(array $r): int => (int)$r['id'], $rows);
    $marcas = implode(',', array_fill(0, count($ids), '?'));
    $anexos = frenteCDbAll($db,
        'SELECT * FROM ext_site_orcamento_anexos WHERE installation_id = ?'
        . " AND orcamento_id IN ({$marcas}) ORDER BY id",
        'i' . str_repeat('i', count($ids)), array_merge([$instId], $ids));
    $porOrc = [];
    foreach ($anexos as $a) {
        $porOrc[(int)$a['orcamento_id']][] = [
            'id' => (int)$a['id'],
            'nome' => (string)($a['nome_original'] ?? ''),
            'mime' => (string)($a['mime'] ?? ''),
            'tamanho_bytes' => (int)($a['tamanho_bytes'] ?? 0),
            'eh_imagem' => str_starts_with((string)($a['mime'] ?? ''), 'image/'),
            'os_enviado' => !empty($a['os_enviado_em']),
            'created_at' => $a['created_at'] ?? null,
        ];
    }
    return array_map(static function (array $r) use ($porOrc): array {
        $r['anexos'] = $porOrc[(int)$r['id']] ?? [];
        return siteOrcamentoNormalizar($r);
    }, $rows);
}

/** Linha + caminho do anexo (só da instalação dona). */
function siteAnexoLinha(LocalDbAdapter $db, int $instId, int $anexoId): ?array {
    ensureSiteSchema($db);
    $rows = frenteCDbAll($db,
        'SELECT * FROM ext_site_orcamento_anexos'
        . ' WHERE id = ? AND installation_id = ? LIMIT 1',
        'ii', [$anexoId, $instId]);
    if (!$rows) return null;
    $caminho = siteAnexoDir() . '/' . basename((string)$rows[0]['arquivo']);
    if (!is_file($caminho)) return null;
    $rows[0]['caminho'] = $caminho;
    return $rows[0];
}

/**
 * Manda p/ a OS (APIv2, via Painel) os anexos ainda não enviados.
 * Idempotente pelo os_enviado_em: repetir a conversão só tenta o
 * que faltou. Retorna avisos (vazio = tudo enviado/sem anexo).
 */
function siteAnexosEnviarParaOs(LocalDbAdapter $db, array $cfg,
    array $ctx, int $instId, int $orcamentoId, int $osId): array {
    $avisos = [];
    if (!function_exists('maposApiUploadAnexoOs')) return $avisos;
    ensureSiteSchema($db);
    $rows = frenteCDbAll($db,
        'SELECT * FROM ext_site_orcamento_anexos WHERE installation_id = ?'
        . ' AND orcamento_id = ? AND os_enviado_em IS NULL ORDER BY id',
        'ii', [$instId, $orcamentoId]);
    foreach ($rows as $a) {
        $caminho = siteAnexoDir() . '/' . basename((string)$a['arquivo']);
        if (!is_file($caminho)) {
            $avisos[] = 'Anexo "' . (string)$a['nome_original']
                . '" não foi encontrado no Painel; baixe na tela de Pedidos.';
            continue;
        }
        $r = maposApiUploadAnexoOs($db, $cfg, $ctx, $osId, $caminho,
            siteAnexoNomeSeguro((string)$a['nome_original']));
        if (!empty($r['ok'])) {
            frenteCDbExec($db,
                'UPDATE ext_site_orcamento_anexos'
                . ' SET os_enviado_em = CURRENT_TIMESTAMP WHERE id = ?',
                'i', [(int)$a['id']]);
        } else {
            $avisos[] = 'Anexo "' . (string)$a['nome_original']
                . '" ainda não foi p/ a OS (HTTP ' . (int)($r['status'] ?? 0)
                . '); converta de novo p/ retomar ou baixe na tela de Pedidos.';
        }
    }
    return $avisos;
}


/**
 * Arquivos de um upload multipart ($_FILES['anexo'] simples ou
 * anexo[] múltiplo) -> [['nome','conteudo']] ou ['erro'].
 * Só lê tmp de upload de verdade (is_uploaded_file).
 */
function siteAnexosDeUpload(array $files): array {
    $campo = $files['anexo'] ?? $files['anexos'] ?? $files['arquivo'] ?? null;
    if (!is_array($campo) || !isset($campo['name'])) return ['anexos' => []];
    $nomes = is_array($campo['name']) ? $campo['name'] : [$campo['name']];
    $tmps = is_array($campo['tmp_name'] ?? null) ? $campo['tmp_name']
        : [$campo['tmp_name'] ?? ''];
    $erros = is_array($campo['error'] ?? null) ? $campo['error']
        : [$campo['error'] ?? UPLOAD_ERR_NO_FILE];
    $saida = [];
    foreach ($nomes as $i => $nome) {
        $erro = (int)($erros[$i] ?? UPLOAD_ERR_NO_FILE);
        if ($erro === UPLOAD_ERR_NO_FILE || trim((string)$nome) === '') continue;
        if ($erro === UPLOAD_ERR_INI_SIZE || $erro === UPLOAD_ERR_FORM_SIZE) {
            return ['erro' => 'Anexo acima do tamanho aceito (10 MB por '
                . 'arquivo). Reduza e envie de novo.'];
        }
        if ($erro !== UPLOAD_ERR_OK) {
            return ['erro' => 'O anexo não subiu inteiro. Envie de novo.'];
        }
        $tmp = (string)($tmps[$i] ?? '');
        if ($tmp === '' || !is_uploaded_file($tmp)) {
            return ['erro' => 'O anexo não subiu inteiro. Envie de novo.'];
        }
        $conteudo = (string)@file_get_contents($tmp);
        $saida[] = ['nome' => (string)$nome, 'conteudo' => $conteudo];
    }
    return ['anexos' => $saida];
}

/**
 * Anexo(s) em base64 no JSON (site standalone): anexo{nome,base64}
 * ou anexos[{nome,base64}]. Retorna [['nome','conteudo']] ou ['erro'].
 */
function siteAnexosDeBase64(array $in): array {
    $lista = [];
    if (is_array($in['anexos'] ?? null)) $lista = $in['anexos'];
    elseif (is_array($in['anexo'] ?? null)) $lista = [$in['anexo']];
    elseif (trim((string)($in['anexo_base64'] ?? '')) !== '') {
        $lista = [['nome' => (string)($in['anexo_nome'] ?? 'anexo.jpg'),
            'base64' => (string)$in['anexo_base64']]];
    }
    $saida = [];
    foreach ($lista as $item) {
        if (!is_array($item)) continue;
        $b64 = trim((string)($item['base64'] ?? $item['conteudo_base64'] ?? ''));
        if ($b64 === '') continue;
        if (preg_match('#^data:[^;]+;base64,#', $b64)) {
            $b64 = (string)preg_replace('#^data:[^;]+;base64,#', '', $b64);
        }
        if (strlen($b64) > (int)((10 * 1024 * 1024 * 4 / 3) + 1024)) {
            return ['erro' => 'Anexo acima de 10 MB. Reduza e envie de novo.'];
        }
        $binario = base64_decode($b64, true);
        if ($binario === false || $binario === '') {
            return ['erro' => 'Anexo inválido. Envie o arquivo de novo.'];
        }
        $saida[] = ['nome' => (string)($item['nome'] ?? 'anexo.jpg'),
            'conteudo' => $binario];
    }
    return ['anexos' => $saida];
}

/**
 * Valida um pedido de orçamento do site/standalone.
 * Aceita os nomes do formulário do site (nome/telefone/servico/
 * mensagem) e os do standalone (contato = telefone ou e-mail,
 * assunto = serviço). Retorna dados normalizados ou ['erro'=>...].
 */
function siteOrcamentoValidar(array $in): array {
    $nome = siteTexto($in['nome'] ?? '', 120);
    $telefone = siteTexto($in['telefone'] ?? '', 32);
    $email = siteTexto($in['email'] ?? '', 180);
    $contato = siteTexto($in['contato'] ?? '', 180);
    if ($contato !== '') {
        if (str_contains($contato, '@')) {
            if ($email === '') $email = $contato;
        } elseif ($telefone === '') {
            $telefone = mb_substr($contato, 0, 32);
        }
    }
    $digitos = (string)preg_replace('/\D+/', '', $telefone);
    $servico = siteTexto($in['servico'] ?? $in['assunto'] ?? '', 120);
    $mensagem = siteTextoLongo($in['mensagem'] ?? '', 1000);
    if (mb_strlen($nome) < 2) return ['erro' => 'Informe seu nome.'];
    if ($telefone !== '' && (strlen($digitos) < 8 || strlen($digitos) > 15)) {
        return ['erro' => 'Informe um telefone/WhatsApp válido, com DDD.'];
    }
    if ($telefone === '' && $email === '') {
        return ['erro' => 'Informe um telefone/WhatsApp válido, com DDD.'];
    }
    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return ['erro' => 'E-mail inválido.'];
    }
    if ($mensagem === '' && $servico === '') {
        return ['erro' => 'Conta pra gente o que você precisa.'];
    }
    return ['nome' => $nome, 'telefone' => $telefone, 'digitos' => $digitos,
        'email' => $email, 'servico' => $servico, 'mensagem' => $mensagem];
}

/**
 * Grava orçamento com anti-flood: teto por telefone/hora, teto da
 * instalação/hora (site) e dedupe de envio idêntico em 10 min
 * (duplo clique/retry devolve o mesmo protocolo, sem duplicar).
 * Sem IP/UA gravados. Retorna ['id','duplicado'] ou ['erro'].
 */
function siteOrcamentoGravar(LocalDbAdapter $db, int $instId, array $dados,
    string $origem, string $criadoPor = '', int $limiteTelefone = 5,
    array $anexosValidados = []): array {
    ensureSiteSchema($db);
    $telHash = hash('sha256', 'pm-site-tel|' . $instId . '|'
        . ($dados['digitos'] !== '' ? $dados['digitos'] : strtolower($dados['email'])));
    // Anexo entra no hash: mesmo texto com arte diferente NÃO é
    // duplicado; reenvio idêntico (texto + arquivo) devolve o mesmo.
    $hashesAnexos = array_map(static fn(array $a): string =>
        (string)($a['hash'] ?? ''), $anexosValidados);
    sort($hashesAnexos);
    $conteudoHash = hash('sha256', implode('|', [$instId, $telHash,
        mb_strtolower($dados['nome']), mb_strtolower($dados['servico']),
        mb_strtolower($dados['mensagem']), implode(',', $hashesAnexos)]));
    $dezMin = date('Y-m-d H:i:s', time() - 600);
    $igual = frenteCDbOne($db,
        'SELECT id FROM ext_site_orcamentos WHERE installation_id = ?'
        . ' AND conteudo_hash = ? AND created_at >= ? ORDER BY id DESC LIMIT 1',
        'iss', [$instId, $conteudoHash, $dezMin]);
    if ($igual) return ['id' => (int)$igual['id'], 'duplicado' => true];
    $desde = date('Y-m-d H:i:s', time() - 3600);
    $recentes = frenteCDbOne($db,
        'SELECT COUNT(*) AS n FROM ext_site_orcamentos'
        . ' WHERE installation_id = ? AND telefone_hash = ? AND created_at >= ?',
        'iss', [$instId, $telHash, $desde]);
    if ((int)($recentes['n'] ?? 0) >= $limiteTelefone) {
        return ['erro' => 'Você já enviou alguns pedidos agora há pouco. '
            . 'Aguarda um pouco ou chama no WhatsApp.'];
    }
    if ($origem !== 'manual') {
        $totalHora = frenteCDbOne($db,
            'SELECT COUNT(*) AS n FROM ext_site_orcamentos'
            . ' WHERE installation_id = ? AND created_at >= ?',
            'is', [$instId, $desde]);
        if ((int)($totalHora['n'] ?? 0) >= 60) {
            return ['erro' => 'Muitos pedidos agora há pouco. '
                . 'Aguarda um pouco ou chama no WhatsApp.'];
        }
    }
    frenteCDbExec($db,
        'INSERT INTO ext_site_orcamentos (installation_id, nome, telefone,'
        . ' telefone_hash, email, servico, mensagem, origem, status,'
        . ' conteudo_hash, criado_por)'
        . " VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'novo', ?, ?)",
        'isssssssss',
        [$instId, $dados['nome'], $dados['telefone'], $telHash,
         $dados['email'], $dados['servico'], $dados['mensagem'], $origem,
         $conteudoHash, mb_substr($criadoPor, 0, 120)]);
    $row = frenteCDbOne($db,
        'SELECT MAX(id) AS id FROM ext_site_orcamentos WHERE installation_id = ?',
        'i', [$instId]);
    $orcId = (int)($row['id'] ?? 0);
    // Anexo guardado no Painel (nome aleatório, sem URL pública).
    // Falha ao guardar desfaz o pedido: nada de protocolo sem o
    // arquivo que a pessoa mandou.
    $gravados = [];
    foreach ($anexosValidados as $anexo) {
        $arquivo = 'anexo-' . $instId . '-' . bin2hex(random_bytes(16))
            . '.' . (string)$anexo['ext'];
        $caminho = siteAnexoDir() . '/' . $arquivo;
        $gravou = function_exists('safeWriteFile')
            ? safeWriteFile($caminho, (string)$anexo['conteudo'])
            : @file_put_contents($caminho, (string)$anexo['conteudo']) !== false;
        if (!$gravou) {
            foreach ($gravados as $g) @unlink($g);
            frenteCDbExec($db,
                'DELETE FROM ext_site_orcamento_anexos WHERE orcamento_id = ?',
                'i', [$orcId]);
            frenteCDbExec($db,
                'DELETE FROM ext_site_orcamentos WHERE id = ? AND installation_id = ?',
                'ii', [$orcId, $instId]);
            return ['erro' => 'Não deu para guardar o anexo agora. '
                . 'Tente de novo ou chama no WhatsApp.'];
        }
        $gravados[] = $caminho;
        frenteCDbExec($db,
            'INSERT INTO ext_site_orcamento_anexos (installation_id,'
            . ' orcamento_id, arquivo, nome_original, mime, tamanho_bytes, hash)'
            . ' VALUES (?, ?, ?, ?, ?, ?, ?)', 'iisssis',
            [$instId, $orcId, $arquivo, (string)$anexo['nome'],
             (string)$anexo['mime'], (int)$anexo['tamanho'],
             (string)$anexo['hash']]);
    }
    return ['id' => $orcId, 'duplicado' => false,
        'anexos' => count($anexosValidados)];
}

/**
 * Recebe orçamento do site público. Anti-spam: honeypot (website
 * preenchido = robô, responde ok sem gravar), validação, dedupe e
 * limites por telefone/instalação (hash, sem IP).
 * Retorna [http, payload].
 */
function siteOrcamentoReceber(LocalDbAdapter $db, ?array $linha,
    array $in, string $origem = 'site', array $arquivos = []): array {
    if (!$linha || empty($linha['configurado']) || empty($linha['publicado'])
        || !siteModuloAtivo($db, (int)$linha['installation_id'])) {
        return [404, ['code' => 'SITE_NAO_PUBLICADO',
            'message' => 'Site em preparação.']];
    }
    if (trim((string)($in['website'] ?? $in['website_hp'] ?? '')) !== '') {
        return [200, ['ok' => true, 'mensagem' => 'Recebido. Obrigado!']];
    }
    $dados = siteOrcamentoValidar($in);
    if (isset($dados['erro'])) {
        return [422, ['code' => 'VALIDATION', 'message' => $dados['erro']]];
    }
    $anexos = siteAnexosValidar($arquivos);
    if (isset($anexos['erro'])) {
        return [422, ['code' => 'ANEXO_INVALIDO', 'message' => $anexos['erro']]];
    }
    $origem = in_array($origem, ['site', 'api'], true) ? $origem : 'site';
    $gravado = siteOrcamentoGravar($db, (int)$linha['installation_id'],
        $dados, $origem, '', 5, $anexos['anexos']);
    if (isset($gravado['erro'])) {
        return [429, ['code' => 'RATE_LIMIT', 'message' => $gravado['erro']]];
    }
    return [$gravado['duplicado'] ? 200 : 201, ['ok' => true,
        'protocolo' => $gravado['id'],
        'duplicado' => $gravado['duplicado'],
        'anexos' => (int)($gravado['anexos'] ?? 0),
        'mensagem' => 'Recebido! A gente te chama no WhatsApp.']];
}

/** Ícone SVG inline (nome lucide/bootstrap) p/ serviços e botões. */
function siteIconeSvg(string $nome, int $tamanho = 26): string {
    $paths = [
        'smartphone' => '<rect x="7" y="2" width="10" height="20" rx="2"/><path d="M12 18h.01"/>',
        'battery-charging' => '<rect x="2" y="8" width="16" height="8" rx="2"/><path d="M22 11v2M11 7l-2 4h3l-2 4"/>',
        'plug-zap' => '<path d="M9 2v6M15 2v6M6 8h12v3a6 6 0 0 1-12 0V8zM12 17v5"/>',
        'cpu' => '<rect x="5" y="5" width="14" height="14" rx="2"/><rect x="9" y="9" width="6" height="6"/><path d="M9 2v3M15 2v3M9 19v3M15 19v3M2 9h3M2 15h3M19 9h3M19 15h3"/>',
        'camera' => '<path d="M4 8h3l2-3h6l2 3h3v11H4z"/><circle cx="12" cy="13" r="3.5"/>',
        'headphones' => '<path d="M4 15v-2a8 8 0 0 1 16 0v2"/><rect x="3" y="14" width="4" height="7" rx="1.5"/><rect x="17" y="14" width="4" height="7" rx="1.5"/>',
        'shopping-bag' => '<path d="M5 8h14l-1 13H6L5 8z"/><path d="M9 8V6a3 3 0 0 1 6 0v2"/>',
        'store' => '<path d="M4 10v11h16V10M3 6l1.5-3h15L21 6a3 3 0 0 1-6 0 3 3 0 0 1-6 0 3 3 0 0 1-6 0zM9 21v-6h6v6"/>',
        'truck' => '<path d="M2 6h12v11H2zM14 10h4l3 3v4h-7"/><circle cx="6" cy="19" r="1.8"/><circle cx="17" cy="19" r="1.8"/>',
        'credit-card' => '<rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20"/>',
        'package' => '<path d="M12 3l9 5v8l-9 5-9-5V8l9-5zM3 8l9 5 9-5M12 13v8"/>',
        'tag' => '<path d="M3 3h8l10 10-8 8L3 11V3z"/><circle cx="7.5" cy="7.5" r="1.2"/>',
        'users' => '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20a6.5 6.5 0 0 1 13 0M16 5a3.5 3.5 0 0 1 0 7M17.5 14a6.5 6.5 0 0 1 4 6"/>',
        'clipboard-check' => '<rect x="6" y="4" width="12" height="18" rx="2"/><path d="M9 4a3 3 0 0 1 6 0M9 14l2 2 4-4"/>',
        'map-pin' => '<path d="M12 21s-7-6-7-11a7 7 0 0 1 14 0c0 5-7 11-7 11z"/><circle cx="12" cy="10" r="2.6"/>',
        'shield-check' => '<path d="M12 3l8 3v6c0 5-3.5 8-8 9-4.5-1-8-4-8-9V6l8-3z"/><path d="M9 12l2 2 4-4"/>',
        'calendar-clock' => '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M3 10h18M8 3v4M16 3v4M12 13v3l2 1"/>',
        'clock' => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
        'phone' => '<path d="M5 4h4l2 5-2.5 1.5a12 12 0 0 0 5 5L15 13l5 2v4a2 2 0 0 1-2 2A17 17 0 0 1 3 6a2 2 0 0 1 2-2z"/>',
        'message-circle' => '<path d="M21 12a9 9 0 1 1-4-7.5L21 4l-1 4.5c.6 1 1 2.2 1 3.5z"/><path d="M8.5 12h.01M12 12h.01M15.5 12h.01"/>',
        'star' => '<path d="M12 3l2.7 5.6 6.1.8-4.5 4.2 1.1 6L12 16.7 6.6 19.6l1.1-6L3.2 9.4l6.1-.8L12 3z"/>',
        'wifi' => '<path d="M2 9a15 15 0 0 1 20 0M5.5 12.5a10 10 0 0 1 13 0M9 16a5 5 0 0 1 6 0M12 19.5h.01"/>',
        'wrench' => '<path d="M14.5 6.5a4.5 4.5 0 0 1 6-4l-3 3 1 3 3-1a4.5 4.5 0 0 1-6 4L7 20a2.1 2.1 0 0 1-3-3l8.5-8.5a4.5 4.5 0 0 1 2-2z"/>',
        'tools' => '<path d="M14.5 6.5a4.5 4.5 0 0 1 6-4l-3 3 1 3 3-1a4.5 4.5 0 0 1-6 4L7 20a2.1 2.1 0 0 1-3-3l8.5-8.5a4.5 4.5 0 0 1 2-2z"/>',
        'monitor' => '<rect x="3" y="4" width="18" height="12" rx="2"/><path d="M9 20h6M12 16v4"/>',
        'zap' => '<path d="M13 2L4 14h6l-1 8 9-12h-6l1-8z"/>',
        'heart' => '<path d="M12 20.5S4 15.5 4 9.8A4.6 4.6 0 0 1 12 6a4.6 4.6 0 0 1 8 3.8c0 5.7-8 10.7-8 10.7z"/>',
        'home' => '<path d="M3 11l9-8 9 8M5 9.5V21h14V9.5"/>',
        'briefcase' => '<rect x="3" y="8" width="18" height="12" rx="2"/><path d="M9 8V6a3 3 0 0 1 6 0v2M3 13h18"/>',
        'snowflake' => '<path d="M12 2v20M4 6l16 12M20 6L4 18M12 2l-2 3M12 2l2 3M12 22l-2-3M12 22l2-3"/>',
        'fan' => '<circle cx="12" cy="12" r="2"/><path d="M12 10c0-4 2-7 6-7 0 4-2 7-6 7zM14 12c4 0 7 2 7 6-4 0-7-2-7-6zM12 14c0 4-2 7-6 7 0-4 2-7 6-7zM10 12c-4 0-7-2-7-6 4 0 7 2 7 6z"/>',
        'thermometer' => '<path d="M10 4a2 2 0 0 1 4 0v9.3a4.5 4.5 0 1 1-4 0V4z"/><circle cx="12" cy="18" r="1.6"/>',
        'gauge' => '<path d="M4 15a8 8 0 1 1 16 0"/><path d="M12 15l4-5"/><path d="M2 19h20"/>',
        'car' => '<path d="M4 16l1.5-6A2 2 0 0 1 7.4 8.5h9.2A2 2 0 0 1 18.5 10L20 16M4 16h16M4 16v3M20 16v3"/><circle cx="7.5" cy="16" r="1.6"/><circle cx="16.5" cy="16" r="1.6"/>',
        'disc' => '<circle cx="12" cy="12" r="9"/><circle cx="12" cy="12" r="3"/><path d="M12 3v3M12 18v3M3 12h3M18 12h3"/>',
        'settings' => '<circle cx="12" cy="12" r="3.2"/><path d="M12 2.5v3M12 18.5v3M2.5 12h3M18.5 12h3M5 5l2.1 2.1M16.9 16.9L19 19M19 5l-2.1 2.1M7.1 16.9L5 19"/>',
        'droplet' => '<path d="M12 3s6 7 6 11a6 6 0 0 1-12 0c0-4 6-11 6-11z"/>',
        'scissors' => '<circle cx="6" cy="7" r="2.6"/><circle cx="6" cy="17" r="2.6"/><path d="M8.2 8.8L20 19M8.2 15.2L20 5"/>',
        'ruler' => '<path d="M3 17L17 3l4 4L7 21l-4-4z"/><path d="M8 16l1.5 1.5M11 13l1.5 1.5M14 10l1.5 1.5"/>',
        'palette' => '<path d="M12 3a9 9 0 1 0 0 18c1.4 0 2-1 1.6-2.1-.3-1 .5-1.9 1.6-1.9H17a4 4 0 0 0 4-4c0-5-4-9-9-10z"/><circle cx="7.5" cy="10" r="1.1"/><circle cx="11" cy="6.8" r="1.1"/><circle cx="15.5" cy="8.5" r="1.1"/>',
        'shirt' => '<path d="M8 4L3 8l2.5 3L8 9.5V20h8V9.5L18.5 11 21 8l-5-4a4 4 0 0 1-8 0z"/>',
        'check' => '<path d="M4 12.5l5 5L20 6.5"/>',
    ];
    $nome = preg_replace('/[^a-z0-9-]/', '', strtolower($nome));
    $path = $paths[$nome] ?? $paths['check'];
    return '<svg width="' . $tamanho . '" height="' . $tamanho . '" viewBox="0 0 24 24"'
        . ' fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"'
        . ' stroke-linejoin="round" aria-hidden="true">' . $path . '</svg>';
}

function siteWhatsLink(string $numero, string $texto = ''): string {
    $digitos = preg_replace('/\D+/', '', $numero);
    if (strlen((string)$digitos) < 8) return '';
    if (strlen((string)$digitos) <= 11) $digitos = '55' . $digitos;
    return 'https://wa.me/' . $digitos
        . ($texto !== '' ? '?text=' . rawurlencode($texto) : '');
}

/** Página curta p/ site não configurado/não publicado/desconhecido. */
function siteRenderPreparacao(string $nome = ''): string {
    $titulo = $nome !== '' ? h($nome) : 'Site em preparação';
    return '<!doctype html><html lang="pt-BR"><head><meta charset="utf-8">'
        . '<meta name="viewport" content="width=device-width,initial-scale=1">'
        . '<meta name="robots" content="noindex">'
        . '<title>' . $titulo . '</title>'
        . '<style>body{margin:0;font-family:system-ui,-apple-system,sans-serif;'
        . 'background:#0b2a5b;color:#fff;min-height:100vh;display:flex;'
        . 'align-items:center;justify-content:center;padding:24px;box-sizing:border-box}'
        . '.box{text-align:center;max-width:480px}h1{font-size:28px;margin:0 0 10px}'
        . 'p{opacity:.85;line-height:1.5}.rodape{margin-top:28px;font-size:12px;opacity:.6}</style>'
        . '</head><body><div class="box"><h1>' . $titulo . '</h1>'
        . '<p>Estamos preparando nosso site. Volte daqui a pouco!</p>'
        . '<div class="rodape">Painel Master v' . h(PAINEL_MASTER_VERSION) . '</div>'
        . '</div></body></html>';
}

/**
 * Link da política de privacidade do site: o endereço que a loja
 * configurou (privacidade_url), ou a página padrão do Painel
 * (site.php?privacidade=1), p/ o rodapé nunca ficar sem política.
 */
function sitePrivacidadeUrl(array $cfg): string {
    $propria = trim((string)($cfg['privacidade_url'] ?? ''));
    if ($propria !== '') return $propria;
    $slug = (string)($cfg['slug'] ?? '');
    return 'site.php?privacidade=1'
        . ($slug !== '' ? '&s=' . rawurlencode($slug) : '');
}

/**
 * Página pública da política de privacidade (site.php?privacidade=1).
 * Texto padrão do Painel Master (docs/POLITICA-DE-PRIVACIDADE.md),
 * com nome e contato da loja. Linguagem direta p/ o visitante.
 */
function siteRenderPrivacidade(array $dados): string {
    $cfg = $dados['config'];
    $nome = trim((string)($cfg['nome_empresa'] ?? '')) ?: 'nossa loja';
    $contato = array_filter([
        trim((string)($cfg['whatsapp'] ?? '')) !== ''
            ? 'WhatsApp: ' . trim((string)$cfg['whatsapp']) : '',
        trim((string)($cfg['telefone'] ?? '')) !== ''
            ? 'Telefone: ' . trim((string)$cfg['telefone']) : '',
        trim((string)($cfg['email'] ?? '')) !== ''
            ? 'E-mail: ' . trim((string)$cfg['email']) : '',
        trim(implode(', ', array_filter([
            (string)($cfg['endereco'] ?? ''),
            trim((string)($cfg['cidade'] ?? '')
                . ((string)($cfg['uf'] ?? '') !== ''
                    ? '/' . (string)$cfg['uf'] : '')),
        ]))),
    ]);
    $secoes = [
        ['Quem cuida dos seus dados',
            'Quem manda nos dados é ' . $nome . '. As informações ficam no '
            . 'sistema da loja (Painel Master, no servidor dela), não num '
            . 'servidor do desenvolvedor do programa. Seus dados não são '
            . 'vendidos para ninguém.'],
        ['Visita ao site',
            'Contamos visitas de forma agrupada por dia, com um cookie simples '
            . 'para não contar a mesma visita várias vezes no mesmo dia. Não '
            . 'gravamos seu IP, não identificamos você e não usamos rastreador '
            . 'de publicidade.'],
        ['Pedido de orçamento',
            'Fica guardado o que você digitou no formulário (nome, '
            . 'telefone/WhatsApp, e-mail, o que procura, a mensagem e o '
            . 'arquivo que você anexar, se anexar), para a '
            . 'loja te responder. O anexo fica guardado no sistema da loja, '
            . 'sem link público. Um código embaralhado do telefone é usado só '
            . 'para barrar spam e pedidos repetidos.'],
        ['Compra, serviço e entrega',
            'Para vender, prestar o serviço e entregar, a loja guarda seu '
            . 'cadastro (nome, telefone, endereço e documentos da compra), o '
            . 'histórico de pedidos/ordens de serviço e os pagamentos. O '
            . 'entregador vê, durante a corrida, só o necessário para entregar: '
            . 'nome, endereço, telefone, itens e valor a cobrar.'],
        ['Acompanhar a entrega (rastreio)',
            'O link de rastreio que a loja envia mostra o andamento e, quando o '
            . 'entregador está a caminho com a sua entrega como próxima da fila, '
            . 'uma posição aproximada dele no mapa. A localização do entregador '
            . 'só é enviada enquanto ele está online trabalhando; offline, nada '
            . 'é enviado. Na página de rastreio não aparecem endereço, valor, '
            . 'telefone nem código de confirmação. O link tem um código '
            . 'secreto: quem tiver o link vê o andamento, então não repasse '
            . 'para estranhos.'],
        ['Mensagens',
            'Avisos da entrega (saiu para entrega, código de confirmação, '
            . 'próxima da fila, entregue) podem chegar por WhatsApp, no número '
            . 'que você passou para a loja. Conversas pelo sistema da loja '
            . 'ficam registradas nela.'],
        ['Pagamentos e Pix',
            'Pagamento em Pix usa a chave/QR da loja; cartão é na maquininha '
            . 'ou no link da empresa de pagamento que a loja contratou. A loja '
            . 'não guarda número completo de cartão nem senha de banco. Fica '
            . 'registrado o que foi pago, a forma e a data, para fechar a conta.'],
        ['Mapa e outros serviços',
            'Para achar o endereço de uma entrega no mapa, o sistema pode '
            . 'consultar o serviço público de mapas OpenStreetMap com esse '
            . 'endereço. Nenhum dado seu de cadastro vai nessa consulta.'],
        ['Por quanto tempo fica guardado',
            'Posições do entregador são apagadas automaticamente depois do '
            . 'prazo configurado pela loja (o padrão é 30 dias). Cadastro, '
            . 'compras, entregas e pagamentos ficam pelo tempo necessário para '
            . 'atender você, comprovar a entrega e cumprir obrigações fiscais.'],
        ['Seus direitos e contato',
            'Pela LGPD, você pode pedir à loja: saber quais dados seus ela '
            . 'tem e pedir cópia, corrigir dado errado, apagar o que não é '
            . 'mais necessário e saber com quem foi compartilhado. Se não '
            . 'resolver com a loja, dá para reclamar na ANPD. A loja pode '
            . 'confirmar sua identidade antes de entregar ou apagar dados — é '
            . 'para não passar seu cadastro para outra pessoa.'
            . ($contato !== [] ? ' Fale com a gente: '
                . implode(' · ', $contato) . '.' : '')],
        ['Mudanças nesta política',
            'Se algo mudar de verdade (um dado novo coletado, um uso novo), '
            . 'esta página é atualizada e a data no topo muda.'],
    ];
    $corpo = '';
    foreach ($secoes as [$titulo, $texto]) {
        $corpo .= '<h2>' . h($titulo) . '</h2><p>' . h($texto) . '</p>';
    }
    $slug = (string)($cfg['slug'] ?? '');
    $voltar = 'site.php' . ($slug !== '' ? '?s=' . rawurlencode($slug) : '');
    return '<!doctype html><html lang="pt-BR"><head><meta charset="utf-8">'
        . '<meta name="viewport" content="width=device-width,initial-scale=1">'
        . '<title>Política de privacidade — ' . h($nome) . '</title>'
        . '<style>body{margin:0;font-family:system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;'
        . 'background:#f6f7f9;color:#1c2430;line-height:1.6}'
        . 'main{max-width:760px;margin:0 auto;padding:28px 18px 48px}'
        . 'h1{font-size:28px;margin:0 0 4px}h2{font-size:19px;margin:26px 0 6px}'
        . 'p{margin:0}.data{opacity:.65;margin-bottom:8px}'
        . '.voltar{display:inline-block;margin-bottom:18px;font-weight:700}'
        . '.rodape{margin-top:36px;font-size:12px;opacity:.6}</style>'
        . '</head><body><main>'
        . '<a class="voltar" href="' . h($voltar) . '">← Voltar para o site</a>'
        . '<h1>Política de privacidade</h1>'
        . '<p class="data">' . h($nome) . ' · atualizado em 13/12/2026</p>'
        . $corpo
        . '<div class="rodape">Site via Painel Master v'
        . h(PAINEL_MASTER_VERSION) . '</div>'
        . '</main></body></html>';
}

/**
 * HTML completo do site público (sem login, sem dado interno).
 * $dados = siteDadosPublicos(); $aviso = 'ok'|'erro'|'' do orçamento.
 * Ordem/visibilidade/título/fundo das seções vêm do layout editado
 * no módulo (arrastar e soltar); sem foto própria, hero/galeria/
 * destaques/sobre usam as imagens padrão do tipo, uma por seção
 * (arte
 * do tema só sem tipo) e seção sem conteúdo some.
 */
function siteRenderPublico(array $dados, string $aviso = ''): string {
    $cfg = $dados['config'];
    $campanhas = $dados['campanhas'] ?? [];
    $nome = (string)$cfg['nome_empresa'];
    $tituloSeo = trim((string)$cfg['seo_titulo']) ?: ($nome
        . ((string)$cfg['slogan'] !== '' ? ' — ' . $cfg['slogan'] : ''));
    $descSeo = trim((string)$cfg['seo_descricao'])
        ?: mb_substr(trim((string)$cfg['sobre']), 0, 300)
        ?: (string)$cfg['slogan'];
    $galeria = array_values((array)($cfg['galeria'] ?? []));
    $padrao = is_array($cfg['imagens_padrao'] ?? null)
        ? $cfg['imagens_padrao']
        : siteImagensPadrao((string)($cfg['tipo_empresa'] ?? ''));
    $padraoHero = trim((string)($padrao['hero'] ?? ''));
    $padraoSobre = trim((string)($padrao['sobre'] ?? ''));
    $padraoDestaques = array_values(array_filter(
        (array)($padrao['destaques'] ?? []),
        static fn($u): bool => is_string($u) && trim($u) !== ''));
    $capa = '';
    foreach ($galeria as $g) {
        if (!empty($g['destaque'])) { $capa = (string)$g['imagem']; break; }
    }
    if ($capa === '' && $galeria) $capa = (string)$galeria[0]['imagem'];
    $heroImagem = trim((string)($cfg['hero_imagem_url'] ?? '')) ?: $capa;
    if ($heroImagem === '' && !empty($cfg['carrossel'][0]['imagem'])) {
        $heroImagem = (string)$cfg['carrossel'][0]['imagem'];
    }
    if ($heroImagem === '' && !empty($cfg['destaques'][0]['imagem'])) {
        $heroImagem = (string)$cfg['destaques'][0]['imagem'];
    }
    // Sem foto própria nenhuma: imagem padrão do tipo de empresa.
    $heroPadrao = $heroImagem === '' && $padraoHero !== '';
    if ($heroPadrao) $heroImagem = $padraoHero;
    // Galeria padrão (recortes) só quando não há galeria própria.
    $galeriaExibida = $galeria !== [] ? $galeria
        : array_values((array)($padrao['galeria'] ?? []));
    $ogImagem = $heroImagem !== '' ? $heroImagem : (string)$cfg['logo_url'];
    $whats = siteWhatsLink((string)($cfg['whatsapp'] ?: $cfg['telefone']),
        'Olá! Vim pelo site e queria um orçamento.');
    $areaCliente = siteUrl($cfg['area_cliente_url'] ?? '', true);
    $enderecoCompleto = trim(implode(', ', array_filter([
        (string)$cfg['endereco'],
        trim((string)$cfg['cidade']
            . ((string)$cfg['uf'] !== '' ? '/' . $cfg['uf'] : '')),
    ])));
    $mapaQuery = trim((string)$cfg['mapa_endereco']) ?: $enderecoCompleto;
    $slides = array_values(array_filter((array)$cfg['carrossel'],
        static fn($s): bool => is_array($s)
            && trim((string)($s['imagem'] ?? '')) !== ''));
    if (!$slides && $galeria) {
        foreach (array_slice($galeria, 0, 5) as $g) {
            $slides[] = ['titulo' => (string)($g['legenda'] ?? ''),
                'texto' => '', 'imagem' => (string)$g['imagem'], 'link' => ''];
        }
    }
    $precoDestaque = trim((string)($cfg['hero_preco_texto'] ?? ''));
    if ($precoDestaque === '' && !empty($cfg['mostrar_precos'])) {
        foreach ($cfg['destaques'] as $d) {
            if (trim((string)$d['preco']) !== '') { $precoDestaque = (string)$d['preco']; break; }
        }
    }
    $iconeTipo = [
        'assistencia_celulares' => 'smartphone',
        'tecnico_refrigeracao' => 'snowflake',
        'mecanico' => 'wrench',
        'atelie_costura_personalizacao' => 'scissors',
    ][(string)($cfg['tipo_empresa'] ?? '')] ?? 'store';
    $layout = siteLayoutNormalizar($cfg['layout'] ?? []);
    $temConteudo = [
        'hero' => true,
        'carrossel' => (bool)$slides,
        'servicos' => (bool)$cfg['servicos'],
        'destaques' => (bool)$cfg['destaques'],
        'itens' => !empty($cfg['itens_site']),
        'galeria' => (bool)$galeriaExibida,
        'campanhas' => (bool)$campanhas,
        'depoimentos' => !empty($cfg['depoimentos']),
        'sobre' => trim((string)$cfg['sobre']) !== '',
        'faq' => !empty($cfg['faq']),
        'orcamento' => true,
        'mapa' => $mapaQuery !== '',
        'contato' => true,
    ];
    $menuRotulo = ['servicos' => 'Serviços', 'destaques' => 'Destaques', 'faq' => 'Perguntas',
        'itens' => 'Produtos', 'galeria' => 'Galeria',
        'campanhas' => 'Promoções', 'depoimentos' => 'Depoimentos',
        'sobre' => 'Sobre', 'orcamento' => 'Orçamento', 'contato' => 'Contato'];
    $iconeServico = static function (string $icone): string {
        $icone = trim($icone);
        // Serviços salvos pela tela antiga com emoji viram ícone.
        $icone = [
            '📱' => 'smartphone', '🔋' => 'battery-charging',
            '🛠' => 'wrench', '🛠️' => 'wrench', '🎧' => 'headphones',
            '❄️' => 'snowflake', '❄' => 'snowflake', '🧊' => 'snowflake',
            '🏭' => 'store', '🛵' => 'truck', '🔍' => 'gauge',
            '🛞' => 'disc', '⚙️' => 'settings', '⚙' => 'settings',
            '🛢' => 'droplet', '🛢️' => 'droplet', '🧵' => 'scissors',
            '👗' => 'shirt', '🎨' => 'palette', '👕' => 'shirt',
            '📷' => 'camera', '🔌' => 'plug-zap', '⭐' => 'star',
            '★' => 'star', '✓' => 'check', '✔' => 'check',
        ][$icone] ?? $icone;
        if ($icone !== '' && preg_match('/^[a-z0-9-]+$/', $icone)) {
            return siteIconeSvg($icone, 30);
        }
        return '<span class="emoji">' . h($icone !== '' ? $icone : '✓') . '</span>';
    };

    ob_start();
    ?><!doctype html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= h($tituloSeo) ?></title>
<meta name="description" content="<?= h($descSeo) ?>">
<meta property="og:type" content="website">
<meta property="og:title" content="<?= h($tituloSeo) ?>">
<meta property="og:description" content="<?= h($descSeo) ?>">
<?php if ($ogImagem !== ''): ?><meta property="og:image" content="<?= h($ogImagem) ?>">
<meta name="twitter:card" content="summary_large_image">
<meta name="twitter:image" content="<?= h($ogImagem) ?>"><?php endif; ?>
<meta property="og:locale" content="pt_BR">
<?php if (!empty($dados['url_publica'])): ?><link rel="canonical" href="<?= h($dados['url_publica']) ?>"><?php endif; ?>
<?php if ((string)$cfg['logo_url'] !== ''): ?><link rel="icon" href="<?= h($cfg['logo_url']) ?>"><?php endif; ?>
<style>
:root{--primaria:<?= h($cfg['cor_primaria']) ?>;--destaque:<?= h($cfg['cor_destaque']) ?>;--fundo:<?= h($cfg['cor_fundo']) ?>;--texto:<?= h($cfg['cor_texto']) ?>;--primaria-escura:color-mix(in srgb,var(--primaria) 62%,#000);--primaria-clara:color-mix(in srgb,var(--primaria) 12%,#fff)}
*{box-sizing:border-box}html{scroll-behavior:smooth}
body{margin:0;font-family:system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;background:var(--fundo);color:var(--texto);line-height:1.55}
a{color:inherit}img{max-width:100%}
.wrap{max-width:1160px;margin:0 auto;padding:0 18px}
.barra-info{background:var(--primaria-escura);color:#fff;font-size:13px}
.barra-info .wrap{display:flex;gap:18px;flex-wrap:wrap;padding-top:7px;padding-bottom:7px}
.barra-info span{display:inline-flex;gap:6px;align-items:center;opacity:.94}
.topo{position:sticky;top:0;z-index:40;background:color-mix(in srgb,var(--primaria) 94%,transparent);backdrop-filter:blur(8px);color:#fff;box-shadow:0 4px 22px rgba(0,0,0,.22);border-bottom:3px solid var(--destaque)}
.topo .wrap{display:flex;align-items:center;gap:16px;padding-top:11px;padding-bottom:11px}
.marca{display:flex;align-items:center;gap:11px;font-weight:800;font-size:20px;text-decoration:none;margin-right:auto;min-width:0}
.marca img{height:46px;width:auto;max-width:160px;object-fit:contain;background:#fff;border-radius:10px;padding:3px}
.marca small{display:block;font-size:12px;font-weight:600;opacity:.82;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.menu{display:flex;gap:4px;overflow-x:auto;scrollbar-width:none}
.menu::-webkit-scrollbar{display:none}
.menu a{text-decoration:none;font-weight:600;font-size:14.5px;padding:8px 11px;border-radius:999px;white-space:nowrap;opacity:.94}
.menu a:hover{opacity:1;background:rgba(255,255,255,.14);color:var(--destaque)}
.btn{display:inline-flex;align-items:center;justify-content:center;gap:8px;background:linear-gradient(180deg,color-mix(in srgb,var(--destaque) 88%,#fff),var(--destaque));color:#171106;font-weight:800;text-decoration:none;padding:13px 24px;border-radius:999px;border:0;cursor:pointer;font-size:15.5px;box-shadow:0 8px 20px rgba(0,0,0,.2)}
.btn:hover{filter:brightness(1.06)}
.btn-claro{background:#fff;color:var(--primaria);box-shadow:0 8px 20px rgba(0,0,0,.16)}
.btn-zap{background:linear-gradient(180deg,#2fe07a,#1eb85c);color:#fff}
.btn-area{background:#fff;color:var(--primaria);border:2px solid var(--destaque);padding:10px 18px;white-space:nowrap}
.btn-area:hover{background:var(--destaque);color:#171106}
/* Hero no padrão do exemplo: azul escuro, dourado, produto à direita */
.hero{position:relative;color:#fff;background:radial-gradient(900px 480px at 85% -10%,color-mix(in srgb,var(--destaque) 34%,transparent),transparent 60%),radial-gradient(700px 500px at -10% 110%,color-mix(in srgb,var(--primaria) 55%,#3b82f6),transparent 60%),linear-gradient(135deg,var(--primaria),var(--primaria-escura));overflow:hidden}
.hero::after{content:"";position:absolute;inset:auto -120px -190px auto;width:460px;height:460px;border-radius:50%;border:64px solid rgba(255,255,255,.05)}
.hero .wrap{position:relative;z-index:1;display:grid;grid-template-columns:1.05fr .95fr;gap:42px;align-items:center;padding-top:72px;padding-bottom:84px}
.selo{display:inline-flex;gap:7px;align-items:center;background:rgba(255,255,255,.13);border:1px solid color-mix(in srgb,var(--destaque) 65%,transparent);color:#fff;border-radius:999px;padding:6px 14px;font-size:13px;font-weight:700;margin:0 0 18px}
.selo b{color:var(--destaque)}
.hero h1{font-size:clamp(38px,5.8vw,64px);font-weight:900;line-height:1.05;margin:0 0 18px;letter-spacing:-.8px}
.hero h1 .ouro{color:var(--destaque)}
.hero .lead{font-size:clamp(16px,2.3vw,20px);opacity:.93;max-width:560px;margin:0 0 26px}
.hero .acoes{display:flex;gap:12px;flex-wrap:wrap;align-items:center}
.hero .garantias{display:flex;gap:20px;flex-wrap:wrap;margin:30px 0 0;padding:0;list-style:none;font-size:14px;font-weight:600}
.hero .garantias li{display:flex;gap:8px;align-items:center}
.hero .garantias svg{color:var(--destaque)}
.hero-visual{position:relative}
.hero-foto{width:100%;height:min(520px,66vw);object-fit:cover;border-radius:26px;display:block;box-shadow:0 30px 60px rgba(0,0,0,.42);border:2px solid color-mix(in srgb,var(--destaque) 55%,transparent)}
.hero-arte{height:min(480px,62vw);border-radius:26px;background:linear-gradient(150deg,color-mix(in srgb,var(--primaria) 55%,#fff),var(--primaria) 55%,var(--primaria-escura));border:1px solid rgba(255,255,255,.28);box-shadow:0 30px 60px rgba(0,0,0,.42);display:flex;align-items:center;justify-content:center;position:relative;overflow:hidden}
.hero-arte::before{content:"";position:absolute;width:340px;height:340px;border-radius:50%;background:radial-gradient(circle,color-mix(in srgb,var(--destaque) 55%,transparent),transparent 68%)}
.hero-arte .icone-grande{position:relative;color:#fff;filter:drop-shadow(0 18px 28px rgba(0,0,0,.4))}
.hero-arte .icone-grande svg{width:min(210px,42vw);height:auto}
.flutuante{position:absolute;background:#fff;color:#17233a;border-radius:16px;padding:12px 16px;box-shadow:0 18px 38px rgba(0,0,0,.3);font-size:13.5px;font-weight:700;display:flex;gap:10px;align-items:center;z-index:2;text-decoration:none}
a.flutuante:hover{filter:brightness(1.03)}
.flutuante small{display:block;font-weight:600;color:#5b6b82}
.flutuante .preco{font-size:21px;font-weight:900;color:var(--primaria)}
.flutuante.preco-card{left:-14px;bottom:26px}
.flutuante.selo-card{right:-8px;top:22px}
.flutuante svg{color:var(--destaque);flex:none}
.area-card{margin:-34px auto 0;position:relative;z-index:5;max-width:1160px;padding:0 18px}
.area-card .in{background:linear-gradient(90deg,#fff,color-mix(in srgb,var(--destaque) 16%,#fff));color:#17233a;border:2px solid var(--destaque);border-radius:20px;padding:20px 24px;display:flex;gap:18px;align-items:center;flex-wrap:wrap;box-shadow:0 20px 44px rgba(10,25,55,.18)}
.area-card .icone{width:54px;height:54px;border-radius:16px;background:var(--primaria);color:var(--destaque);display:flex;align-items:center;justify-content:center;flex:none}
.area-card h2{margin:0;font-size:21px;color:var(--primaria)}
.area-card p{margin:2px 0 0;color:#4c5d75}
.area-card .btn{margin-left:auto;font-size:16px;padding:14px 28px}
section.bloco{padding:64px 0}
section.bloco.fundo-claro{background:#fff;color:#1c2733}
section.bloco.fundo-escuro{background:linear-gradient(135deg,var(--primaria),var(--primaria-escura));color:#fff}
section.bloco.fundo-destaque{background:color-mix(in srgb,var(--destaque) 14%,#fff);color:#1c2733}
.eyebrow{text-transform:uppercase;letter-spacing:2px;font-size:12px;font-weight:800;color:var(--destaque);margin:0 0 8px}
section.bloco h2.titulo{font-size:clamp(27px,4vw,38px);line-height:1.15;margin:0 0 10px;color:var(--primaria);letter-spacing:-.4px}
section.bloco.fundo-escuro h2.titulo{color:#fff}
.sub{opacity:.8;margin:0 0 32px;max-width:660px;font-size:16.5px}
.grade{display:grid;grid-template-columns:repeat(auto-fit,minmax(250px,1fr));gap:18px}
.card{background:#fff;color:#1c2733;border-radius:20px;padding:24px;box-shadow:0 6px 24px rgba(15,30,60,.09);border:1px solid rgba(15,30,60,.06);position:relative;overflow:hidden}
.card::before{content:"";position:absolute;inset:0 auto 0 0;width:5px;background:linear-gradient(var(--destaque),color-mix(in srgb,var(--destaque) 45%,var(--primaria)))}
.card .icone{width:56px;height:56px;border-radius:16px;background:var(--primaria-clara);color:var(--primaria);display:flex;align-items:center;justify-content:center;margin-bottom:14px}
.card .icone .emoji{font-size:28px;line-height:1}
.card h3{margin:0 0 8px;font-size:18.5px}
.card p{margin:0;opacity:.82}
.card img.foto{width:calc(100% + 48px);margin:-24px -24px 16px;height:190px;object-fit:cover;display:block}
.card .preco{font-size:24px;font-weight:900;color:var(--primaria);margin-top:12px}
.card .acao{margin-top:14px}
.carrossel{display:flex;gap:16px;overflow-x:auto;scroll-snap-type:x mandatory;padding:4px 2px 12px;scrollbar-width:none}
.carrossel::-webkit-scrollbar{display:none}
.slide{scroll-snap-align:start;flex:0 0 min(560px,88vw);border-radius:22px;overflow:hidden;position:relative;color:#fff;text-decoration:none;box-shadow:0 16px 36px rgba(10,25,55,.24);display:block}
.slide img{width:100%;height:min(340px,56vw);object-fit:cover;display:block}
.slide .txt{position:absolute;inset:auto 0 0;padding:44px 22px 18px;background:linear-gradient(transparent,rgba(0,0,0,.78))}
.slide h3{margin:0 0 4px;font-size:22px}.slide p{margin:0;opacity:.92}
.galeria{columns:3 240px;column-gap:16px}
.galeria figure{margin:0 0 16px;break-inside:avoid;border-radius:18px;overflow:hidden;position:relative;cursor:zoom-in;box-shadow:0 10px 28px rgba(10,25,55,.16);background:#dbe4f0}
.galeria img{width:100%;display:block;transition:transform .35s ease}
.galeria figure:hover img{transform:scale(1.045)}
.galeria figure.foto-padrao-fig img{width:100%;height:100%;object-fit:cover}
.card img.foto-padrao{object-fit:cover}
.galeria figcaption{position:absolute;inset:auto 0 0;padding:30px 14px 10px;color:#fff;font-weight:700;font-size:14px;background:linear-gradient(transparent,rgba(0,0,0,.72))}
.galeria .capa-selo{position:absolute;top:10px;left:10px;background:var(--destaque);color:#171106;font-size:11.5px;font-weight:900;padding:4px 10px;border-radius:999px;z-index:1}
.depoimento .estrelas{color:var(--destaque);letter-spacing:3px;font-size:18px;margin-bottom:10px}
.depoimento .quem{display:flex;gap:12px;align-items:center;margin-top:16px}
.depoimento .avatar{width:46px;height:46px;border-radius:50%;background:var(--primaria);color:#fff;font-weight:900;display:flex;align-items:center;justify-content:center;font-size:18px;flex:none}
.depoimento .quem b{display:block}.depoimento .quem small{opacity:.72}
.sobre-grade{display:grid;grid-template-columns:1.05fr .95fr;gap:40px;align-items:center}
.sobre-grade p{white-space:pre-line;font-size:16.5px}
.sobre-foto{width:100%;height:min(420px,70vw);object-fit:cover;border-radius:24px;box-shadow:0 24px 50px rgba(10,25,55,.24);display:block}
.checks{list-style:none;padding:0;margin:20px 0 0;display:grid;gap:10px;font-weight:700}
.checks li{display:flex;gap:10px;align-items:center}.checks svg{color:var(--destaque);flex:none}
.orc-grade{display:grid;grid-template-columns:1fr 1fr;gap:38px;align-items:start}
form.orc{background:#fff;color:#1c2733;border-radius:22px;padding:26px;box-shadow:0 24px 50px rgba(0,0,0,.28)}
form.orc label{display:block;font-weight:700;margin:0 0 13px;font-size:14px}
form.orc input,form.orc select,form.orc textarea{width:100%;margin-top:5px;padding:12px;border:1.5px solid #cbd5e1;border-radius:12px;font:inherit;font-weight:400;background:#fbfdff}
form.orc input:focus,form.orc select:focus,form.orc textarea:focus{outline:2px solid var(--destaque);border-color:transparent}
form.orc .btn{width:100%;font-size:16.5px;padding:15px}
.aviso{border-radius:12px;padding:13px 16px;font-weight:700;margin:0 0 16px}
.aviso.ok{background:#dcfce7;color:#166534}.aviso.erro{background:#fee2e2;color:#991b1b}
.hp{position:absolute;left:-9999px;top:-9999px;height:0;overflow:hidden}
.mapa iframe{width:100%;height:360px;border:0;border-radius:20px;box-shadow:0 14px 34px rgba(10,25,55,.16)}
.contato{display:grid;grid-template-columns:repeat(auto-fit,minmax(235px,1fr));gap:16px}
.contato .item{background:#fff;color:#1c2733;border-radius:18px;padding:20px;display:flex;gap:14px;align-items:flex-start;box-shadow:0 6px 22px rgba(15,30,60,.08)}
.contato .icone{width:48px;height:48px;border-radius:14px;background:var(--primaria-clara);color:var(--primaria);display:flex;align-items:center;justify-content:center;flex:none}
footer{background:var(--primaria-escura);color:#fff;padding:52px 0 28px}
footer .grade{margin-bottom:30px}footer h3{margin:0 0 10px}footer p{margin:0;opacity:.88}
footer a{color:var(--destaque);text-decoration:none;font-weight:700}
.credito{border-top:1px solid rgba(255,255,255,.22);padding-top:18px;font-size:13px;opacity:.78;display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap}
.pular{position:absolute;left:-9999px;top:0;background:#fff;color:#111;padding:10px 16px;z-index:99;border-radius:0 0 12px 0;font-weight:800}
.pular:focus{left:0}
a:focus-visible,button:focus-visible,input:focus-visible,select:focus-visible,textarea:focus-visible,summary:focus-visible{outline:3px solid var(--destaque);outline-offset:2px}
.aberto{font-weight:800}.aberto .ponto{display:inline-block;width:9px;height:9px;border-radius:50%;background:#22c55e;margin-right:5px}
.aberto.fechado .ponto{background:#ef4444}
.chips{display:flex;gap:8px;flex-wrap:wrap;margin-top:14px}
.chips span{background:rgba(255,255,255,.14);border:1px solid rgba(255,255,255,.35);padding:6px 13px;border-radius:999px;font-weight:700;font-size:13.5px}
section.bloco .chips span{background:var(--primaria-clara);border-color:transparent;color:var(--primaria)}
.faq details{background:#fff;color:#1c2733;border-radius:16px;padding:18px 20px;margin:0 0 12px;box-shadow:0 6px 22px rgba(15,30,60,.08)}
.faq summary{font-weight:800;cursor:pointer;font-size:16.5px}
.faq details p{margin:10px 0 0;opacity:.85;white-space:pre-line}
.promo-selo{position:absolute;top:14px;left:14px;background:#dc2626;color:#fff;font-weight:900;font-size:13px;padding:5px 12px;border-radius:999px;z-index:1}
.card .promo-produto{font-weight:800;margin-top:8px}
.card .promo-precos{display:flex;align-items:baseline;gap:10px;flex-wrap:wrap;margin-top:10px}
.card .promo-de{color:#64748b;text-decoration:line-through;font-size:15px}
.card .promo-por{font-size:24px;font-weight:900;color:var(--primaria)}
.card .promo-cupom{display:inline-block;margin-top:10px;border:1.5px dashed var(--primaria);color:var(--primaria);font-weight:900;letter-spacing:.06em;padding:5px 12px;border-radius:10px}
.card .promo-ate{display:block;margin-top:8px;color:#64748b;font-size:13px;font-weight:700}
.estoque-selo{display:inline-block;margin-top:10px;background:#fef3c7;color:#92400e;font-weight:800;font-size:12.5px;padding:4px 11px;border-radius:999px}
.whats-float{position:fixed;right:18px;bottom:18px;z-index:45;background:linear-gradient(180deg,#2fe07a,#1eb85c);color:#fff;height:60px;padding:0 22px;border-radius:999px;display:flex;gap:9px;align-items:center;justify-content:center;box-shadow:0 12px 28px rgba(0,0,0,.32);text-decoration:none;font-weight:900}
.lightbox{position:fixed;inset:0;z-index:80;background:rgba(4,10,24,.93);display:none;align-items:center;justify-content:center;padding:20px}
.lightbox.aberto{display:flex}
.lightbox figure{margin:0;max-width:min(1020px,94vw);text-align:center}
.lightbox img{max-width:100%;max-height:82vh;border-radius:16px;box-shadow:0 30px 70px rgba(0,0,0,.55)}
.lightbox figcaption{color:#fff;font-weight:700;margin-top:12px}
.lightbox button{position:absolute;background:rgba(255,255,255,.14);color:#fff;border:0;width:48px;height:48px;border-radius:50%;font-size:24px;cursor:pointer}
.lightbox .fechar{top:16px;right:16px}.lightbox .ant{left:14px}.lightbox .prox{right:14px}
@media(max-width:860px){
.hero .wrap{grid-template-columns:1fr;padding-top:44px;padding-bottom:56px;gap:34px}
.sobre-grade,.orc-grade{grid-template-columns:1fr}
.menu{display:none}
.flutuante.preco-card{left:10px}.flutuante.selo-card{right:10px}
.area-card .btn{margin-left:0;width:100%}
section.bloco{padding:46px 0}
.barra-info .wrap{gap:10px}
}
@keyframes pm-sobe{from{opacity:0;transform:translateY(18px)}to{opacity:1;transform:none}}
@keyframes pm-flutua{0%,100%{transform:translateY(0)}50%{transform:translateY(-8px)}}
@keyframes pm-pulso{0%,100%{transform:scale(1)}50%{transform:scale(1.05)}}
.hero .selo,.hero h1,.hero .lead,.hero .acoes,.hero .garantias{animation:pm-sobe .55s ease both}
.hero h1{animation-delay:.06s}.hero .lead{animation-delay:.13s}
.hero .acoes{animation-delay:.2s}.hero .garantias{animation-delay:.27s}
.hero-visual{animation:pm-sobe .7s .15s ease both}
.flutuante{animation:pm-flutua 4.5s ease-in-out infinite}
.flutuante.selo-card{animation-delay:1.2s}
.btn{transition:transform .18s ease,filter .18s ease,background .18s ease}
.btn:hover{transform:translateY(-2px)}.btn:active{transform:none}
.card,.slide{transition:transform .22s ease,box-shadow .22s ease}
.card:hover,.slide:hover{transform:translateY(-4px);box-shadow:0 16px 34px rgba(15,30,60,.17)}
.whats-float{animation:pm-pulso 2.6s ease-in-out infinite}
html.anim .reveal{opacity:0;transform:translateY(20px);transition:opacity .55s ease,transform .55s ease}
html.anim .reveal.visivel{opacity:1;transform:none}
@media(prefers-reduced-motion:reduce){
html{scroll-behavior:auto}
*,*::before,*::after{animation:none!important;transition:none!important}
html.anim .reveal{opacity:1;transform:none}
}
</style>
</head>
<body>
<a class="pular" href="#inicio">Pular para o conteúdo</a>
<?php $abertoAgora = $cfg['aberto_agora'] ?? siteAbertoAgora($cfg); ?>
<?php if ((string)$cfg['horario'] !== '' || $enderecoCompleto !== '' || (string)$cfg['telefone'] !== '' || $abertoAgora !== null): ?>
<div class="barra-info"><div class="wrap">
  <?php if ($abertoAgora !== null): ?><span class="aberto<?= $abertoAgora ? '' : ' fechado' ?>"><span class="ponto"></span><?= $abertoAgora ? 'Aberto agora' : 'Fechado agora' ?><?= trim((string)($cfg['horario_inicio'] ?? '')) !== '' ? ' · ' . h($cfg['horario_inicio']) . '–' . h($cfg['horario_fim']) : '' ?></span><?php endif; ?>
  <?php if ($enderecoCompleto !== ''): ?><span><?= siteIconeSvg('map-pin', 14) ?><?= h($enderecoCompleto) ?></span><?php endif; ?>
  <?php if ((string)$cfg['horario'] !== ''): ?><span><?= siteIconeSvg('clock', 14) ?><?= h($cfg['horario']) ?></span><?php endif; ?>
  <?php if ((string)$cfg['telefone'] !== ''): ?><span><?= siteIconeSvg('phone', 14) ?><?= h($cfg['telefone']) ?></span><?php endif; ?>
</div></div>
<?php endif; ?>
<header class="topo"><div class="wrap">
  <a class="marca" href="#inicio">
    <?php if ((string)$cfg['logo_url'] !== ''): ?><img src="<?= h($cfg['logo_url']) ?>" alt="<?= h($nome) ?>"><?php endif; ?>
    <span><?= h($nome) ?><?php if ((string)$cfg['slogan'] !== ''): ?><small><?= h($cfg['slogan']) ?></small><?php endif; ?></span>
  </a>
  <nav class="menu" aria-label="Seções do site">
    <?php foreach ($layout as $sec): ?>
      <?php if (empty($sec['ativo']) || empty($temConteudo[$sec['id']])
          || !isset($menuRotulo[$sec['id']])) continue; ?>
      <a href="#<?= h($sec['id']) ?>"><?= h($menuRotulo[$sec['id']]) ?></a>
    <?php endforeach; ?>
  </nav>
  <?php if ($areaCliente !== ''): ?><a class="btn btn-area" href="<?= h($areaCliente) ?>"><?= siteIconeSvg('users', 19) ?>Área do cliente</a><?php endif; ?>
</div></header>

<main id="inicio">
<?php foreach ($layout as $sec): ?>
<?php if (empty($sec['ativo']) || empty($temConteudo[$sec['id']])) continue; ?>
<?php $fundoClasse = $sec['fundo'] !== 'padrao' ? ' fundo-' . $sec['fundo'] : ''; ?>
<?php $estiloFundo = $sec['cor_fundo'] !== ''
    ? ' style="background:' . h($sec['cor_fundo']) . '"' : ''; ?>

<?php if ($sec['id'] === 'hero'): ?>
<div class="hero"><div class="wrap">
  <div>
    <span class="selo"><?= siteIconeSvg('shield-check', 16) ?>Orçamento <b>sem compromisso</b></span>
    <?php $heroTitulo = trim((string)($cfg['hero_titulo'] ?? ''))
        ?: ((string)$cfg['slogan'] !== '' ? (string)$cfg['slogan'] : $nome);
      $palavrasTitulo = preg_split('/\s+/', $heroTitulo) ?: [];
      $qtdOuro = count($palavrasTitulo) >= 4 ? 2 : (count($palavrasTitulo) >= 2 ? 1 : 0);
      $tituloBase = implode(' ', array_slice($palavrasTitulo, 0, count($palavrasTitulo) - $qtdOuro));
      $tituloOuro = implode(' ', array_slice($palavrasTitulo, count($palavrasTitulo) - $qtdOuro)); ?>
    <h1><?= h($tituloBase) ?><?php if ($tituloOuro !== ''): ?> <span class="ouro"><?= h($tituloOuro) ?></span><?php endif; ?></h1>
    <?php $heroTexto = trim((string)($cfg['hero_texto'] ?? ''))
        ?: mb_substr(trim((string)$cfg['sobre']), 0, 220); ?>
    <?php if ($heroTexto !== ''): ?><p class="lead"><?= h($heroTexto) ?></p><?php endif; ?>
    <div class="acoes">
      <a class="btn" href="#orcamento">Pedir orçamento</a>
      <?php if ($whats !== ''): ?><a class="btn btn-zap" href="<?= h($whats) ?>" target="_blank" rel="noopener"><?= siteIconeSvg('message-circle', 19) ?>Chamar no WhatsApp</a><?php endif; ?>
    </div>
    <ul class="garantias">
      <li><?= siteIconeSvg('shield-check', 18) ?>Garantia do serviço</li>
      <li><?= siteIconeSvg('zap', 18) ?>Atendimento rápido</li>
      <li><?= siteIconeSvg('credit-card', 18) ?>Preço combinado antes</li>
    </ul>
  </div>
  <div class="hero-visual">
    <?php if ($heroImagem !== ''): ?>
      <img class="hero-foto<?= $heroPadrao ? ' foto-padrao' : '' ?>" src="<?= h($heroImagem) ?>" alt="<?= h($nome) ?>" fetchpriority="high" decoding="async">
    <?php else: ?>
      <div class="hero-arte"><span class="icone-grande"><?= siteIconeSvg($iconeTipo, 210) ?></span></div>
    <?php endif; ?>
    <a class="flutuante preco-card" href="#orcamento"><div><small><?= $precoDestaque !== '' ? 'Chamada especial' : 'Sem compromisso' ?></small><span class="preco"><?= h($precoDestaque !== '' ? $precoDestaque : 'Peça um orçamento') ?></span></div></a>
    <div class="flutuante selo-card"><?= siteIconeSvg('star', 24) ?><div>Atendimento de confiança<small>cliente acompanha tudo</small></div></div>
  </div>
</div></div>
<?php if ($areaCliente !== ''): ?>
<div class="area-card"><div class="in">
  <span class="icone"><?= siteIconeSvg('users', 28) ?></span>
  <div><h2>Já é cliente?</h2><p>Acompanhe seus dados, pedidos e serviços na área do cliente.</p></div>
  <a class="btn" href="<?= h($areaCliente) ?>">Acompanhar meus dados</a>
</div></div>
<?php endif; ?>

<?php elseif ($sec['id'] === 'carrossel'): ?>
<section class="bloco reveal<?= $fundoClasse ?>"<?= $estiloFundo ?>><div class="wrap">
  <?php if ($sec['titulo'] !== ''): ?><h2 class="titulo"><?= h($sec['titulo']) ?></h2><?php endif; ?>
  <?php if ($sec['subtitulo'] !== ''): ?><p class="sub"><?= h($sec['subtitulo']) ?></p><?php endif; ?>
  <div class="carrossel" id="carrossel">
    <?php foreach ($slides as $s): ?>
      <?php $tag = trim((string)($s['link'] ?? '')) !== '' ? 'a' : 'div'; ?>
      <<?= $tag ?> class="slide"<?= $tag === 'a' ? ' href="' . h($s['link']) . '"' : '' ?>>
        <img src="<?= h($s['imagem']) ?>" alt="<?= h($s['titulo'] ?? '') ?>" loading="lazy">
        <?php if (trim((string)($s['titulo'] ?? '')) !== '' || trim((string)($s['texto'] ?? '')) !== ''): ?>
        <div class="txt"><h3><?= h($s['titulo'] ?? '') ?></h3><p><?= h($s['texto'] ?? '') ?></p></div>
        <?php endif; ?>
      </<?= $tag ?>>
    <?php endforeach; ?>
  </div>
</div></section>

<?php elseif ($sec['id'] === 'servicos'): ?>
<section class="bloco reveal<?= $fundoClasse ?>" id="servicos"<?= $estiloFundo ?>><div class="wrap">
  <p class="eyebrow">Serviços</p>
  <h2 class="titulo"><?= h($sec['titulo']) ?></h2>
  <?php if ($sec['subtitulo'] !== ''): ?><p class="sub"><?= h($sec['subtitulo']) ?></p><?php endif; ?>
  <div class="grade">
    <?php foreach ($cfg['servicos'] as $s): ?>
    <div class="card"><div class="icone"><?= $iconeServico((string)$s['icone']) ?></div>
      <h3><?= h($s['titulo']) ?></h3><p><?= h($s['texto']) ?></p>
      <p class="acao"><a class="btn" href="#orcamento">Pedir orçamento</a></p></div>
    <?php endforeach; ?>
  </div>
</div></section>

<?php elseif ($sec['id'] === 'destaques'): ?>
<section class="bloco reveal<?= $fundoClasse ?>" id="destaques"<?= $estiloFundo ?>><div class="wrap">
  <p class="eyebrow">Destaques</p>
  <h2 class="titulo"><?= h($sec['titulo']) ?></h2>
  <?php if ($sec['subtitulo'] !== ''): ?><p class="sub"><?= h($sec['subtitulo']) ?></p><?php endif; ?>
  <div class="grade">
    <?php foreach ($cfg['destaques'] as $iDestaque => $d): ?>
    <div class="card">
      <?php if (trim((string)$d['imagem']) !== ''): ?><img class="foto" src="<?= h($d['imagem']) ?>" alt="<?= h($d['titulo']) ?>" loading="lazy">
      <?php elseif ($padraoDestaques !== []): ?><img class="foto foto-padrao" src="<?= h($padraoDestaques[$iDestaque % count($padraoDestaques)]) ?>" alt="<?= h($d['titulo']) ?>" loading="lazy"><?php endif; ?>
      <h3><?= h($d['titulo']) ?></h3><p><?= h($d['texto']) ?></p>
      <?php if (!empty($cfg['mostrar_precos']) && trim((string)$d['preco']) !== ''): ?><div class="preco"><?= h($d['preco']) ?></div><?php endif; ?>
      <p class="acao"><a class="btn" href="<?= h(trim((string)$d['link']) !== '' ? $d['link'] : '#orcamento') ?>">Quero esse</a></p>
    </div>
    <?php endforeach; ?>
  </div>
</div></section>

<?php elseif ($sec['id'] === 'itens'): ?>
<section class="bloco reveal<?= $fundoClasse ?>" id="itens"<?= $estiloFundo ?>><div class="wrap">
  <p class="eyebrow">Catálogo</p>
  <h2 class="titulo"><?= h($sec['titulo']) ?></h2>
  <?php if ($sec['subtitulo'] !== ''): ?><p class="sub"><?= h($sec['subtitulo']) ?></p><?php endif; ?>
  <div class="grade">
    <?php foreach ($cfg['itens_site'] as $item): ?>
    <div class="card">
      <?php if (trim((string)$item['imagem']) !== ''): ?><img class="foto" src="<?= h($item['imagem']) ?>" alt="<?= h($item['titulo']) ?>" loading="lazy"><?php endif; ?>
      <h3><?= h($item['titulo']) ?></h3><p><?= h($item['descricao']) ?></p>
      <?php if (!empty($item['mostrar_preco']) && trim((string)($item['preco_formatado'] ?? '')) !== ''): ?><div class="preco"><?= h($item['preco_formatado']) ?></div><?php endif; ?>
      <?php if (isset($item['estoque']) && $item['estoque'] !== null && (int)$item['estoque'] <= 0): ?><span class="estoque-selo">Sob encomenda</span><?php endif; ?>
      <p class="acao"><a class="btn" href="#orcamento">Pedir orçamento</a></p>
    </div>
    <?php endforeach; ?>
  </div>
</div></section>

<?php elseif ($sec['id'] === 'galeria'): ?>
<section class="bloco reveal<?= $fundoClasse ?>" id="galeria"<?= $estiloFundo ?>><div class="wrap">
  <p class="eyebrow">Galeria</p>
  <h2 class="titulo"><?= h($sec['titulo']) ?></h2>
  <?php if ($sec['subtitulo'] !== ''): ?><p class="sub"><?= h($sec['subtitulo']) ?></p><?php endif; ?>
  <div class="galeria" id="galeria-fotos">
    <?php foreach ($galeriaExibida as $i => $g): ?>
    <figure data-foto="<?= (int)$i ?>"<?= !empty($g['padrao']) ? ' class="foto-padrao-fig" style="aspect-ratio:' . h($g['aspecto'] ?? '4/3') . '"' : '' ?>>
      <?php if (!empty($g['destaque'])): ?><span class="capa-selo">DESTAQUE</span><?php endif; ?>
      <img<?= !empty($g['padrao']) ? ' class="foto-padrao" style="object-position:' . h($g['foco'] ?? '50% 50%') . '"' : '' ?> src="<?= h($g['imagem']) ?>" alt="<?= h(trim((string)($g['legenda'] ?? '')) !== '' ? $g['legenda'] : $nome) ?>" loading="lazy" decoding="async">
      <?php if (trim((string)($g['legenda'] ?? '')) !== ''): ?><figcaption><?= h($g['legenda']) ?></figcaption><?php endif; ?>
    </figure>
    <?php endforeach; ?>
  </div>
</div></section>

<?php elseif ($sec['id'] === 'campanhas'): ?>
<section class="bloco reveal<?= $fundoClasse ?>" id="campanhas"<?= $estiloFundo ?>><div class="wrap">
  <p class="eyebrow">Promoções</p>
  <h2 class="titulo"><?= h($sec['titulo']) ?></h2>
  <?php if ($sec['subtitulo'] !== ''): ?><p class="sub"><?= h($sec['subtitulo']) ?></p><?php endif; ?>
  <div class="grade">
    <?php foreach ($campanhas as $c): ?>
    <div class="card">
      <?php if (!empty($c['desconto_pct'])): ?><span class="promo-selo">-<?= h(rtrim(rtrim(number_format((float)$c['desconto_pct'], 2, ',', '.'), '0'), ',')) ?>%</span><?php endif; ?>
      <?php if (trim((string)($c['banner'] ?? $c['imagem'] ?? '')) !== ''): ?><img class="foto" src="<?= h($c['banner'] ?? $c['imagem']) ?>" alt="<?= h($c['titulo']) ?>" loading="lazy"><?php endif; ?>
      <h3><?= h($c['titulo']) ?></h3><p><?= h($c['texto']) ?></p>
      <?php if (trim((string)($c['produto_nome'] ?? '')) !== ''): ?><p class="promo-produto"><?= h($c['produto_nome']) ?></p><?php endif; ?>
      <?php if (trim((string)($c['preco_por_formatado'] ?? '')) !== ''): ?><div class="promo-precos"><?php if (trim((string)($c['preco_de_formatado'] ?? '')) !== ''): ?><span class="promo-de">De <?= h($c['preco_de_formatado']) ?></span><?php endif; ?><span class="promo-por">Por <?= h($c['preco_por_formatado']) ?></span></div><?php endif; ?>
      <?php if (trim((string)($c['cupom'] ?? '')) !== ''): ?><span class="promo-cupom">Cupom: <?= h($c['cupom']) ?></span><?php endif; ?>
      <?php if (!empty($c['fim'])): ?><span class="promo-ate">Até <?= h(date('d/m/Y', strtotime((string)$c['fim']))) ?></span><?php endif; ?>
      <p class="acao"><a class="btn" href="<?= h(trim((string)($c['link'] ?? '')) !== '' ? $c['link'] : '#orcamento') ?>"><?= h(trim((string)($c['cta_texto'] ?? '')) !== '' ? $c['cta_texto'] : 'Aproveitar') ?></a></p>
    </div>
    <?php endforeach; ?>
  </div>
</div></section>

<?php elseif ($sec['id'] === 'depoimentos'): ?>
<section class="bloco reveal<?= $fundoClasse ?>" id="depoimentos"<?= $estiloFundo ?>><div class="wrap">
  <p class="eyebrow">Depoimentos</p>
  <h2 class="titulo"><?= h($sec['titulo']) ?></h2>
  <?php if ($sec['subtitulo'] !== ''): ?><p class="sub"><?= h($sec['subtitulo']) ?></p><?php endif; ?>
  <div class="grade">
    <?php foreach ($cfg['depoimentos'] as $d): ?>
    <div class="card depoimento">
      <div class="estrelas" aria-label="<?= (int)($d['nota'] ?? 5) ?> de 5"><?= str_repeat('★', max(1, min(5, (int)($d['nota'] ?? 5)))) ?><?= str_repeat('☆', 5 - max(1, min(5, (int)($d['nota'] ?? 5)))) ?></div>
      <p>“<?= h($d['texto']) ?>”</p>
      <div class="quem"><span class="avatar"><?= h(mb_strtoupper(mb_substr(trim((string)$d['nome']), 0, 1))) ?></span>
      <div><b><?= h($d['nome']) ?></b><?php if (trim((string)($d['detalhe'] ?? '')) !== ''): ?><small><?= h($d['detalhe']) ?></small><?php endif; ?></div></div>
    </div>
    <?php endforeach; ?>
  </div>
</div></section>

<?php elseif ($sec['id'] === 'sobre'): ?>
<section class="bloco reveal<?= $fundoClasse ?>" id="sobre"<?= $estiloFundo ?>><div class="wrap sobre-grade">
  <div>
    <p class="eyebrow">Sobre</p>
    <h2 class="titulo"><?= h($sec['titulo'] !== '' ? $sec['titulo'] : 'Sobre a ' . $nome) ?></h2>
    <p><?= h((string)$cfg['sobre']) ?></p>
    <ul class="checks">
      <li><?= siteIconeSvg('shield-check', 20) ?>Orçamento antes de começar</li>
      <li><?= siteIconeSvg('message-circle', 20) ?>Acompanhamento pelo WhatsApp</li>
      <?php if ((string)$cfg['horario'] !== ''): ?><li><?= siteIconeSvg('clock', 20) ?><?= h($cfg['horario']) ?></li><?php endif; ?>
      <?php if (trim((string)($cfg['garantia_texto'] ?? '')) !== ''): ?><li><?= siteIconeSvg('shield-check', 20) ?><?= h($cfg['garantia_texto']) ?></li><?php endif; ?>
      <?php if (trim((string)($cfg['area_atendimento'] ?? '')) !== ''): ?><li><?= siteIconeSvg('map-pin', 20) ?>Atendemos: <?= h($cfg['area_atendimento']) ?></li><?php endif; ?>
    </ul>
  </div>
  <?php if ($capa !== '' && $capa !== $heroImagem): ?>
    <img class="sobre-foto" src="<?= h($capa) ?>" alt="<?= h($nome) ?>" loading="lazy">
  <?php elseif (count($galeria) > 1): ?>
    <img class="sobre-foto" src="<?= h($galeria[1]['imagem']) ?>" alt="<?= h($nome) ?>" loading="lazy">
  <?php elseif ($padraoSobre !== '' || $padraoHero !== ''): ?>
    <img class="sobre-foto foto-padrao" src="<?= h($padraoSobre !== '' ? $padraoSobre : $padraoHero) ?>" alt="<?= h($nome) ?>" loading="lazy">
  <?php else: ?>
    <div class="hero-arte" style="height:min(380px,70vw)"><span class="icone-grande"><?= siteIconeSvg($iconeTipo, 170) ?></span></div>
  <?php endif; ?>
</div></section>

<?php elseif ($sec['id'] === 'faq'): ?>
<section class="bloco reveal<?= $fundoClasse ?>" id="faq"<?= $estiloFundo ?>><div class="wrap">
  <p class="eyebrow">Dúvidas</p>
  <h2 class="titulo"><?= h($sec['titulo']) ?></h2>
  <?php if ($sec['subtitulo'] !== ''): ?><p class="sub"><?= h($sec['subtitulo']) ?></p><?php endif; ?>
  <div class="faq">
    <?php foreach ($cfg['faq'] as $f): ?>
    <details><summary><?= h($f['pergunta']) ?></summary><p><?= h($f['resposta']) ?></p></details>
    <?php endforeach; ?>
  </div>
</div></section>

<?php elseif ($sec['id'] === 'orcamento'): ?>
<section class="bloco fundo-escuro reveal" id="orcamento"><div class="wrap orc-grade">
  <div>
    <p class="eyebrow">Orçamento</p>
    <h2 class="titulo"><?= h($sec['titulo']) ?></h2>
    <?php if ($sec['subtitulo'] !== ''): ?><p class="sub"><?= h($sec['subtitulo']) ?></p><?php endif; ?>
    <ul class="checks">
      <li><?= siteIconeSvg('check', 20) ?>Sem compromisso</li>
      <li><?= siteIconeSvg('check', 20) ?>Resposta no WhatsApp</li>
      <li><?= siteIconeSvg('check', 20) ?>Preço combinado antes do serviço</li>
    </ul>
    <?php if (!empty($cfg['formas_pagamento'])): ?><div class="chips" aria-label="Formas de pagamento"><?php foreach ($cfg['formas_pagamento'] as $forma): ?><span><?= h($forma) ?></span><?php endforeach; ?></div><?php endif; ?>
    <?php if ($whats !== ''): ?><p style="margin-top:24px"><a class="btn btn-zap" href="<?= h($whats) ?>" target="_blank" rel="noopener"><?= siteIconeSvg('message-circle', 19) ?>Prefiro chamar no WhatsApp</a></p><?php endif; ?>
  </div>
  <form class="orc" method="post" action="" enctype="multipart/form-data">
    <?php if (str_starts_with($aviso, 'ok')): ?><div class="aviso ok" role="status">Recebido! A gente te chama no WhatsApp.<?= str_contains($aviso, ':') ? ' Protocolo nº ' . h(substr($aviso, 3)) . '.' : '' ?></div>
    <?php elseif (str_starts_with($aviso, 'erro')): ?><div class="aviso erro"><?= h(str_contains($aviso, ':') ? substr($aviso, 5) : 'Não deu pra enviar. Confere nome e telefone, ou chama no WhatsApp.') ?></div><?php endif; ?>
    <label>Seu nome<input name="nome" required maxlength="120" autocomplete="name"></label>
    <label>Telefone / WhatsApp<input name="telefone" required maxlength="32" inputmode="tel" autocomplete="tel" placeholder="(11) 99999-9999"></label>
    <label>O que você precisa?
      <?php if ($cfg['servicos']): ?>
      <select name="servico"><option value="">Escolhe um serviço</option>
        <?php foreach ($cfg['servicos'] as $s): ?><option><?= h($s['titulo']) ?></option><?php endforeach; ?>
        <option>Outro</option></select>
      <?php else: ?><input name="servico" maxlength="120"><?php endif; ?>
    </label>
    <label>Conta mais um pouco<textarea name="mensagem" rows="4" maxlength="1000" placeholder="Ex.: tela do meu celular quebrou, quanto fica?"></textarea></label>
    <label>Foto ou arquivo (opcional)<input type="file" name="anexo[]" multiple accept="image/jpeg,image/png,image/gif,image/webp,application/pdf"><small>Até 3 arquivos (imagem ou PDF, 10 MB cada): foto do aparelho, arte, referência…</small></label>
    <div class="hp" aria-hidden="true"><label>Website<input name="website" tabindex="-1" autocomplete="off"></label></div>
    <button class="btn" type="submit">Enviar pedido de orçamento</button>
  </form>
</div></section>

<?php elseif ($sec['id'] === 'mapa'): ?>
<section class="bloco mapa reveal<?= $fundoClasse ?>" id="mapa"<?= $estiloFundo ?>><div class="wrap">
  <p class="eyebrow">Localização</p>
  <h2 class="titulo"><?= h($sec['titulo']) ?></h2>
  <p class="sub"><?= h($enderecoCompleto) ?></p>
  <iframe title="Mapa" loading="lazy" referrerpolicy="no-referrer-when-downgrade"
    src="https://www.google.com/maps?q=<?= h(rawurlencode($mapaQuery)) ?>&amp;output=embed"></iframe>
</div></section>

<?php elseif ($sec['id'] === 'contato'): ?>
<section class="bloco reveal<?= $fundoClasse ?>" id="contato"<?= $estiloFundo ?>><div class="wrap">
  <p class="eyebrow">Contato</p>
  <h2 class="titulo"><?= h($sec['titulo']) ?></h2>
  <?php if ($sec['subtitulo'] !== ''): ?><p class="sub"><?= h($sec['subtitulo']) ?></p><?php endif; ?>
  <div class="contato">
    <?php if ($whats !== ''): ?><div class="item"><span class="icone"><?= siteIconeSvg('message-circle') ?></span><div><strong>WhatsApp</strong><br><a href="<?= h($whats) ?>" target="_blank" rel="noopener"><?= h((string)($cfg['whatsapp'] ?: $cfg['telefone'])) ?></a></div></div><?php endif; ?>
    <?php if ((string)$cfg['telefone'] !== ''): ?><div class="item"><span class="icone"><?= siteIconeSvg('phone') ?></span><div><strong>Telefone</strong><br><a href="tel:<?= h(preg_replace('/[^\d+]/', '', (string)$cfg['telefone'])) ?>"><?= h($cfg['telefone']) ?></a></div></div><?php endif; ?>
    <?php if ((string)$cfg['email'] !== ''): ?><div class="item"><span class="icone"><?= siteIconeSvg('message-circle') ?></span><div><strong>E-mail</strong><br><a href="mailto:<?= h($cfg['email']) ?>"><?= h($cfg['email']) ?></a></div></div><?php endif; ?>
    <?php if ($enderecoCompleto !== ''): ?><div class="item"><span class="icone"><?= siteIconeSvg('map-pin') ?></span><div><strong>Endereço</strong><br><?= h($enderecoCompleto) ?></div></div><?php endif; ?>
    <?php if ((string)$cfg['horario'] !== ''): ?><div class="item"><span class="icone"><?= siteIconeSvg('clock') ?></span><div><strong>Horário</strong><br><?= h($cfg['horario']) ?></div></div><?php endif; ?>
    <?php if ($areaCliente !== ''): ?><div class="item"><span class="icone"><?= siteIconeSvg('users') ?></span><div><strong>Área do cliente</strong><br><a href="<?= h($areaCliente) ?>">Acompanhar meus dados</a></div></div><?php endif; ?>
    <?php if (trim((string)($cfg['area_atendimento'] ?? '')) !== ''): ?><div class="item"><span class="icone"><?= siteIconeSvg('map-pin') ?></span><div><strong>Área de atendimento</strong><br><?= h($cfg['area_atendimento']) ?></div></div><?php endif; ?>
    <?php if (!empty($cfg['formas_pagamento'])): ?><div class="item"><span class="icone"><?= siteIconeSvg('credit-card') ?></span><div><strong>Formas de pagamento</strong><br><?= h(implode(' · ', $cfg['formas_pagamento'])) ?></div></div><?php endif; ?>
  </div>
</div></section>
<?php endif; ?>
<?php endforeach; ?>
</main>

<footer><div class="wrap">
  <div class="grade">
    <div><h3><?= h($nome) ?></h3><p><?= h((string)$cfg['slogan']) ?></p></div>
    <div><h3>Contato</h3><p><?= h($enderecoCompleto) ?><?= (string)$cfg['telefone'] !== '' ? '<br>' . h($cfg['telefone']) : '' ?>
      <?php if ((string)$cfg['instagram'] !== ''): ?><br><a href="<?= h(preg_match('#^https?://#', (string)$cfg['instagram']) ? $cfg['instagram'] : 'https://instagram.com/' . ltrim((string)$cfg['instagram'], '@')) ?>" target="_blank" rel="noopener">Instagram</a><?php endif; ?>
      <?php if ((string)$cfg['facebook'] !== ''): ?> · <a href="<?= h(preg_match('#^https?://#', (string)$cfg['facebook']) ? $cfg['facebook'] : 'https://facebook.com/' . ltrim((string)$cfg['facebook'], '@')) ?>" target="_blank" rel="noopener">Facebook</a><?php endif; ?>
    </p></div>
    <div><h3>Horário</h3><p><?= h((string)$cfg['horario']) ?></p>
      <?php if ($areaCliente !== ''): ?><p style="margin-top:12px"><a href="<?= h($areaCliente) ?>">Área do cliente</a></p><?php endif; ?></div>
  </div>
  <div class="credito"><span>© <?= h(date('Y')) ?> <?= h($nome) ?></span>
  <span><a href="<?= h(sitePrivacidadeUrl($cfg)) ?>">Política de privacidade</a></span>
  <span>Site via Painel Master v<?= h(PAINEL_MASTER_VERSION) ?></span></div>
</div></footer>

<?php if ($whats !== ''): ?>
<a class="whats-float" href="<?= h($whats) ?>" target="_blank" rel="noopener" aria-label="Chamar no WhatsApp"><?= siteIconeSvg('message-circle', 26) ?>WhatsApp</a>
<?php endif; ?>
<div class="lightbox" id="lightbox" role="dialog" aria-label="Foto ampliada">
  <button type="button" class="fechar" aria-label="Fechar">×</button>
  <button type="button" class="ant" aria-label="Foto anterior">‹</button>
  <figure><img alt=""><figcaption></figcaption></figure>
  <button type="button" class="prox" aria-label="Próxima foto">›</button>
</div>
<script>
(function(){var reduz=window.matchMedia&&matchMedia('(prefers-reduced-motion: reduce)').matches;
if(!reduz&&'IntersectionObserver' in window){document.documentElement.classList.add('anim');
var io=new IntersectionObserver(function(es){es.forEach(function(e){
if(e.isIntersecting){e.target.classList.add('visivel');io.unobserve(e.target);}});},
{threshold:.07});document.querySelectorAll('.reveal').forEach(function(el){io.observe(el);});}
var c=document.getElementById('carrossel');
if(c&&!reduz&&c.children.length>1){var i=0;setInterval(function(){
i=(i+1)%c.children.length;
c.scrollTo({left:c.children[i].offsetLeft-18,behavior:'smooth'});},4500);}
var fotos=[].slice.call(document.querySelectorAll('#galeria-fotos figure'));
var lb=document.getElementById('lightbox');
if(fotos.length&&lb){var atual=0,img=lb.querySelector('img'),cap=lb.querySelector('figcaption');
function mostrar(n){atual=(n+fotos.length)%fotos.length;
var f=fotos[atual],im=f.querySelector('img'),fc=f.querySelector('figcaption');
img.src=im.src;img.alt=im.alt;cap.textContent=fc?fc.textContent:'';}
fotos.forEach(function(f,i){f.addEventListener('click',function(){
mostrar(i);lb.classList.add('aberto');document.body.style.overflow='hidden';});});
function fechar(){lb.classList.remove('aberto');document.body.style.overflow='';}
lb.querySelector('.fechar').addEventListener('click',fechar);
lb.querySelector('.ant').addEventListener('click',function(){mostrar(atual-1);});
lb.querySelector('.prox').addEventListener('click',function(){mostrar(atual+1);});
lb.addEventListener('click',function(e){if(e.target===lb)fechar();});
document.addEventListener('keydown',function(e){
if(!lb.classList.contains('aberto'))return;
if(e.key==='Escape')fechar();
if(e.key==='ArrowLeft')mostrar(atual-1);
if(e.key==='ArrowRight')mostrar(atual+1);});}
})();
</script>
</body>
</html>
<?php
    return (string)ob_get_clean();
}
