<?php
declare(strict_types=1);

/**
 * Wiki do Painel Master (1.8.26m; capturas reais do Master Entregas sem dados pessoais na 1.8.29m): manual completo dentro do
 * sistema. Wiki do Painel mora no Painel (menu Wiki, página docs);
 * wiki de cada módulo mora nas configurações do módulo (central na
 * base, seção Wiki no grupo dele) e também aparece na Wiki do
 * Painel, p/ buscar tudo num lugar só.
 *
 * Fonte única: artigos do Painel aqui; conteúdo dos módulos em
 * lib/wiki-conteudo-modulos.php; ajuda/permissões/relatórios vêm do
 * manifesto (moduleAjudaNormalizar) e os documentos técnicos
 * (docs/*.md + README dos módulos) continuam acessíveis pela mesma
 * busca, sem duplicar texto.
 *
 * Capturas em assets/wiki/*.png (modo escuro, com marcação do que
 * importa) servidas por index.php?api=wiki&imagem=... — a
 * hospedagem pode não servir a pasta assets/.
 */

/** Capturas da Wiki (whitelist: nome => legenda curta). */
function wikiImagens(): array
{
    return [
        'painel-modulos' => 'Tela de Módulos: importar e confirmar nas bases',
        'painel-wiki' => 'Wiki: buscar e abrir o assunto',
        'configuracoes-modulo' => 'Configurações do módulo na base, com a Wiki dele',
        'pdv-caixa' => 'Frente de caixa do PDV',
        'site-loja' => 'Site da loja publicado',
        'tv-campanha' => 'Campanha na TV da loja',
        'app-entregador-inicio' => 'Master Entregas: online, clima e atalhos',
        'app-entregador-corrida' => 'Master Entregas: corrida em andamento e finalizar',
        'app-entregador-devolucao' => 'Master Entregas: devolver o pedido p/ a loja',
        'app-entregador-perfil' => 'Master Entregas: perfil, ocultar valores e Pix',
        'relatorios' => 'Relatórios da loja',
        'bancada-os' => 'Bancada do técnico na OS',
        'compras-entrada' => 'Compras: XML, foto da notinha ou manual',
        'equipamentos-lista' => 'Equipamentos: status, dono e garantia',
        'impressoes-gerenciador' => 'Gerenciador de Impressões: modelos por situação',
        'faturamento-lote' => 'Faturamento em lote e parciais',
        'importar-exportar-pacote' => 'Importar / Exportar: pacote .edg com prévia',
        'integracoes-externas-config' => 'Integrações Externas nas configurações',
        'inventario-contagem' => 'Inventário: contagem e aprovação',
        'orcamentos-fila' => 'Orçamentos: fila única do site e manual',
        'crediario-cliente' => 'Crediário do Cliente: limite e recebimento',
        'pedidos-trocas-lista' => 'Pedidos, Insumos & Trocas: lista e conversão',
        'relogio-barra-superior' => 'Relógio e temperatura na barra superior',
        'tutorial-destaque' => 'Tutorial: destaque no recurso da tela',
        'ddns-locais' => 'DDNS: endereço fixo por local',
        'multifiliais-painel' => 'Multifiliais: painel da rede de lojas',
        'precos-estoque-tabelas' => 'Preços e Estoque: tabelas e reposição',
        'franquia-rede' => 'Franquia: rede, royalties e padrões',
        'rh-equipe' => 'RH: equipe, ponto e férias',
        'contratos-lista' => 'Contratos: modelos, assinatura e cobrança',
        'pm-store-vitrine' => 'PM Store: vitrine de módulos',
    ];
}

/**
 * Tipo de cada imagem da Wiki, declarado na legenda: só as telas do
 * app Master Entregas são captura real (sem dados pessoais); o
 * resto é ilustração fiel da tela, em modo escuro, com marcações
 * numeradas e dados de exemplo — nunca fingir print real.
 */
function wikiImagemTipo(string $nome): string
{
    return str_starts_with($nome, 'app-entregador-')
        ? 'captura-real' : 'ilustracao';
}

function wikiImagemLegenda(string $nome): string
{
    $legenda = wikiImagens()[$nome] ?? '';
    if ($legenda === '') return '';
    return $legenda . (wikiImagemTipo($nome) === 'captura-real'
        ? ' (captura real do app, modo escuro, sem dados pessoais)'
        : ' (ilustração fiel da tela, modo escuro, marcações numeradas, dados de exemplo)');
}

function wikiImagemArquivo(string $nome): ?array
{
    $nome = trim($nome);
    if (!isset(wikiImagens()[$nome])) return null;
    $caminho = dirname(__DIR__) . '/assets/wiki/' . $nome . '.png';
    if (!is_file($caminho)) return null;
    return ['arquivo' => $nome . '.png', 'caminho' => $caminho, 'mime' => 'image/png'];
}

