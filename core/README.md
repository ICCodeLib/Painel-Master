# Painel Master V1.10.1m — Módulo Core (Bootstrap 5.3 + SQLite Local / MySQLi)

**Autor/Criador:** Edgar Meireles · Licença MIT · https://github.com/ICCodeLib/-Map-OS---Painel-Extra

> Codinome do projeto: **Painel Master V1.10.15m** (documento completo em `docs/PAINEL-MASTER-V1.10.15M.md`). Versão interna do código do Core: v1.10.15, para **PHP 8.2 ou superior**.

Pacote do **Módulo Core PAINEL Master v1.10.15 (PHP 8.2+)** (**Licença MIT**). Os módulos (integradores, extras e recursos como PDV, Pedidos, Bancada, Equipamentos, Importar/Exportar e o Exemplo Mínimo) são importados pelo botão único **Importar / Atualizar**, individualmente ou em pacote. Documentação: [`docs/README.md`](docs/README.md).

## Novidades na v1.10.15

- **Print do módulo no card expandido**: em Módulos, ao expandir o card aparece a imagem da Wiki declarada no manifesto (legenda e marcações numeradas, clique amplia). A imagem só carrega ao expandir; módulo antigo sem wiki no manifesto usa a imagem conhecida dele, e módulo sem imagem não ganha print genérico.

## Novidades na v1.10.14

- **Conectar site num modal só, sem token na tela**: endereço, MapOS, módulos, produtos e resultado no mesmo modal (Módulos, Ambientes e editar). O Painel pareia sozinho — mesmo servidor grava direto achando a pasta vizinha; outro servidor, arquivo integrador baixado no modal e localizado pela URL, sem editar nada. Token invisível p/ o usuário.
- **Pro óbvio na tela inicial**: selo Pro ativo/desligado e botão **Ativar Pro** (modal, com chave comprada ou PM Store).

## Novidades na v1.10.13

- **Token do site na própria tela**: no card da base (Módulos), em Ambientes e no editar, o token aparece numa caixa com **Copiar token**, **Copiar linha do config**, **Testar agora** e **Conectar e sincronizar** — sem sair da tela nem caçar botão Revelar. O resultado volta p/ mesma tela, com o card aberto. Se o site estiver no **mesmo servidor** do Painel, o Painel grava o token direto no `config/config.php` dele (com backup), sem copiar/colar.

## Novidades na v1.10.12

- **Importar produtos do site ao vincular o MapOS**: no Conectar ao MapOS, opção marcada p/ importar o catálogo do site (28 produtos, variantes, preços, peso, categoria e SKU) p/ o MapOS escolhido, sem duplicar (dedupe pelo SKU) e com mapeamento site↔MapOS guardado e devolvido ao site.

- **PM Store: cotas de uso dos módulos** — vender por cota: **1 cota = módulo em 1 MapOS/base, 2 cotas em 2 bases**. Admin da loja marca "Vender por cota" e o preço da cota no produto; cliente compra quantas cotas quiser, saldo em Minhas compras (disponíveis/em uso/bases), instalar consome 1, desinstalar libera, sem cota bloqueia base nova com aviso. Instalação antiga vira legado sem consumir saldo. PM Store **1.1.4**.

## Novidades na v1.10.10

- **Ambientes genéricos**: nem tudo é MapOS. Cadastro por tipo (Genérico, MapOS, Site Pro, Franquia); no genérico o Painel gera o **arquivo integrador** criptografado/assinado com chave de acesso — baixe, suba na raiz do ambiente e clique em **Verificar pela URL**: o Painel procura o arquivo, confere a assinatura (a chave nunca trafega) e mostra versão/capacidades/último contato. Renovar invalida o arquivo antigo; revogar corta.
- **Site conectado ao MapOS em poucos cliques**: no card do site, escolha qual MapOS ele usa (automático se houver um só), confira os módulos marcados (Pedidos, Site, Orçamentos, Integrações/pagamentos, TV/campanhas, Financeiro, Crediário…) e clique em **Conectar**: instala no MapOS o que falta e está no catálogo, grava o vínculo no site, testa e sincroniza empresa/pedidos. Checklist mostra o que já está pronto.

