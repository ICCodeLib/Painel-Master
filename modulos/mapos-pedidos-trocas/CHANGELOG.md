## 3.2.28 — pedidos do site com anexo (Core 1.10.5m)

- Nova aba **Do site** (contador de novos): pedidos do formulário do
  site com contato, mensagem e anexo (ver/baixar, só logado).
- **Virar pedido** (origem Site), **abrir OS** (anexo enviado p/ a OS
  via Painel; repetir retoma o que faltou) ou **virar venda**, em
  conversão única; **cadastrar cliente/produto** idempotente, sem
  fechar o pedido do site. Atender/arquivar sem converter.
- Pedido nascido do site mostra selo **Do site**, contato e anexos no
  detalhe; relatórios/exportação ganham origem/anexos do site.
- Permissões: ver/baixar anexo = pmPedidos; atender/arquivar =
  pmPedidosEditar; converter/cadastrar = pmPedidosConverter.
- Exige Core novo (rotas `pedidos/site_*`); Core antigo = aba avisa e
  o resto do módulo segue.

## 3.2.11

- Sem mudança de uso; sobe junto p/ manter todos os módulos na mesma numeração (APK do entregador identificado com a loja, código de acesso e pagamento/conferência no Financeiro; Core 1.8.11m).

## 3.2.8

- Sem mudança de uso; sobe junto p/ manter todos os módulos na mesma numeração (Entregas ganha o site de rastreio do cliente; Core 1.8.10m).

## 3.2.5

## 3.2.6
- Sem mudança de uso; sobe junto p/ manter todos os módulos na mesma numeração (Compras ganha leitura da foto da notinha com IA; Core 1.8.9m).

- Sem mudança de uso; sobe junto p/ manter todos os módulos na mesma numeração (Crediário do Cliente ganha área do cliente com comprovante Pix; Core 1.8.8m).

## 3.2.0 — essenciais (2026-12-12, Core 1.8.0m)

- Fecha os essenciais aprovados em 2026-12-12 (detalhe na seção abaixo), com permissões por ação semeadas no deploy pelos perfis padrão e herança de quem já tinha o acesso (seedFrom), âncoras do Tutorial e backend no Core 1.8.0m.
- Todos os módulos na mesma numeração (3.2.0); importar o Painel/Core 1.8.0m antes dos módulos.

## Essenciais incluídos na 3.2.0 — essenciais aprovados (2026-12-12)

- Permissões por ação (`pmPedidosCriar/Editar/Aprovar/Converter/Excluir/Relatorios`),
  conferidas no Painel; excluir só administrador e travado com conversão/
  faturamento/troca aplicada/estoque recebido (prefira cancelar com motivo).
- Pedido com prazo de entrega, validade do orçamento, desconto, frete,
  sinal/adiantamento (+forma) e restante; estoque com fornecedor e previsão
  de chegada; alertas de atrasado/validade vencida/previsão atrasada.
- Editar, duplicar (troca vira pedido do cliente, sem duplicar crédito),
  cancelar com motivo, receber estoque parcial/total (entrada na base),
  histórico do pedido e exportar lista filtrada (CSV/XLS; PDF pela impressão).
- Filtros por status/período/atrasados + paginação; busca de produto mostra
  estoque/reservado/disponível e avisa sem estoque.
- Troca com estado do item, serial/IMEI e foto (até ~2 MB).
- Botão Etiqueta QR só aparece com o módulo de etiquetas instalado na base.

## 3.0.8 — PHP mínimo 8.2 (2026-12-12)

## 3.1.4
- Sem mudança de uso; sobe junto p/ manter todos os módulos na mesma numeração.

## 3.1.3
- Sem mudança de uso; sobe junto p/ manter todos os módulos na mesma numeração.

## 3.1.0
- Fecha o sprint 1.7.0m do Painel: todos os módulos na mesma numeração (3.1.0). Sem mudança de uso nesta equalização, além do que a geração do Painel traz.

## Essenciais incluídos na 3.2.2 — âncoras do Tutorial (2026-12-12)

- View ganhou âncoras `data-pm-tour` + raiz `data-pm-tutorial-tela`
  e includes do motor do Core (`pm_tutorial.js/css`), sem mudar
  comportamento. Versão não sobe agora: equalização final dos
  módulos no fechamento da geração.

## 3.0.9 — menu consistente + relatórios centralizados (2026-12-12)