/** Serve a captura da Wiki (pública, ilustrativa, sem dado de loja). */
function wikiServirImagem(string $nome): void
{
    $img = wikiImagemArquivo($nome);
    if ($img === null) {
        http_response_code(404);
        header('Content-Type: text/plain; charset=utf-8');
        exit('Imagem não encontrada.');
    }
    header('Content-Type: image/png');
    header('Content-Length: ' . (string)filesize($img['caminho']));
    header('Cache-Control: public, max-age=86400');
    header('X-Content-Type-Options: nosniff');
    readfile($img['caminho']);
    exit;
}

function wikiImagemUrl(string $nome, string $baseUrl = ''): string
{
    if (!isset(wikiImagens()[$nome])) return '';
    $path = 'index.php?api=wiki&imagem=' . rawurlencode($nome)
        . '&v=' . PAINEL_MASTER_VERSION;
    $baseUrl = rtrim(trim($baseUrl), '/');
    return $baseUrl !== '' ? $baseUrl . '/' . $path : $path;
}

/** Captura que ilustra cada módulo (quando houver). */
function wikiImagemMapaModulos(): array
{
    return [
        'mapos-bancada' => 'bancada-os',
        'mapos-compras' => 'compras-entrada',
        'mapos-contratos' => 'contratos-lista',
        'mapos-entregas' => 'app-entregador-corrida',
        'mapos-equipamentos' => 'equipamentos-lista',
        'mapos-etiquetas' => 'impressoes-gerenciador',
        'mapos-faturamento' => 'faturamento-lote',
        'mapos-franquia' => 'franquia-rede',
        'mapos-importar-exportar' => 'importar-exportar-pacote',
        'mapos-integracoes-externas' => 'integracoes-externas-config',
        'mapos-inventario-auditoria' => 'inventario-contagem',
        'mapos-multifiliais' => 'multifiliais-painel',
        'mapos-orcamentos' => 'orcamentos-fila',
        'mapos-pagar-depois' => 'crediario-cliente',
        'mapos-pdv' => 'pdv-caixa',
        'mapos-pedidos-trocas' => 'pedidos-trocas-lista',
        'painel-pm-store' => 'pm-store-vitrine',
        'mapos-precos-estoque' => 'precos-estoque-tabelas',
        'mapos-relatorios' => 'relatorios',
        'mapos-rh' => 'rh-equipe',
        'mapos-site' => 'site-loja',
        'mapos-topbar-relogio' => 'relogio-barra-superior',
        'mapos-tutorial' => 'tutorial-destaque',
        'mapos-tv-corporativa' => 'tv-campanha',
        'painel-ddns' => 'ddns-locais',
    ];
}

function wikiImagemDoModulo(string $slug): string
{
    return wikiImagemMapaModulos()[$slug] ?? 'configuracoes-modulo';
}

/**
 * Print do módulo p/ o card expandido no Painel (1.10.15m): manda a
 * imagem declarada no bloco wiki do manifesto; módulo antigo, sem
 * wiki no manifesto, cai na imagem conhecida do slug. Módulo
 * desconhecido sem imagem não ganha print genérico.
 */
function wikiPrintDoModulo(array $moduleRow): ?array
{
    $slug = trim((string)($moduleRow['slug'] ?? ''));
    $manifest = json_decode((string)($moduleRow['manifest_json'] ?? ''), true);
    if (!is_array($manifest)) $manifest = (array)($moduleRow['manifest'] ?? []);
    $wiki = is_array($manifest['wiki'] ?? null) ? $manifest['wiki'] : [];
    $imagem = is_array($wiki['imagem'] ?? null) ? $wiki['imagem'] : [];
    $arquivo = preg_replace('/\.png$/', '',
        basename(trim((string)($imagem['arquivo'] ?? '')))) ?? '';
    $fonte = 'manifesto';
    if (!isset(wikiImagens()[$arquivo])) {
        $arquivo = wikiImagemMapaModulos()[$slug] ?? '';
        $imagem = [];
        $fonte = 'conhecida';
    }
    if ($arquivo === '' || wikiImagemArquivo($arquivo) === null) return null;
    $marcacoes = [];
    foreach ((array)($imagem['marcacoes'] ?? []) as $marcacao) {
        $texto = trim((string)(is_array($marcacao)
            ? ($marcacao['texto'] ?? $marcacao['titulo'] ?? '') : $marcacao));
        if ($texto !== '') $marcacoes[] = mb_substr($texto, 0, 200);
        if (count($marcacoes) >= 8) break;
    }
    $legenda = mb_substr(trim((string)($imagem['legenda'] ?? '')), 0, 300);
    return [
        'nome' => $arquivo,
        'url' => wikiImagemUrl($arquivo),
        'legenda' => $legenda !== '' ? $legenda : wikiImagemLegenda($arquivo),
        'tipo' => in_array(($imagem['tipo'] ?? ''), ['captura-real', 'ilustracao'], true)
            ? (string)$imagem['tipo'] : wikiImagemTipo($arquivo),
        'marcacoes' => $marcacoes,
        'fonte' => $fonte,
    ];
}