## Novidades na v1.10.9

- **Celular: texto dentro dos cards** — em Ambientes (Site Pro/Franquia) e nas demais tabelas, cada célula empilha os blocos um abaixo do outro, selo e botão quebram linha e nada sai fora do card nem rola para o lado.

## Novidades na v1.10.8

- **Site Pro como módulo base importável**: o ZIP do site (`base.json` tipo `base`, sem `mapos-module.json`) é reconhecido pelo botão único Importar/Atualizar — registra a base em Ambientes, guarda no cofre, gera o token no Painel, vincula à base MapOS e, já conectado, atualiza remotamente com backup e sincroniza empresa/pedidos pelo Core (sem duplicar). Quem tem Painel Pro recebe os recursos Pro novos (ex.: `site-pro`) sem nova licença.

## Novidades na v1.10.6

- **Cofre de pacotes** em Backups: o Painel guarda o ZIP da última versão de cada módulo ao importar/comprar/atualizar (histórico curto com retenção configurável), com baixar, conferir (hash + manifesto), restaurar p/ o catálogo e reinstalar. “Guardar catálogo atual” semeia o cofre com o que já está importado.

- PM Store é **expansão do Painel** (`painel-pm-store`): vive no menu PM Store do Painel, sem instalar tela/menu/arquivo na base. Slug antigo `mapos-pm-store` não instala mais em base (legado só desinstala). Módulos Pro em **1.1.3**.

- Padrão segue 3.2.27.

## Novidades na v1.10.1

- **PM Store completa, integrada ao Painel**: no servidor de quem vende (modo loja) o Super Admin configura o que está à venda — módulos, módulos base, pacotes de créditos e serviços, com preço, período/dias de licença, vigência e publicar/ocultar — e confirma o pagamento manualmente (sem gateway). No Painel de quem compra (modo cliente) dá p/ comprar, inserir créditos na base e atualizar os módulos comprados no próprio Painel. Compra e entrega idempotentes; licença vinculada a 1 servidor e ZIP com vínculo assinado mantidos. Módulos Pro (Multifiliais, Preços e Estoque, Franquia, RH, Contratos e PM Store) na **1.1.1**; módulos padrão seguem 3.2.27. Documento: `docs/PAINEL-MASTER-V1.10.1M.md`.

## Novidades na v1.10.0

- **Licenças e Painel Pro (mesmo fonte, sem 2 versões)**: recursos Pro e módulos licenciados (Multifiliais, Preços e Estoque, Franquia e RH, fora do MIT) ligam por chave vinculada a 1 servidor, por tempo ou vitalícia, com validação de edição por hash e aceitação registrada. Agora o Pro ativa por chave; depois o certificado A1 do titular vira o validador primário (sozinho nunca ativa Pro de outra empresa). Compras serão pela PMStore (loja futura). Módulo novo **Contratos** (prestação de serviços MapOS/Painel, assinatura por link, cobrança recorrente). Documento: `docs/PAINEL-MASTER-V1.10.0M.md` e `docs/LICENCAS-E-VALIDACAO.md`.

## Novidades na v1.8.30