- Menu consistente (item direto); relatório na casca fina do renderizador comum, centralizado no Relatórios quando ligado; nova rota ajax_relatorios. (Core 1.6.25m.)

- Ponte módulo→Painel pelo helper único do Core (`pm_painel_helper.php`, distribuído no deploy): assinatura HMAC v1 (a chave não viaja), usuário da sessão vencendo o corpo, erro sem URL p/ não-admin e TLS verificado (Core 1.6.25m). Controller só delega, sem cURL próprio.
- `minPhpVersion` de 8.5.0 para **8.2.0** (geração 1.6.25m do Core, provado
  rodando em PHP 8.2.32). Sem mudança de comportamento. O módulo roda
  dentro da base: baixar o piso não libera base antiga (MapOS v6 exige
  PHP alto por conta própria).

## 3.0.7 — troca simples (2026-12-11)

- Aba Trocas enxuta: cliente (autocompletar) + valor base; item devolvido opcional; estoque/observações recolhidos.
- Modal "Sei a venda/OS": itens e serviços da origem com qtd/valor editáveis somando o valor base (`pedidos/ajax_origem_itens` → Painel `trocas/origem_itens`).
- Finalizar: **saldo de troca** separado do limite do crediário, ou **converter em venda/OS** com produto/serviço novo informado (`pedidos/ajax_servicos` → `pedidos/servicos`; serviço só em OS), abrindo a venda/OS gerada com crédito abatido. Repetir a mesma finalização não duplica (uuid).
- Troca disponível na lista ganha botão Saldo de troca (`pedidos/creditar_troca`). Requer Painel 1.6.19m+ (backend da troca simples/saldo separado).

## 3.0.6 — cliente com autocompletar (2026-12-11)

- Cliente/produto com autocompletar: sem lista ao focar; sugestões ao digitar (2+ letras, até 10).
## v3.0.4 — telas só com o necessário

## 3.0.5 — sem moldura laranja (2026-12-11)

- Retirada a moldura (borda laranja) de botões/cards/módulo: borda
  neutra do tema (`--mapos-border`), padrão do MapOS nativo. Botão
  primário preenchido e widget do Relógio/clima não mudam.

- Textos explicativos removidos/encurtados (subtítulo, notas, dicas, descrições de tipo/crédito e financeiro repetido); explicação fica no botão "?" e nos avisos/erros necessários. Manifesto encurtado (descrição/ajudas/relatórios).

## v3.0.1 — Lista resumida + NF-e/XML fora de Pedidos (2026-12-11)

## v3.0.3 — lista enxuta + nome sem sufixo

- Lista principal resumida: últimos 10 registros, detalhe só ao abrir e botão "Mostrar mais" (+10); celular primeiro, sem rolagem horizontal sobrando (impressão mostra tudo).
- Nome do módulo sem "(Extras MapOS)" (manifesto/README e exibição nas configurações).

## v3.0.2 — Botões mortos + selos (2026-12-11)

- **Botões mortos corrigidos** (padrão TV v2.1.1): JS servido também pela rota `pedidos/asset_js` do controller (mesma origem, CSP `script-src 'self'`), sem depender de a hospedagem servir `assets/`; arquivo direto continua como reserva com guarda anti-dupla execução, nas telas principal e de impressão. Se nenhum JS carregar, banner avisa em 5 s com o próximo passo.
- Selo de status/estado vazio/largura total ganham reforço `@layer shell` (reset da base); CSS embutido com nonce idêntico ao externo nas 3 telas, assets `?v=3.0.2`.