/** Capturas reais do app que ilustram o módulo (galeria da Wiki). */
function wikiImagensDoModulo(string $slug): array
{
    if ($slug === 'mapos-entregas') {
        return ['app-entregador-inicio', 'app-entregador-corrida',
            'app-entregador-devolucao', 'app-entregador-perfil'];
    }
    $principal = wikiImagemDoModulo($slug);
    return $principal !== '' ? [$principal] : [];
}

/** Nome de exibição dos módulos da Wiki (slug => nome). */
function wikiNomesModulos(): array
{
    return [
        'mapos-bancada' => 'Bancada do Técnico',
        'mapos-compras' => 'Compras',
        'mapos-entregas' => 'Entregas e Delivery',
        'mapos-equipamentos' => 'Equipamentos',
        'mapos-etiquetas' => 'Gerenciador de Impressões',
        'mapos-faturamento' => 'Faturamento e Financeiro',
        'mapos-importar-exportar' => 'Importar / Exportar',
        'mapos-integracoes-externas' => 'Integrações Externas',
        'mapos-inventario-auditoria' => 'Inventário e Auditoria',
        'mapos-orcamentos' => 'Orçamentos',
        'mapos-pagar-depois' => 'Crediário do Cliente',
        'mapos-pdv' => 'PDV / Frente de Caixa',
        'mapos-pedidos-trocas' => 'Pedidos, Insumos & Trocas',
        'mapos-relatorios' => 'Relatórios Avançado',
        'mapos-site' => 'Site',
        'mapos-topbar-relogio' => 'Relógio & Previsão do Tempo',
        'mapos-tutorial' => 'Tutorial',
        'mapos-tv-corporativa' => 'TV Corporativa',
        'painel-ddns' => 'DDNS',
        'mapos-multifiliais' => 'Multifiliais',
        'mapos-precos-estoque' => 'Preços e Estoque',
        'mapos-franquia' => 'Franquia',
        'mapos-rh' => 'RH',
        'mapos-contratos' => 'Contratos',
        'painel-pm-store' => 'PM Store',
    ];
}

/**
 * Artigos da Wiki do Painel: todos os recursos do Core, agrupados
 * por assunto, com casos de uso. Texto curto e direto.
 */