- **Quatro módulos novos (3.2.26)**: **Multifiliais** (matriz manda, filial opera: estoque/faturamento por loja e consolidado, transferências, compra centralizada, metas, fechamento), **Preços e Estoque** (tabelas por filial/cliente, alteração em massa com prévia, foto/campos do produto, fornecedores, reposição, custo e custo médio), **Franquia** (matrizes/filiais agrupadas, contratos, royalties/fundo, padrões, expansão; portal `franquia.php` com login próprio, também módulo base) e **RH** (ficha com foto, admissão, ponto, férias, advertências, documentos, holerite ligado ao Financeiro). Gráficos interativos e Wiki atualizada. Documento: `docs/PAINEL-MASTER-V1.8.30M.md`.
- **Wiki com capturas reais do Master Entregas**: início, corrida, devolução e perfil em modo escuro, com marcação no que importa, no artigo de Entregas da Wiki e nas configurações do módulo. Dados pessoais trocados por genéricos. Documento: `docs/PAINEL-MASTER-V1.8.29M.md`.

## Novidades na v1.8.28

- **Entregas/APK 3.2.25 — concluir de verdade + rota**: causa do "não conclui" era o app mandar foto/assinatura/forma aninhadas e o Painel ler só o topo (foto sumia, 422; já-pago virava dinheiro). Backend aceita os dois formatos e o app manda plano. Concluir vai automaticamente p/ a próxima da rota; entregador troca manualmente a atual/próxima; mapa com todas as paradas numeradas ao aceitar a rota; cliente só é avisado quando a entrega dele é a atual/próxima **e** foi marcada iniciada (uma vez). Fila offline idempotente, sem descartar conclusão com erro. Documento: `docs/PAINEL-MASTER-V1.8.28M.md`.

## Novidades na v1.8.6

- **PDV**: estado do caixa consultável (atualizar mantém o turno; PDV fechado não abre sozinho), abertura com malote opcional + fundo de troco e número do caixa automático das configurações (troca recusada no servidor), fechar exige senha do operador ou de admin (auditoria). Importar OS registra descrição do serviço; garantia só leitura.
- **TV ↔ PDV**: cada ação do caixa (chamar cliente, supervisor, emergência…) mostra o alerta onde configurar — TV, telas da base (banner vermelho em 80% da tela, confirmar/fechar, expira) e/ou dispositivo. Emergência mostra qual PDV chamou + mensagem padrão configurável.
- Documento: `docs/PAINEL-MASTER-V1.8.6M.md`.

## Novidades na v1.8.5

- **Página de Módulos rápida**: a conferência de arquivos (SHA-256) de cada módulo em cada base não roda mais inteira a cada abertura — resultado guardado, refeito só quando pacote/arquivo muda (ou a cada 5 min); consultas repetidas da tela reaproveitadas. Não era a separação da `lib.php`.
- **Alerta de base pelo estado real**: módulo da base falando com o Painel conta como base online (alerta some e registro se corrige); teste falho antigo sem uso depois vira só "sem confirmação recente", não "offline".
- **ZIP do Painel reconhecido**: .zip interno de build (res.zip do app Android) não transforma mais o Painel em pacote — importar o ZIP do Core funciona renomeado ou em pasta; pacote aninhado também. Card do módulo mostra o tamanho do pacote e o console de importação registra o tamanho do ZIP. Documento: `docs/PAINEL-MASTER-V1.8.6M.md`.

## Novidades na v1.8.4

- **APK do entregador no módulo Entregas**: o arquivo vai dentro do pacote do módulo (baixar em Entregas → Entregadores na base); o Painel só serve o APK do módulo instalado no catálogo, sem cópia solta no Core. Documento: `docs/PAINEL-MASTER-V1.8.4M.md`.

## Novidades na v1.8.3

- **Backend do APK do entregador**: endpoint público `index.php?api=entregador&route=<rota>&base=<installation_id>` (sem chave de módulo; token do entregador), reaproveitando `entregas/app/*` e somando config da marca, cadastro com aprovação, documentos/veículo, recuperar acesso, online/offline, oferta com prazo e recusa, eventos idempotentes da corrida, ganhos calculados no servidor (centavos), mensagens central/cliente, ocorrência, posição em lote offline, Pix com senha, excluir conta e download do APK. Contrato: `docs/APP-ENTREGADOR.md`; documento: `docs/PAINEL-MASTER-V1.8.3M.md`.