- **Lista enxuta**: cada pedido/troca recolhido mostra só código, tipo, cliente (ou "Sem cliente"), data, total líquido e status (+ selo Faturado). Itens, bruto/abatido, origem, destino do crédito, conversão, observações, aprovação e todas as ações (Imprimir, Aprovar, Converter em venda/OS, Importar para existente, Verificar faturamento, Excluir) ficam no detalhe, aberto pelo **Detalhes** do registro (`<details>` nativo, sem JS, PC e celular sem rolagem lateral).
- **Busca/filtro mantidos**: chips por tipo e busca por código/cliente/item (a busca enxerga o detalhe recolhido e o registro aparece resumido); contador "N de M registro(s)" e aviso quando nada bate com o filtro.
- **NF-e/XML removido da UI de Pedidos**: sem aba "Importar NF-e", sem upload de XML, chave, conferência ou criação de pedido pela nota nesta tela — a importação passa para o módulo **Compras** (nota discreta na lista e na ajuda apontando para lá). Rota antiga `pedidos/aba/nfe` e ações `importar_nfe_preview|confirmar` viraram redirecionamento amigável para a lista (não chamam o Painel nem criam pedido); rotas do Core `pedidos/importar_nfe_*` ficam dormentes para o Compras reaproveitar (Core não foi alterado nesta geração). Permissões das rotas antigas mantidas no patch para o redirecionamento não cair em acesso negado.
- **Troca com fornecedor fora de Pedidos** (complemento): tipo removido do Novo/filtro, radio e seção "Produtos para trocar com fornecedor" removidos da aba Trocas (agora só troca do cliente), `confirmar_troca_fornecedor` e postagem do tipo antigo viraram redirecionamento para o módulo **Compras** (troca/devolução). Registro legado `troca_fornecedor`/`fornecedor` continua visível resumido como "(legado)", sem ação, para não sumir dado.
- **Financeiro exposto e consistente** (sem mexer no Core): bloco **Financeiro** no detalhe (líquido a faturar, crédito/destino — abater na conversão × saldo no crediário sem abater de novo —, destino e estado do faturamento; estoque sem conta a receber; legado de fornecedor aponta p/ Compras); mensagens de criar/converter/importar/verificar faturamento dizem o valor, o crédito abatido/creditado e o próximo passo honesto — lançamento/conta a receber só nasce ao faturar a venda/OS na base (crediário usado no faturamento), nunca prometido antes. Relatório ganha nota de escopo financeiro. O que falta p/ relatável completo (lançamento vinculado, forma/vencimento, uso do crediário, convertido não faturado) exige Core — documentado em `docs/INTEGRACAO-PAINEL.md`, sem editar `lib.php` nesta geração.
- Versão 3.0.1 no manifesto/controller/rodapé, assets `pm_pedidos.css|js?v=3.0.1`, CSS embutido com nonce idêntico ao externo nas 3 telas, ajuda/README atualizados. Sem ZIP nesta etapa.

## 3.0.0 — refazer fluxo Pedidos (frontend, sem versionar)

- Tipos separados em cartões (Pedido do cliente, Troca do cliente, Pedido de estoque, Troca com fornecedor); cliente obrigatório onde exigido (tela + controller), origem venda/OS opcional, destino do crédito da troca (crediário × abater na conversão) enviado ao Painel em `credito_destino`.
- Lista com filtro por tipo/busca, cliente/origem/destino do crédito no card, **Imprimir** (folha no padrão `doc-*`/`imprimir.css` da base, dados via `pedidos/imprimir` com reserva `pedidos/listar`), **Converter em venda** e **Converter em OS** (`pedidos/converter_os`), importar p/ existente recolhível.
- Itens com busca de produto (sem select gigante), remover item, total ao vivo; modal de cadastro rápido dentro do wrapper (CSS escopado aplicava); abas quebram linha no celular (sem rolagem lateral); assets `?v=filemtime`; confirmação sem JS inline; CSS embutido com nonce idêntico ao externo nas 3 telas.
- Contrato p/ backend: ver `docs/INTEGRACAO-PAINEL.md` (seção refazer). Sem ZIP e sem subir versão nesta etapa.

## v3.0.0 — Auditoria definitiva de layout (item 77) (2026-12-10)

- **Layout definitivo (item 77)**: removidos os 4 atributos de estilo inline da view (CSP bloqueava); viraram classes no CSS do módulo.
- **CSS único**: o CSS de relatórios (antes só embutido) entrou no arquivo externo e toda tela embute o CSS inteiro idêntico ao externo (com nonce); removido resíduo inválido no início do CSS externo que derrubava a primeira regra. Assets `?v=2220`.
- **Bordas na cor do tema**: cards, fieldsets, modal e itens com moldura na cor primária do tema (`--mapos-primary`), divisórias internas discretas.
- **Reforço anti-reset da base**: bloco final em `@layer shell` com `!important` só no crítico (campos, botões, labels, grades, cards) escopado no wrapper — o reset agressivo do MapOS v6 não derruba mais o formulário.

## v2.2.19 — Central de configurações organizada (2026-12-10)

- **Tema segue o MapOS**: removido o campo `themeMode` ("Tema visual no MapOS") do `configSchema` — configuração de tema é irrelevante; as telas seguem explicitamente a escolha da base (variáveis `--mapos-*`) e valor antigo salvo é ignorado (Painel força `auto`).
- **Central organizada**: rótulos/ajudas curtos na central de configurações (grade de módulos sem rolagem horizontal, seções em chips, campos alinhados em grade, Salvar sempre visível).

