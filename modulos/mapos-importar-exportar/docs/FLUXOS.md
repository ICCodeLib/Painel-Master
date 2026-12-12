# Importar / Exportar — fluxos, regras e limites

Módulo **independente** (sem `requiresModules`), rota
`importar_exportar` no menu Extras. Tela só apresentação: tudo
transita pelo Painel Master (`index.php?api=modulos&route=transferir/…`)
com a chave da instalação; dados nativos só pela APIv2 da base, via
Painel. Backend no Core: `moduleApiTransferir()` em `lib.php`
(documento `docs/IMPORTAR-EXPORTAR-BACKEND.md` do Painel). Formato do
arquivo: `docs/FORMATO-EDG.md`.

## Telas separadas

Extras → Importar / Exportar abre em **Exportar**; **Importar** e
**Relatórios** são abas/telas distintas (`importar_exportar/exportar`,
`importar_exportar/importar`, `importar_exportar/relatorios`) — nada
de fluxo misturado.

## Exportar

1. Aba **Exportar** → tipo (OS/venda/**pedido**) + busca por
   número/código, nome ou documento do cliente, com filtro de status.
   **Seleção múltipla**: marque vários objetos (pode misturar tipos
   trocando o tipo — a seleção fica guardada), confira o resumo do
   lote e exporte tudo num `.edg` só (formato 1.1, manifesto lista os
   objetos) ou um objeto de cada vez pelo botão dele.
2. **Exportar .edg**: o Painel lê o registro completo pela APIv2
   (cliente, itens com cadastro/EAN, totais, anotações, histórico,
   laudo), o lançamento financeiro quando faturado, os equipamentos
   vinculados (caminho do módulo Equipamentos) e baixa os anexos da
   OS; monta o pacote com manifesto + checksums e devolve para
   download. Avisos (ex.: anexo que não baixou) aparecem em amarelo —
   sucesso com avisos, nunca verde silencioso.
3. A exportação fica registrada (`app_transferir_pacotes` +
   auditoria) e aparece no histórico/relatórios.

## Apagar após exportar (opcional, confirmação forte)

Fluxo **separado, pós-exportação, nunca padrão** (checkbox
desmarcado): depois de gerar o `.edg`, **só administrador** pode
apagar desta base exatamente os objetos exportados naquele pacote,
marcando a ciência, **digitando EXCLUIR** e confirmando no modal
que lista os objetos. O Painel recusa sem admin, sem confirmação
forte ou sem exportação registrada do objeto naquele UUID —
**nunca apaga sem exportar antes**. OS/venda apagam pela APIv2
(itens/anexos/anotações/histórico e fatura vão junto; vínculos de
equipamentos e da Bancada são removidos, equipamentos continuam
cadastrados; pedidos que tinham o registro como origem são
mantidos com aviso); pedido apaga itens/trocas/pedido das tabelas
`app_pedidos*`. Resultado por objeto e **auditoria completa**
(quem, quando, o quê, UUID do pacote) em `app_transferir_auditoria`
e nos relatórios; o histórico marca `exportado_e_excluido`.
Limites da base: cobrança ativa bloqueia OS/venda; OS com fatura já
baixada bloqueia; venda/OS faturada só bloqueia com o controle de
edição ligado (com ele desligado, admin apaga — verificado em
teste). A recusa da base volta na íntegra, por objeto.

## Importar (prévia + de/para)

1. Aba **Importar** → escolher o `.edg` → **Ver prévia e de/para**.
   A prévia mostra **cada objeto completo** (itens/vínculos/
   histórico juntos). Objeto **idêntico** já existente (mesmo
   pacote, mesma origem já importada ou pacote desta própria base —
   definição em `docs/FORMATO-EDG.md`) aparece como já existente,
   **sem de/para**, e é pulado sem duplicar; item de cadastro
   idêntico (documento/e-mail, EAN, nome de serviço, IMEI/série)
   também não mostra opções e é vinculado automaticamente. O Painel valida o
   pacote inteiro (tamanho, checksums, manifesto, caminhos seguros,
   módulos necessários, UUID já importado) e monta o de/para
   **sem gravar nada**.
2. De/para item a item — cliente, cada produto, cada serviço e cada
   equipamento: **incluir** (cadastrar novo no destino) ou
   **vincular** a um cadastro existente. Casamento automático quando
   há correspondência clara e única:
   - cliente: documento idêntico, senão e-mail idêntico;
   - produto: código de barras (EAN) idêntico, senão descrição
     idêntica;
   - serviço: nome idêntico;
   - equipamento: IMEI idêntico, senão nº de série idêntico.
   Candidatos parecidos aparecem como opção, mas quem decide é o
   usuário.
3. **Confirmar de/para e importar**: o registro entra com **número
   novo** no destino, itens com preço/desconto originais, desconto
   geral, laudo, equipamentos recriados/vinculados, anexos subidos,
   financeiro refaturado (configurável) e **todo o histórico**
   (número/instalação de origem, datas, status, itens/valores,
   anotações, histórico de status, financeiro) nas observações —
   na OS também como anotações regravadas + anotação-resumo.
4. Resultado **por objeto**: um objeto falhar não derruba o lote —
   ele é desfeito (registro e cadastros criados só para ele,
   melhor esforço; cadastro compartilhado em uso por objeto já
   importado fica) e os demais entram. Reimportar o mesmo pacote
   retoma só os que faltam. Falhas parciais que não invalidam o
   objeto (anexo recusado pela base, financeiro não refaturado,
   status original inexistente no destino) viram avisos amarelos.
5. **Pedido** importado entra com código novo em `app_pedidos*`,
   itens/trocas disponíveis recriados e histórico nas observações;
   **não nasce convertido** (destino/conversão/faturamento da origem
   só no histórico; convertido/faturado entra como Aprovado).

## Recusas (nada é gravado)

- **Módulo necessário ausente/inativo ou abaixo da versão mínima**
  (ex.: pacote com equipamento vinculado e Equipamentos não
  instalado no destino): mensagem lista o que falta e pede a
  instalação pelo Painel (Extras). Vale na prévia e na importação.
- **Objeto idêntico já existente** (mesmo UUID, mesma origem já
  importada ou pacote desta própria base): mostra como já
  existente, sem de/para; não duplica.
- **Pacote inválido/adulterado**: checksum, manifesto, tamanho ou
  estrutura fora do formato.

Toda recusa entra na auditoria e nos relatórios.

## Configurações (Extras → Configurações do Painel)

Declaradas no `configSchema` do manifesto; valores no banco do
Painel, só admin da base altera, com auditoria:

- **Tamanho máximo do pacote .edg (MB)** — padrão 25;
- **Levar os arquivos anexos da OS no pacote** — padrão ligado;
- **Refaturar o financeiro no destino** — padrão ligado;
- **Status ao importar** — manter o original (quando existir no
  destino; faturado/cancelado reaplicados após os itens) ou sempre
  entrar aberto;
- Tema: segue a escolha do MapOS (sem campo de tema na central).

## Tabelas próprias (na base, via Painel)

- `app_transferir_pacotes` — uma linha **por objeto** exportado/
  importado (UUID + direção + `registro_chave` únicos =
  idempotência por objeto), tipo, origem, número original/novo,
  cliente, valor, status (`exportado`, `importado`,
  `exportado_e_excluido`);
- `app_transferir_auditoria` — exportações, prévias, importações,
  **exclusões após exportar** e recusas com motivo, por objeto.

## Relatórios

Tela própria (`importar_exportar/relatorios`): exportações/
importações/**exclusões após exportar**/recusas e valores no
período, por direção/status, por tipo (OS/venda/pedido), por
instalação de origem/destino, pacotes distintos, últimas exclusões
e últimas recusas com motivo. Dados pelo Painel
(`transferir/relatorios`).

## Limites honestos (APIv2 da base)

Verificado em `application/libraries/Api/Modulos/` da base
(MapOS 6.0.0-rc.1):

- **Expõe** OS/venda completas (itens, totais, anotações, histórico,
  laudo), cliente/produto/serviço, **download e upload de anexo de
  OS** e **lançamentos financeiros** (ler/criar) + faturar OS/venda.
  Por isso o pacote leva tudo isso de verdade.
- **Não expõe equipamentos** (`equipamentos`, `marcas`,
  `equipamentos_os`): o Painel usa o mesmo caminho controlado do
  módulo Equipamentos (tabelas nativas + `app_equipamentos_*`),
  nunca o módulo/tela direto.
- **Venda não tem anexos nem anotações** na APIv2: histórico da venda
  vai nas observações (internas); observações para o cliente são
  preservadas como estavam.
- **Anotação de OS tem limite de 250 caracteres** na APIv2:
  anotações originais são regravadas em pedaços com a data de
  origem e o texto completo também vai nas observações.
- **Técnico/vendedor**: casa pelo nome exato no destino; sem
  correspondência única, fica o usuário da credencial do Painel e o
  nome original consta no histórico.
- **Estoque**: produto incluído nasce com estoque igual à quantidade
  do item (chegou junto com o registro; saldo final zero após o
  lançamento). Produto vinculado baixa o estoque do destino como num
  lançamento manual — sem estoque suficiente, a importação é
  desfeita com a mensagem da base; confira o estoque após importar.
- **Cobrança/gateway** (`cobranca_id`) não é transferida: o
  financeiro é refaturado como lançamento comum, sem gateway.
- **Termo de garantia** da OS não é recriado (só os dias de
  garantia); o termo original não consta na APIv2 além do id.

## Futuro: sincronização offline / multiempresas

O `.edg` foi desenhado como unidade de sincronização:

1. **Fila local**: cada alteração relevante gera um pacote (UUID +
   hash do conteúdo + origem), guardado na base/Painel até haver
   transporte.
2. **Transporte qualquer**: arquivo manual (hoje), pasta
   sincronizada, pen drive ou, com rede, Painel ↔ Painel pela API de
   módulos — o pacote não muda.
3. **Aplicação idempotente**: UUID já aplicado é ignorado; de/para
   de cadastros é decidido na primeira aparição e reaproveitado
   (mapa origem→destino por instalação) nas sincronizações
   seguintes, sem perguntar de novo.
4. **Multiempresas**: manifesto já carrega instalação de origem e
   módulos necessários; o destino decide por empresa quais origens
   aceita e para qual empresa cada pacote entra.
5. **Conflitos**: fora do escopo atual — registro importado é cópia
   com número novo e histórico, não edição do original; sincronizar
   edição dos dois lados exigirá versão/relógio lógico por registro
   numa evolução do formato (versão maior).


## Senha, validade, desfazer, rebaixar e lote com progresso

- Exportar aceita **senha** (com confirmação; pacote cifrado 1.2) e
  **validade em dias** (0 = sem expiração). Importar pede a senha
  quando o pacote é protegido; expirado é recusado.
- Permissões separadas: `pmImportarExportarExportar`,
  `...Importar`, `...Apagar` (apagar após exportar + desfazer);
  `pmImportarExportar` continua liberando tudo. A tela esconde a aba
  sem permissão e o Painel reconfere por ação.
- **Desfazer importação** no histórico: apaga o que o pacote
  importou (confirmação `DESFAZER` + ciência); registro já
  faturado/convertido **trava** com o motivo (estorno manual
  primeiro). Reimportar o mesmo pacote volta a importar os desfeitos.
- **Rebaixar .edg** no histórico: cópia guardada no Painel
  (`storage/edg/<instalação>/<uuid>.edg`, retenção configurável,
  padrão 90 dias; 0 desliga). Pacote antigo sem cópia não rebaixa.
- Importação de lote roda **registro a registro** com barra de
  progresso e **cancelar** (para nos próximos); reimportar o mesmo
  pacote **retoma** só os que faltam. Exportação mostra andamento e
  cancelar na tela.
- Prévia mostra os **anexos com miniatura** (imagem), nome, tipo e
  tamanho.