## Novidades na v1.8.2

- **Rastreamento em tempo real do entregador**: app envia a posição só durante entrega a caminho (com permissão; pausa/fora de serviço não rastreia), tela Entregas → Mapa ao vivo mostra entregadores, última atualização e alerta de sinal parado, link do cliente mostra posição aproximada e andamento, histórico da rota do dia. Configurável nas configurações do módulo Entregas. Documento: `docs/PAINEL-MASTER-V1.8.2M.md`.
- **Versão real na compatibilidade** (1.8.1): modal não diz mais "requer Painel novo (atual: velho)" depois de atualizar o Core.

## Novidades na v1.8.0

- **Essenciais de todos os módulos + funcionário vinculado ao usuário**: Core fecha o sprint em 1.8.0m e os 17 módulos vão juntos para 3.2.0 (Relógio mantém piso 1.5.25). Permissões por ação semeadas sem trancar uso atual (`seedFrom`) e admin da base passando sempre; funcionário é ficha 1:1 do login da base (cargo/admissão/salário/comissão/holerite/grupo conversando, sem cadastro duplicado); central de configurações numa tela só agrupada e atualizada nas bases ao subir o Core, sem desinstalar. Documento: `docs/PAINEL-MASTER-V1.8.0M.md`; guia item 134.

## Novidades na v1.7.7

- **Site completo**: imagem padrão gerada por tipo de empresa (hero, galeria em recortes, destaques e sobre sem foto própria; botão "Usar imagem padrão do tema" em todo campo de foto), rascunho que não vaza p/ o público + publicar/despublicar/descartar com histórico, compartilhar (copiar link/WhatsApp), aberto agora, formas de pagamento, área de atendimento, garantia, perguntas frequentes, sobre/SEO editáveis, exportar/importar configurações, preço/estoque vivos da base (sob encomenda sem estoque), módulo desativado tira o site do ar, protocolo do orçamento e conversão nos relatórios. Módulos todos em v3.1.4. Documento: `docs/PAINEL-MASTER-V1.7.7M.md`; guia item 133.

## Novidades na v1.7.6

- **Site no padrão do exemplo + galeria + layout**: página pública redesenhada (topo com menu/Área do cliente, chamada grande com foto e preço, serviços em cards, galeria, depoimentos, sobre, mapa, contato), importar imagens p/ biblioteca reaproveitável (capa, legenda, ordem) e editor de layout arrastar e soltar com prévia em tempo real. Central de configurações e permissões numa tela só, agrupada por módulo recolhível com busca e salvar tudo. Módulos todos em v3.1.3. Documento: `docs/PAINEL-MASTER-V1.7.6M.md`; guia item 132.

## Novidades na v1.7.5

- **Site configurando sem erro**: temas da tela alinhados com o Painel (acabou o "tema inválido"), assistente com navegação livre entre passos e Salvar em qualquer passo. Módulos todos em v3.1.2. Documento: `docs/PAINEL-MASTER-V1.7.5M.md`; guia item 131.

## Novidades na v1.7.4

- **Menu sempre por cima**: barra de ações do Faturamento (e lista de sugestões do Pedidos) abaixo do menu da base — com o menu aberto no celular, nada fica por cima dele. Módulos todos em v3.1.1. Documento: `docs/PAINEL-MASTER-V1.7.5M.md`; guia item 130.

## Novidades na v1.7.3

- **App Windows de atualização** (`Painel-Atualizador.exe`, fonte em `atualizador-windows/`, download em Administração): tela pequena com abertura, configuração com senha própria, token por local (criar/revogar em Administração, só hash guardado), confere versão/pacotes pela API `index.php?api=atualizador`, baixa os `.exe` dos módulos conferindo SHA-256, faz backup antes de trocar e pode pedir a atualização do Painel/módulos pelo GitHub configurado. **ID único do Painel** por instalação (visível em Administração, estável entre atualizações, regenerável só por admin com auditoria), usado nas rotas do app e na telemetria consentida. Documento: `docs/PAINEL-MASTER-V1.7.3M.md`; guia item 129.