## v2.2.18 — Campos, cadastro rápido e processo de trocas (2026-12-10)

- **Campo de cliente melhorado**: busca rápida (combobox) por nome,
  documento ou telefone no Novo Pedido e nas Trocas, com resultados
  claros (documento, telefone/WhatsApp, endereço resumido, ponto do
  termômetro), teclado (setas + Enter, Esc fecha), limpar seleção e
  responsivo PC/celular. Produto da troca com a mesma busca.
- **Cadastro rápido em modal completo**: nome, documento, telefone,
  celular/WhatsApp, e-mail, endereço resumido (CEP, rua, número,
  bairro, cidade, UF, complemento) e observações p/ o pedido; salva
  via Painel e já seleciona no pedido/troca. Observações vão para as
  observações do pedido/troca (a base não guarda observação no
  cadastro do cliente). POST serializado com renovação de CSRF.
- **Processo de trocas**: venda de origem opcional — sem venda para
  importar, a troca gera normalmente; botão "Ver últimas vendas deste
  produto" lista data, forma de pagamento e cliente (além de valor do
  item e status) para localizar e vincular a venda de origem,
  completando cliente e crédito sugerido. Vínculo gravado
  (`venda_origem_id`) e exibido na lista de trocas.
- Backend no Core: `pedidos/clientes`, `pedidos/produtos`,
  `trocas/ultimas_vendas` (leitura agregada somente-leitura do
  Painel, pois a APIv2 não expõe itens/forma de pagamento da venda),
  `trocas/criar` e `pedidos/criar` aceitando `venda_origem_id`,
  `cadastros/cliente` com endereço/celular. Assets `?v=2218`.

## [2.2.16] - 2026-12-10


## v2.2.17 — Ajuda embutida "?" (2026-12-10)

- Botão discreto "?" na tela principal: objetivo, telas/ações, atalhos,
  permissões, relatórios e limites, no tema da base e sem rolar a
  página. Conteúdo declarado no manifesto (`ajuda`) e servido pelo
  Painel, com assets comuns do Core.

- **Relatórios centralizados de verdade**: com a opção "Relatórios centralizados" ligada em Extras → Configurações do Painel e o módulo Relatórios instalado na base, menu/abas/botões de relatório somem da tela deste módulo e os relatórios aparecem só na área central (módulo Relatórios). Desligando a opção, voltam a aparecer aqui e somem da área central. Sem o módulo Relatórios instalado, nada some: os relatórios continuam neste módulo. A rota do relatório continua existindo (o card da área central abre ela).

## 2.2.15
- Trava de conversão única: pedido já convertido (venda/OS) não converte/importa de novo (409 com destino); falha parcial retoma no mesmo destino sem duplicar itens.

## [2.2.14] - 2026-12-10

- Relatórios centralizados: manifesto declara `"reports"` (relatório deste módulo aparece na área de relatórios do módulo Relatórios Avançado, quando instalado na base, com card ligando para a tela daqui) e `relatorios_ativos` no `configSchema` (seção Relatórios, padrão ligado; desligar esconde só da área central — o relatório continua neste módulo).

## [2.2.13] - 2026-12-10

- Pagar Depois: ponto discreto do termômetro ao lado dos seletores
  de cliente (sem texto/legenda, nunca em documento do cliente),
  quando o módulo `mapos-pagar-depois` está implantado (backend
  expõe `crediario` em `mapos/clientes` só para os módulos nossos).

## [2.2.12] - 2026-12-10
- Correções de exibição (overflow, quebra de palavra, tabelas roláveis, foco visível), ícone Lucide no menu Extras e permissão `pmPedidos` (caixa/técnico/vendedor/admin).

## [2.2.10] - 2026-12-10
- Rodapé de integração padrão: "Integração extra via Painel Master", versão do Painel e do módulo, © Painel Master e link do GitHub do projeto.

## [2.2.8] - 2026-12-09

## [2.2.9] - 2026-12-10
- **Configurações na central do Painel**: `configSchema` com seções
  (Pedidos, Trocas e Aparência) e ajuda em cada campo para **Extras →
  Configurações do Painel** — status inicial de novos pedidos, retorno
  automático ao estoque nas trocas e tema visual. Sem mudança de
  comportamento das telas; assets `?v=229`.