function wikiArtigosPainel(): array
{
    $a = static fn(string $slug, string $titulo, string $categoria, string $resumo,
        string $onde, array $recursos, array $casos = [], array $config = [],
        array $atencao = [], string $imagem = ''): array => [
        'slug' => 'wiki-painel-' . $slug, 'titulo' => $titulo,
        'categoria' => $categoria, 'fonte' => 'Painel', 'resumo' => $resumo,
        'onde' => $onde, 'recursos' => $recursos, 'casos' => $casos,
        'configuracoes' => $config, 'atencao' => $atencao, 'imagem' => $imagem,
        'imagens' => $imagem !== '' ? [$imagem] : [],
    ];
    $r = static fn(string $titulo, string $texto): array =>
        ['titulo' => $titulo, 'texto' => $texto];
    $c = static fn(string $titulo, array $passos): array =>
        ['titulo' => $titulo, 'passos' => $passos];

    return [
        $a('visao-geral', 'O que é o Painel Master', 'Começando',
            'O Painel cuida dos módulos extras das suas bases. Cada recurso é um módulo: instala só o que usa, atualiza sem mexer no resto.',
            'Menu lateral do Painel',
            [
                $r('Painel, base e módulo', 'O Painel é o cérebro. A base é o sistema da loja (hoje o MapOS). Cada recurso extra é um módulo instalado dentro da base pelo Painel.'),
                $r('Módulo não fala direto com a base', 'Tudo passa pelo Painel: dados, arquivos e banco. O módulo nem sabe a senha da sua base, e atualizar a base não apaga os módulos.'),
                $r('Várias lojas num lugar só', 'Cadastre quantas bases quiser — loja, filial ou cliente — e gerencie os módulos de todas daqui.'),
                $r('PC e celular', 'Funciona nos dois e dá pra instalar como aplicativo, do lado do app da base.'),
                $r('Wiki e tutorial', 'Esta Wiki explica cada recurso. Dentro da base, o botão ? de cada módulo abre a ajuda dele, e o Tutorial mostra a tela passo a passo.'),
            ],
            [
                $c('Começar do zero', ['Cadastre a base em Ambientes e teste a conexão.', 'Importe os módulos em Módulos.', 'Confirme em quais bases instalar.', 'Abra a base: os recursos aparecem no menu Extras.']),
            ], [], [], 'painel-wiki'),

        $a('ambientes', 'Ambientes: suas bases', 'Bases',
            'Aqui ficam as bases cadastradas, com o estado da conexão de cada uma.',
            'Menu Ambientes',
            [
                $r('Qualquer ambiente', 'MapOS, Site Pro, Franquia ou qualquer outro sistema/site (genérico). No genérico, baixe o arquivo integrador, suba na raiz do ambiente e clique em Verificar pela URL: o Painel procura o arquivo e confere a assinatura, sem a chave trafegar.'),
                $r('Site conectado ao MapOS', 'No card do site, escolha qual MapOS ele usa, confira os módulos marcados e clique em Conectar: o Painel instala no MapOS o que falta, grava o vínculo no site e sincroniza empresa e pedidos.'),
                $r('Card da base', 'Mostra versão, estado, credencial, backup e último teste. Se a versão do Painel na base for diferente da daqui, ele evidencia.'),
                $r('Base sem módulos', 'Base ainda sem nenhum módulo fica recolhida no card "Bases sem módulos", com filtro e busca. Continua selecionável pra instalar o primeiro.'),
                $r('Restaurar originais', 'Volta arquivos da base ao original da versão dela, sempre com backup antes e restauração possível.'),
                $r('Modo de fábrica', 'Análise arquivo a arquivo contra a versão exata da base, só administrador, com confirmação forte e backup. Nunca toca em senha, banco nem uploads.'),
            ],
            [
                $c('Segunda loja', ['Cadastre a nova base em Ambientes.', 'Teste a conexão.', 'Em Módulos, instale em várias bases de uma vez marcando as duas.']),
            ]),

        $a('modulos-instalar', 'Instalar e atualizar módulos', 'Módulos',
            'Um botão só: você manda o arquivo e o Painel descobre o que é.',
            'Menu Módulos',
            [
                $r('Botão único de importar', 'Aceita atualização do Painel, módulo novo ou pacote com vários, vários arquivos de uma vez. Ele identifica pelo conteúdo, não pelo nome do arquivo.'),
                $r('Confirmar nas bases', 'Ao importar, um modal pergunta em quais bases aplicar. Bases que já têm o módulo vêm marcadas e no topo. Dá pra renomear o nome de exibição.'),
                $r('Instalar em várias bases', 'Marca módulos e bases de uma vez, com atalho pras bases sem módulos, e instala tudo numa leva só mostrando o andamento.'),
                $r('Ordem certa', 'O Painel atualiza primeiro, os módulos depois, em sequência — independente da ordem dos arquivos. Se o Painel falhar, módulo compatível com a versão atual instala mesmo assim.'),
                $r('Não cancela no meio', 'Perdeu a conexão ou fechou a tela, a instalação continua no servidor. Ao reabrir, mostra o andamento e o resultado, sem duplicar.'),
                $r('Controle de versão', 'Versão antiga é bloqueada antes de extrair. Mesma versão já instalada não vira pendência: só aparece pendente quando a versão nova é maior que a da base.'),
                $r('Conferência de arquivos', 'Depois de instalar, o Painel confere os arquivos gravados na base. Se algo divergir, o card avisa e o modal oferece de novo.'),
                $r('Segurança na instalação', 'Por padrão instala direto e registra no console. Dá pra exigir confirmação em Administração: nunca, uma vez por leva ou por módulo.'),
                $r('Console de importação', 'Histórico do que foi importado e instalado, mais recentes no topo, com Mostrar mais.'),
            ],
            [
                $c('Atualizar tudo', ['Importe os arquivos novos de uma vez.', 'Confira as bases marcadas no modal.', 'Confirme e acompanhe pela barra do rodapé.', 'Se fechar a tela, reabra: o resultado continua lá.']),
                $c('Base nova sem nada', ['Abra o card Bases sem módulos.', 'Toque em Instalar módulos nestas bases.', 'Marque os módulos e confirme.']),
            ], [], [], 'painel-modulos'),

        $a('modulos-gerenciar', 'Ativar, desativar e desinstalar', 'Módulos',
            'Cada módulo vive por base: o que vale pra uma loja não mexe na outra.',
            'Menu Módulos, card de cada base',
            [
                $r('Card resumido', 'Módulos ficam dentro do card da base, resumidos; o detalhe abre ao expandir. Busca e filtro ajudam quando a lista cresce.'),
                $r('Desativar', 'Esconde tudo do módulo dentro da base, sem apagar dados. Reativar volta como estava.'),
                $r('Desinstalar', 'Remove as interações do módulo das bases, com backup e registro. Excluir do catálogo pede confirmação forte.'),
                $r('Dependência', 'Módulo que depende de outro (ex.: Bancada depende de Pedidos) não instala sozinho nem deixa o outro órfão. O card mostra "Depende de".'),
                $r('Atualização pendente', 'A barra fixa do rodapé mostra instalações em andamento e atualizações esperando confirmação. Toque pra ver.'),
            ],
            [
                $c('Pausar um módulo numa loja', ['Abra o card da base em Módulos.', 'Desative o módulo só naquela base.', 'Ele some da base sem apagar dados; reative quando quiser.']),
                $c('Remover de vez', ['Desinstale das bases marcadas.', 'Confira o backup registrado.', 'Se não for usar mais, exclua do catálogo com a confirmação forte.']),
            ]),

        $a('configuracoes-permissoes', 'Configurações e permissões dos módulos', 'Módulos',
            'Configuração de módulo não fica espalhada: tudo numa tela só, dentro da base.',
            'Na base: Extras → Config. do Painel',
            [
                $r('Tela única agrupada', 'Um grupo recolhível por módulo, seções dentro, busca única e Salvar tudo fixo salvando só o que mudou.'),
                $r('Wiki do módulo', 'Dentro do grupo de cada módulo fica a Wiki dele: recursos, casos de uso e configurações.'),
                $r('Permissões num lugar só', 'Quem vê e usa cada módulo, por grupo da base, numa matriz única. Sem permissão, o item some do menu e a tela nega.'),
                $r('Administrador nunca fica fora', 'Admin da base passa sempre, sem depender de permissão de grupo.'),
                $r('Só admin altera', 'Configuração de módulo só administrador da base muda, com registro de quem alterou.'),
                $r('Relatórios centralizados', 'Com o módulo Relatórios instalado e a opção ligada, os relatórios dos outros módulos moram só lá.'),
            ],
            [
                $c('Liberar um módulo pra equipe', ['Abra Extras → Config. do Painel.', 'No grupo Permissões, marque o grupo da equipe no módulo.', 'Salve. O item aparece no menu Extras pra esse grupo.']),
                $c('Ajustar vários módulos de uma vez', ['Use a busca pra achar o que procura.', 'Altere nos grupos que abriram.', 'Toque em Salvar tudo: só o que mudou é gravado.']),
            ], [], [], 'configuracoes-modulo'),

        $a('financeiro-saas', 'Financeiro do Painel (vender o acesso)', 'Financeiro',
            'Pra quem vende o acesso ao sistema como serviço. Quem usa só na própria loja pode desligar.',
            'Menu Financeiro e Administração',
            [
                $r('Preço por módulo', 'Cobrança por dia, mês, ano ou única, por módulo ou base, com créditos e extrato.'),
                $r('Inadimplência', 'Quem não pagou ou ficou sem créditos fica com o módulo ou a base inacessível, com tela pedindo contato. Pagou, volta sozinho.'),
                $r('Mensagem editável', 'Texto, nome do contato e telefone com link de WhatsApp configuráveis.'),
                $r('Desligável', 'O controle financeiro pode ser desligado por completo em Administração.'),
            ],
            [
                $c('Cliente atrasou', ['O acesso dele bloqueia sozinho no vencimento.', 'Ele vê a mensagem com seu contato.', 'Regularizou, libere e o acesso volta.']),
            ], [], ['Crédito é manual: ainda não há gateway de pagamento ligado.']),

        $a('backups', 'Backups', 'Segurança',
            'Backup do Painel com conferência, download e restauração.',
            'Menu Backups',
            [
                $r('Criar e baixar', 'Guarda usuários, bases, módulos, configurações e financeiro num arquivo com checksum. Baixe uma cópia pra fora do servidor.'),
                $r('Conferir', 'Valida o arquivo sem restaurar nada.'),
                $r('Restaurar', 'Só Super Admin, com senha e confirmação. Antes, cria um backup do estado atual pra desfazer.'),
                $r('Retenção', 'Mantém os backups recentes e apaga os velhos automaticamente.'),
                $r('Backup antes de mexer', 'Nenhum arquivo da base é alterado por módulo sem backup registrado e restauração possível.'),
            ],
            [
                $c('Trocar de servidor', ['Crie um backup e baixe.', 'Instale o Painel no servidor novo com a mesma chave do config.php.', 'Restaure o backup. Sem a mesma chave, as credenciais guardadas não abrem.']),
            ]),

        $a('usuarios-seguranca', 'Usuários, senha e 2FA', 'Segurança',
            'Quem entra no Painel e com qual poder.',
            'Menu Usuários e Minha conta',
            [
                $r('Perfis', 'Super Admin faz tudo. Administrador opera o Painel. Operador usa o dia a dia. Auditor só consulta. O menu segue o perfil.'),
                $r('Editar usuário', 'Nome, e-mail, perfil, ativar/desativar e redefinir senha. Desativado não entra. Ninguém rebaixa o último Super Admin.'),
                $r('2FA e sessões', 'Ative o segundo fator em Minha conta e veja onde sua conta está logada, encerrando o que não reconhecer.'),
                $r('Recuperar senha', 'Link vale 1 hora e só uma vez. Se o e-mail não sair, o Super Admin gera o link em Usuários.'),
                $r('Chaves dos módulos', 'Cada módulo instalado recebe uma chave própria pra falar com o Painel, assinada e com proteção contra repetição. Desinstalar revoga.'),
                $r('Auditoria', 'Quem instalou, alterou e faturou o quê, com filtro, paginação e exportação.'),
            ],
            [
                $c('Funcionário novo', ['Crie o usuário com o perfil certo.', 'Peça pra ele ativar o 2FA em Minha conta.', 'Na base, libere os módulos dele nas Permissões.']),
            ]),

        $a('administracao-sistema', 'Administração, sistema e velocidade', 'Painel',
            'Ajustes do próprio Painel e diagnóstico rápido.',
            'Menus Administração, Sistema e Banco e Velocidade',
            [
                $r('Tema e identidade', 'Tema escuro por padrão, escolha salva. Identidade na barra superior e créditos no rodapé.'),
                $r('ID do Painel', 'Identificador único pra suporte, visível em Administração.'),
                $r('App de atualização (Windows)', 'Baixa em Administração: verifica e atualiza pacotes com conferência e backup, sem precisar de administrador do Windows.'),
                $r('Teste de velocidade', 'Mede latência e tempo das bases, com histórico. Só administrador.'),
                $r('Sistema e Banco', 'Estado do Painel, banco local e informações pra diagnóstico.'),
                $r('Telemetria', 'Desligada por padrão. Ligada com seu consentimento, conta só quantas instalações e qual sistema — sem dado da empresa.'),
                $r('API de conexão', 'Chave própria com permissões, validade e revogação pra outro sistema falar com o Painel.'),
            ], [], [], ['O app de atualização ainda não tem assinatura digital: o Windows pode pedir confirmação ao abrir.']),

        $a('ddns-resumo', 'DDNS: endereço fixo pra servidor local', 'Painel',
            'Servidor na loja com IP que muda ganha endereço fixo pra acessar de fora.',
            'Menu DDNS e Wiki do módulo DDNS',
            [
                $r('Um lugar por local', 'Cada local tem domínio, chave própria, IP atual e última atualização. Quem atualiza o IP é o roteador.'),
                $r('Card pronto pro roteador', 'URL, usuário e chave pra colar na configuração de DDNS personalizado do roteador, copiar com um clique.'),
                $r('Subdomínio por lugar', 'Arquivo simples pra pasta do subdomínio redirecionar pro IP atual, com porta e caminho configuráveis.'),
            ]),

        $a('casos-uso', 'Casos de uso do dia a dia', 'Casos de uso',
            'Situações reais e o caminho mais curto pra cada uma.',
            'Wiki',
            [
                $r('Loja nova', 'Base cadastrada, módulos instalados em uma leva, permissões liberadas e backup criado.'),
                $r('Atualização mensal', 'Importar tudo de uma vez, Painel primeiro, acompanhar pelo rodapé e conferir o console.'),
                $r('Algo quebrou depois de atualizar', 'Confira o card da base e o console; restaure o backup do arquivo alterado ou desative o módulo sem apagar dados.'),
                $r('Vender o sistema pra outra loja', 'Base nova, módulos escolhidos, preço no Financeiro e bloqueio automático por inadimplência.'),
            ],
            [
                $c('Módulo novo numa loja só', ['Importe o arquivo.', 'No modal, deixe marcada só aquela base.', 'Confirme. As outras lojas não mudam.']),
                $c('Equipe não vê um módulo', ['Confira as Permissões na central da base.', 'Confira se o módulo está ativo naquela base.', 'Administrador sempre vê: teste com admin pra separar permissão de instalação.']),
            ]),
    ];
}