## Novidades na v1.7.2

- **Backend do módulo Site** (`mapos-site`): rotas `site/*` (estado com tipos/temas/empresa da base/campanhas da TV/catálogo de produtos e serviços p/ selecionar, configurar só admin, status de orçamento, relatórios), página pública completa em `site.php` (slug ou domínio próprio, botão Área do cliente, itens selecionados com imagem/descrição/preço/ordem, campanhas da TV só quando ativas p/ o site, orçamento sem compromisso, mapa, WhatsApp, animações leves com `prefers-reduced-motion`) e API pública `api/site.php`/`index.php?api=site` (dados + orçamento com anti-spam) p/ site em outro domínio. Campanha da TV ganha a marca `destino_site`. Contrato: `docs/SITE-BACKEND.md`; documento: `docs/PAINEL-MASTER-V1.7.2M.md`; guia item 128.

## Novidades na v1.7.1

- Confirmação de risco na instalação de módulo: padrão é **não perguntar** — nem a primeira vez; instala direto e só registra no console/auditoria. Em Administração dá para trocar para confirmar uma vez por leva ou perguntar em cada módulo. Analisador recalibrado: nenhum dos 16 módulos em alto/crítico (Entregas saiu de Alto para Baixo).
- Documento: `docs/PAINEL-MASTER-V1.7.1M.md`.

## Novidades na v1.7.0

- Fecha o sprint: Core 1.7.0m e todos os módulos distribuídos na mesma numeração, 3.1.0 (inclui Tutorial e o DDNS novo). Módulo que mudar sobe junto com os demais a cada geração/sprint, para manter todos iguais.
- Rodapé fixo com instalações em segundo plano e atualizações pendentes; tema leve, sem moldura colorida; auditoria central com filtro por módulo/área, usuário e período.
- Atualização por ZIP ou GitHub (Painel primeiro, módulos já instalados depois), DDNS de vários lugares, bloqueio por inadimplência com contato configurável e atalho para minimizar o PDV.
- Documento: `docs/PAINEL-MASTER-V1.7.0M.md`. A geração anterior segue em `docs/PAINEL-MASTER-V1.6.25M.md`.

## Novidades na v1.6.25

- **Versão única**: `version.txt` é a fonte da versão do produto; `PAINEL_MASTER_VERSION` é o carimbo dela no código (literal de propósito — a guarda de versão lê a constante por regex no ZIP, inclusive em instalações antigas) e `tests/run.php` **falha** se divergirem, idem cabeçalhos, `api/v1.php` (`apiVersion`/`X-API-Version` = versão do produto; o contrato é a rota `v1`, e a API de conexão mantém contrato próprio `conexao-1`), `site.php`, `.htaccess`/`sw.js` (sem versão hardcoded), exemplo de ZIP e constantes dos módulos (TV, Relógio, literais `modulo_versao`).
- **PHP mínimo 8.2** (era 8.5): provado rodando em PHP 8.2.32 — lint do Core (46 PHP) e dos 14 módulos + privado (63 PHP), suíte `tests/` completa e smoke com instalação SQLite + dashboard + `api/v1.php?route=health`. PHP 8.1.34 também passou lint/carga/smoke, mas o piso fica no 8.2 (linha comum em hospedagem compartilhada). `minPhpVersion` dos 14 módulos + privado baixou para 8.2.0 (patch +1 em cada um). **Baixar o piso do Painel não libera base antiga**: os módulos rodam dentro da base, e o MapOS v6 exige PHP alto por conta própria. Documento: `docs/PAINEL-MASTER-V1.6.25M.md`.

## Novidades na v1.6.24