- **Importar pedido por NF-e** (aba nova "Importar NF-e"): upload do XML e/ou chave de acesso (44 dígitos, dígito verificador módulo 11 conferido no Painel). Prévia com fornecedor (emitente), itens, número/série/data e total; cria pedido tipo **estoque** aguardando aprovação (opção de aprovar na hora), com número/chave da nota nas observações para rastreio (observações agora aparecem na lista de pedidos).
- Fornecedor procurado pelo CNPJ/documento na base (Cliente/Fornecedor via APIv2): se já existe, usa o cadastro; se não, o usuário escolhe **cadastrar na hora** (com endereço da nota, nunca duplicando documento existente — o Painel recusa com 409), **associar** a um cadastro existente ou seguir sem associar. Itens casam com produtos por EAN/código de barras, código ou descrição exata; sem correspondência entram como descrição livre (nenhum produto é criado automaticamente), com seleção manual na conferência.
- Parsing do XML **no Painel** (rotas novas `pedidos/importar_nfe_preview` e `pedidos/importar_nfe_confirmar` no Core; a confirmação re-lê o XML, dados da nota não vêm da tela): tamanho máximo 2 MB, raiz `nfeProc`/`NFe`, XXE desligado (`LIBXML_NONET`, sem entidades externas, DOCTYPE com ENTITY recusado). Ações novas registradas no patch `php_config` (permissions_map.php). Assets `?v=228`.
- **Limite honesto**: só com a chave não dá para baixar o XML da SEFAZ (exige certificado digital do destinatário e manifestação). Com a chave, a tela valida o DV, pré-preenche UF/CNPJ/número/série/modelo/mês e pede o XML para os itens; estrutura pronta para consulta futura com certificado.

## [2.2.7] - 2026-12-09
- Cadastro rápido em modal na aba Novo Pedido: "+ Novo cliente" e "+ Produto" (por item) abrem modal sem sair da tela; ao salvar, o novo cliente/produto já fica selecionado (produto preenche descrição/preço do item se vazios). Ações `cadastrar_cliente_rapido`/`cadastrar_produto_rapido` ganham modo AJAX (`ajax=1` → JSON `{ok,id,nome,preco_venda,csrf_hash}`) reutilizando as rotas `cadastros/*` do Painel; sem `ajax` o fluxo da aba Cadastro Rápido continua igual. Erros aparecem dentro do modal, incluindo o detalhe recusado pela base. JS no arquivo externo versionado (CSP da base: `script-src 'self'`, sem inline); token CSRF renovado após o POST do modal para o formulário do pedido não levar 403.

## [2.2.6] - 2026-12-09
- Visual redesenhado no padrão do MapOS (design system v5): título 30px, subtítulo muted, cards hairline 16px, botão primário laranja #F37338 com texto #1f1633, abas em pills, badges de status semânticas, Rubik, temas claro/escuro via `html.dark`. Só apresentação, sem mudar lógica.

## [2.2.5] - 2026-12-09
- Rodapé discreto na tela: conexão via Painel, versão do Painel e do módulo.

## [2.2.4] - 2026-12-09
- Correção: wrapper da tela ganha o id `pm-pedidos-app` que o CSS esperava (sem ele nenhuma regra se aplicava).

## [2.2.3] - 2026-12-09
- CSS com nonce da CSP da base (style inline sem nonce era bloqueado) + arquivo externo como reforço.

## [2.2.2] - 2026-12-09
- Comunicação com o Painel via `index.php?api=modulos&route=...` (hospedagem não servia a pasta `api/`, gerando 404 "Página não publicada").

## [2.2.1] - 2026-12-09
- CSS embutido na tela (sem depender de arquivo externo) e erro de comunicação mostra a URL chamada ao Painel para diagnóstico.

## [2.1.0] - 2026-12-09
- Correção do HTTP 500 no MapOS v6: controller estende MY_Controller e renderiza via layout() oficial (fallback legado mantido); rotas registradas no permissions_map.php pelo Painel (patch php_config).

# Changelog

## [2.0.2] - 2026-12-09
- Gerado para PHP 8.5 ou superior (minPhpVersion 8.5.0) e Painel Master Core v1.4.0+.

## v2.2.11
- Créditos padronizados: autor/criador Edgar Meireles (rodapé, README, LICENSE MIT e manifesto).
- Relatórios (`pedidos/relatorios`): por tipo/status, por dia, aprovações pendentes, trocas e faturados no período.