/**
 * Bloco "wiki" do manifesto do módulo, normalizado. É a fonte que
 * alimenta a Wiki do Painel, a Wiki nas configurações da base e a
 * Wiki automática/detalhe da PM Store — módulo novo declara uma
 * vez no manifesto e aparece completo nos três lugares.
 * Formato: {resumo, onde, recursos:[{titulo,texto}],
 * casos:[{titulo,passos:[]}], configuracoes:[], atencao:[],
 * imagem:{arquivo, legenda, tipo, marcacoes:[]}}.
 * Retorna [] quando o manifesto não declara wiki utilizável.
 */
function wikiManifestoNormalizar(?array $moduleRow): array
{
    if ($moduleRow === null) return [];
    $manifest = json_decode((string)($moduleRow['manifest_json'] ?? ''), true);
    if (!is_array($manifest)) $manifest = (array)($moduleRow['manifest'] ?? []);
    $wiki = is_array($manifest['wiki'] ?? null) ? $manifest['wiki'] : [];
    if ($wiki === []) return [];
    $textos = static function ($itens, int $limite): array {
        $saida = [];
        foreach ((array)$itens as $item) {
            $texto = trim((string)(is_array($item)
                ? ($item['texto'] ?? $item['titulo'] ?? '') : $item));
            if ($texto !== '') $saida[] = mb_substr($texto, 0, 600);
            if (count($saida) >= $limite) break;
        }
        return $saida;
    };
    $recursos = [];
    foreach ((array)($wiki['recursos'] ?? []) as $item) {
        if (!is_array($item)) continue;
        $titulo = trim((string)($item['titulo'] ?? ''));
        if ($titulo === '') continue;
        $recursos[] = ['titulo' => mb_substr($titulo, 0, 160),
            'texto' => mb_substr(trim((string)($item['texto'] ?? '')), 0, 1200)];
        if (count($recursos) >= 30) break;
    }
    $casos = [];
    foreach ((array)($wiki['casos'] ?? []) as $caso) {
        if (!is_array($caso)) continue;
        $titulo = trim((string)($caso['titulo'] ?? ''));
        $passos = $textos($caso['passos'] ?? [], 12);
        if ($titulo !== '' && $passos !== []) {
            $casos[] = ['titulo' => mb_substr($titulo, 0, 200), 'passos' => $passos];
        }
        if (count($casos) >= 20) break;
    }
    $imagem = is_array($wiki['imagem'] ?? null) ? $wiki['imagem'] : [];
    $arquivo = trim((string)($imagem['arquivo'] ?? ''));
    $arquivo = preg_replace('/\.png$/', '', basename($arquivo)) ?? '';
    if (!isset(wikiImagens()[$arquivo])) $arquivo = '';
    $saida = [
        'resumo' => mb_substr(trim((string)($wiki['resumo'] ?? '')), 0, 1200),
        'onde' => mb_substr(trim((string)($wiki['onde'] ?? '')), 0, 600),
        'recursos' => $recursos,
        'casos' => $casos,
        'configuracoes' => $textos($wiki['configuracoes'] ?? [], 30),
        'atencao' => $textos($wiki['atencao'] ?? [], 20),
        'imagem' => $arquivo,
        'imagem_legenda' => mb_substr(trim((string)($imagem['legenda'] ?? '')), 0, 300),
        'imagem_tipo' => in_array(($imagem['tipo'] ?? ''), ['captura-real', 'ilustracao'], true)
            ? (string)$imagem['tipo'] : '',
        'marcacoes' => $textos($imagem['marcacoes'] ?? [], 8),
    ];
    return ($saida['resumo'] !== '' || $recursos !== [] || $casos !== [])
        ? $saida : [];
}