- **Telemetria anônima com consentimento** (opcional, **desligada por padrão**): banner só p/ administrador na primeira vez (Aceitar / Não, obrigado) e opção em **Administração → Telemetria anônima**. Ligada, envia 1x/dia só ID aleatório local, versão do Painel, módulos instalados (nome+versão), tipo de sistema/servidor e versão do PHP — **nunca** URL, IP, empresa, usuários, clientes ou dados da base. Desligar apaga o ID local. Sem endpoint configurado (`telemetry_endpoint`), nada é enviado. O receptor só grava onde o módulo privado de exibição estiver ativo. Explicação completa e contrato: [`docs/TELEMETRIA.md`](docs/TELEMETRIA.md); documento da geração: `docs/PAINEL-MASTER-V1.6.24M.md`; guia item 124.

## Telemetria (transparência)

Este projeto é código aberto e a telemetria é auditável: coleta só com consentimento explícito do administrador, padrão desligado, payload mínimo descrito em [`docs/TELEMETRIA.md`](docs/TELEMETRIA.md) e desligável a qualquer hora em Administração (apaga o ID local). Nenhum dado de empresa, usuário, cliente ou da base é coletado; IP e URL nunca são enviados nem gravados no receptor.

Política de privacidade p/ usuário (entregador, cliente e visitante do site), em linguagem direta: [`docs/POLITICA-DE-PRIVACIDADE.md`](docs/POLITICA-DE-PRIVACIDADE.md) — mesma política na tela do app Master Entregas e na página pública do site (`site.php?privacidade=1`, link sempre no rodapé).

## Novidades na v1.6.23

- **Edição de usuário no Painel** (pedido do Edgar): em **Usuários**, botão de editar por usuário (só Super Admin) abre modal com nome, e-mail, perfil, situação ativo/desativado e redefinição de senha opcional (mínimo 6, com confirmação, sem mostrar a atual). E-mail válido e único, nome obrigatório, CSRF e auditoria do que mudou (sem registrar senha). Proteções: não desativar/rebaixar o último Super Admin ativo, não se auto-desativar nem se auto-rebaixar; usuário desativado não loga e a sessão dele cai no próximo acesso (sessão conferida no banco). Lista com busca e situação. Documento: `docs/PAINEL-MASTER-V1.6.23M.md`; guia item 123.

## Novidades na v1.6.22

- **Teste de velocidade no Painel** (pedido do Edgar): menu Velocidade (só admin) mede latência (média/mínimo), download e upload em Mbps entre o aparelho e o servidor do Painel, com tamanhos adaptativos e teto de 8 MB por requisição, payload descartável sem gravar nada no servidor, tempo de resposta de cada base, classificação boa/regular/fraca, histórico das últimas medições com auditoria, progresso e cancelar. Documento: `docs/PAINEL-MASTER-V1.6.22M.md`; guia item 122.

- **Instalação/atualização não cancela ao fechar a tela ou perder a conexão** (regra do Edgar): importação de Core/módulos, pacote único/múltiplo, aplicar nas bases pelo modal e instalar em bases viram uma fila persistida no servidor (`storage/install-jobs/`), com estado e resultado por item. A tela responde na hora e o processamento segue em segundo plano; se a hospedagem matar o processo, a leva retoma sozinha ao reabrir Módulos, sem duplicar o que já instalou, com banner de andamento (N de M), console e botão "Retomar o que faltou" quando algo falha. Trava única impede duas levas simultâneas (a nova entra na fila). Ordem preservada: Painel primeiro, módulos em sequência. Documento: `docs/PAINEL-MASTER-V1.6.22M.md`; guia item 121.

## Novidades na v1.6.20

- **Ordem de atualização — Painel primeiro, módulos em sequência** (regra do Edgar): na importação múltipla ou pacote único (ZIP com ZIPs dentro), o Core é sempre atualizado antes dos módulos, um a um, independente da ordem dos arquivos; o console mostra a ordem da leva. Se o Painel falhar, módulo compatível com o Core atual (`minPanelVersion` atendida) instala mesmo assim com aviso amarelo — só bloqueia quem exigir Core mais novo. O modal de aplicar nas bases também aplica em sequência (dependência antes do dependente). Documento: `docs/PAINEL-MASTER-V1.6.20M.md`; guia item 120.