/**
 * Artigo da Wiki de um módulo: conteúdo curado + ajuda/permissões/
 * relatórios do manifesto quando a linha do módulo é conhecida.
 */
function wikiArtigoModulo(string $slug, ?array $moduleRow = null): ?array
{
    $conteudos = function_exists('wikiConteudoModulos') ? wikiConteudoModulos() : [];
    $nomes = wikiNomesModulos();
    // Manifesto manda: wiki declarada no módulo alimenta Painel,
    // configurações e PM Store; curadoria do Core é o reserva
    // p/ módulo ainda não importado/atualizado nesta base.
    $doManifesto = wikiManifestoNormalizar($moduleRow);
    if ($doManifesto !== []) {
        $c = $doManifesto;
    } elseif (!isset($conteudos[$slug]) && $moduleRow === null) {
        return null;
    } elseif (!isset($conteudos[$slug]) && $moduleRow !== null
            && function_exists('pmstoreWikiArtigo')) {
        return pmstoreWikiArtigo($moduleRow);
    } else {
        $c = $conteudos[$slug] ?? [];
    }
    $titulo = $nomes[$slug]
        ?? (string)($moduleRow['display_name'] ?? $moduleRow['name'] ?? $slug);
    $recursos = [];
    foreach ((array)($c['recursos'] ?? []) as $item) {
        if (is_array($item) && trim((string)($item['titulo'] ?? '')) !== '') {
            $recursos[] = ['titulo' => (string)$item['titulo'],
                'texto' => (string)($item['texto'] ?? '')];
        }
    }
    // Sem conteúdo curado, a ajuda do manifesto vira os recursos.
    if ($recursos === [] && $moduleRow !== null
            && function_exists('moduleAjudaNormalizar')) {
        foreach ((array)(moduleAjudaNormalizar($moduleRow)['secoes'] ?? []) as $secao) {
            $recursos[] = ['titulo' => (string)$secao['titulo'],
                'texto' => implode(' ', array_map('strval', (array)$secao['itens']))];
        }
    }
    return [
        'slug' => 'wiki-modulo-' . $slug,
        'modulo_slug' => $slug,
        'titulo' => $titulo,
        'categoria' => 'Módulos',
        'fonte' => 'Módulo',
        'resumo' => (string)($c['resumo'] ?? ($moduleRow['description'] ?? '')),
        'onde' => (string)($c['onde'] ?? ''),
        'recursos' => $recursos,
        'casos' => array_values((array)($c['casos'] ?? [])),
        'configuracoes' => array_values(array_map('strval', (array)($c['configuracoes'] ?? []))),
        'atencao' => array_values(array_map('strval', (array)($c['atencao'] ?? []))),
        'imagem' => ($c['imagem'] ?? '') !== '' ? (string)$c['imagem']
            : wikiImagemDoModulo($slug),
        'imagens' => wikiImagensDoModulo($slug),
        'imagem_tipo' => ($c['imagem_tipo'] ?? '') !== ''
            ? (string)$c['imagem_tipo']
            : wikiImagemTipo(wikiImagemDoModulo($slug)),
        'imagem_legenda' => ($c['imagem_legenda'] ?? '') !== ''
            ? (string)$c['imagem_legenda']
            : wikiImagemLegenda(wikiImagemDoModulo($slug)),
        'marcacoes' => array_values((array)($c['marcacoes'] ?? [])),
        'fonte_dados' => $doManifesto !== [] ? 'manifesto' : 'curadoria',
    ];
}

/** Todos os artigos da Wiki (Painel + módulos conhecidos). */
function wikiArtigos(?LocalDbAdapter $db = null): array
{
    $artigos = wikiArtigosPainel();
    $linhas = [];
    if ($db !== null) {
        try {
            foreach (coreDbAll($db, 'SELECT * FROM ext_modules') as $row) {
                $linhas[(string)$row['slug']] = $row;
            }
        } catch (Throwable $e) {}
    }
    $slugs = array_keys(wikiNomesModulos());
    foreach (array_keys($linhas) as $slug) {
        if (!in_array($slug, $slugs, true)) $slugs[] = $slug;
    }
    foreach ($slugs as $slug) {
        $artigo = wikiArtigoModulo($slug, $linhas[$slug] ?? null);
        if ($artigo !== null) $artigos[] = $artigo;
    }
    return $artigos;
}

function wikiCategorias(array $artigos): array
{
    $cats = [];
    foreach ($artigos as $a) $cats[(string)$a['categoria']] = true;
    return array_keys($cats);
}

function wikiTextoArtigo(array $a): string
{
    $partes = [$a['titulo'], $a['categoria'], $a['resumo'], $a['onde']];
    foreach ((array)$a['recursos'] as $r) $partes[] = $r['titulo'] . ' ' . $r['texto'];
    foreach ((array)$a['casos'] as $caso) {
        $partes[] = $caso['titulo'] . ' ' . implode(' ', (array)$caso['passos']);
    }
    $partes[] = implode(' ', (array)$a['configuracoes']);
    $partes[] = implode(' ', (array)$a['atencao']);
    return implode("\n", array_map('strval', $partes));
}