## Novidades na v1.6.19

- **Módulo Faturamento v1.0.0** (novo): faturar em lote várias vendas, OS e pedidos numa tela só — filtro por tipo/status/período, cliente com autocompletar, lista só de faturáveis (10 + Mostrar mais), seleção com total e confirmação resumida (forma de pagamento, vencimento/recebido, aviso de cliente misto). Reaproveita o faturamento nativo da base via Painel e a conversão única do Pedidos; já faturado nunca refatura, falha parcial não desfaz nem duplica conta a receber e o resultado é item a item, retomável só nos falhos. Crediário do Cliente como forma quando instalado (limite validado, uso idempotente). Backend `faturamento/*`; contrato em `docs/FATURAMENTO-BACKEND.md`.

## Novidades na v1.6.18

- **Login abre na tela inicial**: o modal "Instalar / atualizar módulos nas bases?" não aparece mais sozinho ao fazer login nem ao navegar — só abre logo após importar/atualizar um módulo (uma vez; fechar não reabre) ou pelo botão **Confirmar nas bases** na tela de Módulos, quando o usuário quiser. Atualização pendente antiga só vira esse botão em Módulos.

## Novidades na v1.6.17

- **Editor visual de etiqueta (backend)**: modelo de etiqueta ganha `layout` (elementos campo/código/imagem/texto arrastáveis em % da etiqueta, com alinhamento, fonte e negrito) gravado em `layout_json`; modelo antigo sem layout abre/imprime com layout padrão bonito gerado pelo Painel (empresa pequena, nome, preço grande, código embaixo sem duplicar o texto). Contrato em `docs/IMPRESSOES-BACKEND.md`.

## Novidades na v1.6.16

- **Configurações do Painel sem moldura laranja**: cards de módulo, chips de seção, cards de seção, botões outline/mini e listas da central usam borda neutra do tema (`--mapos-border`); destaque só no selecionado (fundo + nome; chip ativo preenchido) e no botão primário. A central tinha ficado fora da varredura sem moldura da v1.6.13.

## Novidades na v1.6.15

- **Micro barra de loading** no topo do Painel (3px, discreta mas visível) com rótulo curto do que está acontecendo — "Enviando arquivo…", "Instalando nas bases…", "Processando…", "Carregando…" — ao importar, aplicar nas bases, enviar formulário, navegar e em chamadas fetch/XHR; some ao concluir.

- **Entregas e Delivery v1.1.0** (backend `entregas/*`): modalidade entrega/retirada na loja (retirada sem endereço obrigatório, taxa 0, fora da rota e de viagem, WhatsApp de retirada), origem pedido/compra lida pelo Painel, viagens agrupando entregas de origens mistas (criar/vincular/atribuir/concluir) e entregador externo (Uber/99/iFood/outro, solicitado pela loja ou pelo cliente; externo do cliente fora do acerto). Contrato em `docs/ENTREGAS-BACKEND.md`; ver `docs/PAINEL-MASTER-V1.6.15M.md`.

## Novidades na v1.6.14

- TV Corporativa: mesmo aparelho não cadastra duas vezes — reassociar reaproveita o dispositivo pelo identificador, duplicados existentes são mesclados e índice único trava novo duplicado (ver `docs/PAINEL-MASTER-V1.6.14M.md`).

- Ajuda "?" compartilhada sem moldura laranja (borda neutra do tema), como os módulos; moldura só no widget Relógio/clima da barra superior.

## Novidades na v1.6.12

- **Core enxuto de texto**: telas só com rótulos, campos e ações — sem parágrafos introdutórios, subtítulos explicativos, descrições em cards nem texto de arquitetura/marketing. Explicação só no botão "?" de ajuda; ajuda de campo/descrição de ação vai para o `title`. Fica só o que deve ser lido: erro com próximo passo, confirmação destrutiva curta, aviso funcional e estado vazio de 1 linha. Sem mudança de comportamento.

## Novidades na v1.6.11

- **Tela de Módulos enxuta**: sem texto explicativo de arquitetura/importação nem menção a projeto futuro; busca, filtro, importar/atualizar, confirmar nas bases, excluir não associados e console num card só. Console de Importação ocultável/expansível (abre sozinho logo após importar) e com Limpar. Módulo com versão no Painel diferente da instalada na base fica evidenciado: selo amarelo no topo e no card fechado (base + versão instalada), moldura âmbar, filtro "Versão diferente na base" e selo na aba Integração. Cards sempre resumidos (base, seções e módulo recolhidos; detalhe só ao expandir, busca/filtro e âncora expandem o caminho).

## Novidades na v1.6.10

- **Menu Extras sem duplicar configurações** (Etiquetas/Gerenciador de Impressões v2.0.1): nenhum módulo cria grupo/item "Configurações" no Extras — rótulo reservado da central; o deploy não cria, remove o bloco antigo inteiro (grupo + subitens + fecho, com backup) e avisa, e (re)instalar a central limpa duplicado legado em base já instalada. Tela administrativa de módulo entra como subitem/aba dentro de Extras → Config. do Painel (`centralActions` com `sectionFirst` = primeiro chip/aba padrão do módulo na central). Um único ponto de entrada: Extras → Config. do Painel.

## Novidades na v1.6.9

- **Gerenciador de Impressões** (módulo `mapos-etiquetas` v2.0.0): backend `impressoes/*` — impressora padrão por tipo/situação (incl. PDV) com ícone configurável, perfis Argox 80/genérica 58/Epson T20X 80 (80 mm com 2/3 colunas, offset X/Y), etiquetas pré-definidas de OS com QR, produto, lote do balanço, troca/devolução, pedido e equipamento, servidor de impressões Windows (ZIP pelas configurações) e log sincronizado. Contrato: `docs/IMPRESSOES-BACKEND.md`.

## Novidades na v1.6.8

- Inventário e Auditoria v1.0.0 e Etiquetas v1.0.0 (aba em Configurações, impressão de produtos/OS/inventário); permissões de todos os módulos em tela única; menu "Config. do Painel"; senha do operador só na Frente de Caixa.

## Novidades na v1.6.7
- **Módulo Compras v1.0.0** (novo, separado dos Pedidos): importar NF-e/XML por upload ou colando o texto (NF-e, NFC-e, CT-e e XML genérico), texto de comprovante/OCR com prévia editável, compra manual, vínculo de fornecedor e de cada item, entrada no estoque, conta a pagar parcelada, troca/devolução ao fornecedor com crédito/abatimento/conta a receber e relatórios financeiros. Backend `compras/*` no Core; contratos em `docs/COMPRAS-BACKEND.md` e padrão financeiro p/ todos os módulos em `docs/PADRAO-FINANCEIRO-MODULOS.md`.

## Novidades na v1.6.6
- **Login do caixa sem bloqueio que impede testar** (PDV v1.6.35): limite de tentativas próprio do PDV no Core (10/operador e 100/IP em 15 min, pausa curta com teto de 5 min), separado do `Limite_login` nativo compartilhado com o login do sistema; recusa nomeia o motivo e o operador resolvido. Ver `docs/PDV-BACKEND.md`.

## Novidades na v1.6.4
- **Gerado para PHP 8.5 ou superior**: Core e módulos declaram `minPhpVersion` 8.5.0; a compatibilidade do módulo é conferida no card.
- API de módulos pelo Core, flags de conexão do módulo base e tratativas padronizadas de erros de integração.


## Licença
MIT