/** Busca na Wiki (sem acento/caixa), com filtro de categoria. */
function wikiBuscar(?LocalDbAdapter $db, string $busca, string $categoria = ''): array
{
    $artigos = wikiArtigos($db);
    if ($categoria !== '') {
        $artigos = array_values(array_filter($artigos,
            static fn(array $a): bool => $a['categoria'] === $categoria));
    }
    $busca = trim($busca);
    if ($busca === '') return ['total' => count($artigos), 'itens' => $artigos];
    $agulha = painelDocsNormalizar($busca);
    $achados = [];
    foreach ($artigos as $a) {
        $texto = painelDocsNormalizar(wikiTextoArtigo($a));
        $pos = mb_strpos($texto, $agulha);
        if ($pos === false) continue;
        $a['_titulo_bate'] = str_contains(
            painelDocsNormalizar((string)$a['titulo']), $agulha) ? 0 : 1;
        $achados[] = $a;
    }
    usort($achados, static fn(array $x, array $y): int =>
        $x['_titulo_bate'] <=> $y['_titulo_bate']);
    foreach ($achados as &$a) unset($a['_titulo_bate']);
    unset($a);
    return ['total' => count($achados), 'itens' => $achados];
}

function wikiObter(?LocalDbAdapter $db, string $slug): ?array
{
    foreach (wikiArtigos($db) as $a) {
        if ($a['slug'] === $slug) return $a;
    }
    return null;
}

/**
 * Wiki do módulo p/ a central de configurações na base: mesmo
 * conteúdo da Wiki do Painel, com a captura já em URL absoluta
 * quando a URL pública do Painel é conhecida.
 */
function wikiModuloPayload(array $moduleRow, string $painelBaseUrl = ''): array
{
    $slug = (string)($moduleRow['slug'] ?? '');
    $artigo = wikiArtigoModulo($slug, $moduleRow);
    if ($artigo === null) return [];
    $artigo['imagem_url'] = $artigo['imagem'] !== ''
        ? wikiImagemUrl((string)$artigo['imagem'], $painelBaseUrl) : '';
    if (($artigo['imagem_legenda'] ?? '') === '') {
        $artigo['imagem_legenda'] = wikiImagemLegenda((string)$artigo['imagem']);
    }
    $artigo['imagens'] = [];
    foreach (wikiImagensDoModulo($slug) as $nome) {
        $artigo['imagens'][] = ['nome' => $nome,
            'url' => wikiImagemUrl($nome, $painelBaseUrl),
            'legenda' => wikiImagemLegenda($nome),
            'tipo' => wikiImagemTipo($nome),
            'marcacoes' => $nome === ($artigo['imagem'] ?? '')
                ? array_values((array)($artigo['marcacoes'] ?? [])) : []];
    }
    return $artigo;
}
