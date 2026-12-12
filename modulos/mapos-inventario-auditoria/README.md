# Inventário e Auditoria — módulo do Painel Master

Contagem física de estoque com verificação de divergências e ajuste
somente após aprovação de administrador, com auditoria completa.
Versão **1.0.1** · Autor: **Edgar Meireles** · Licença MIT.

## Como funciona

1. **Criar o balanço** em Extras → Inventário e Auditoria, contando
   produtos, equipamentos ou os dois, em um de dois modos:
   - **Livre** — bipar com leitor, ler com a câmera do celular ou
     digitar: produto pelo EAN/ID (cada bipagem soma), equipamento
     pelo IMEI, nº de série ou ID (bipar confere a presença).
     Item não contado não entra no balanço nem é ajustado.
   - **Lista** — o balanço nasce com produtos/equipamentos e o
     estoque/presença esperada fotografados na abertura; preenche-se
     a contagem de cada um para comparar.
   - Balanço em aberto fica salvo no Painel e é **retomável** a
     qualquer momento pela lista.
2. **Fechar a contagem (verificação)** — mostra as divergências:
   faltando/sobrando em unidades e em valor de **custo e venda**.
   O estoque ainda **não** é alterado.
3. **Aprovação** — um administrador aprova. Se a divergência total
   passar do limite configurável (valor de custo e/ou quantidade,
   em Extras → Configurações do Painel), é exigida uma **segunda
   aprovação, de outro administrador**. Recusa exige motivo.
4. **Aplicar o ajuste** — passo explícito do administrador, depois da
   aprovação. Sem aprovação, aplicar é recusado. O ajuste soma/subtrai
   a divergência do estoque atual (movimentos feitos durante a
   contagem são preservados), nunca deixa o estoque negativo e é
   retomável item a item sem duplicar.
5. **Exportar/importar** — exporta CSV, XLS, PDF (completo) e
   TXT/EDI (só contados, formato do coletor); importa contagem de
   CSV, TXT, EDI ou XLS/XLSX com prévia de divergências e
   confirmação antes de gravar (permissões próprias de exportar e
   importar). Formato do coletor: `identificador;quantidade` por
   linha — pronto p/ coletor Windows CE/APK externo gerar o arquivo.
6. **Auditoria** — quem criou, contou (por item), fechou, aprovou
   (1ª e 2ª), recusou e aplicou, com antes/depois por item e
   histórico completo no balanço e nos relatórios.

## Arquitetura

- A tela do módulo é **só apresentação**: nenhum SQL nem credencial da
  base no módulo. Tudo transita pelo Painel Master
  (`index.php?api=modulos&route=inventario/...`, chave da instalação
  gravada no deploy, nunca no navegador).
- Backend no Core: rotas `inventario/*`, tabelas próprias
  `app_inventario_balancos`, `app_inventario_itens` e
  `app_inventario_historico` e `app_inventario_importacoes` no banco
  da base, só pelo Painel. Produtos/equipamentos são lidos pelo
  Painel (EAN/ID, IMEI/série/ID); a escrita de estoque é sempre pela
  APIv2 da base via Painel; equipamento conferido/não encontrado
  fica registrado sem mudar o status dele sozinho.
- Permissões próprias: `pmInventario` (contar),
  `pmInventarioAdmin` (aprovar/recusar/reabrir/aplicar/relatórios),
  `pmInventarioExportar` e `pmInventarioImportar`,
  reconferidas pelo Painel no banco da base — a flag do navegador
  nunca basta.
- Configurações na central (Extras → Configurações do Painel):
  limites da segunda aprovação, contagem completa no modo lista,
  tamanho da lista e relatórios centralizados.
- Relatório declarado no manifesto: entra automaticamente na área
  central quando o módulo Relatórios está instalado.

## Limites honestos

- Modo lista: vendas/entradas durante a contagem aparecem como
  divergência (a fotografia é da abertura). Conte com a loja fechada
  ou feche a contagem logo.
- Estoque da base é inteiro: contagem é em unidades inteiras.
- Código repetido (EAN/IMEI/série) ou que casa com produto e
  equipamento: a tela pede para escolher qual foi contado; item
  cadastrado depois da fotografia não entra em balanço em lista
  (use modo livre ou recrie o balanço).
- Câmera depende do navegador do aparelho (BarcodeDetector, ex.:
  Chrome Android) e de HTTPS/permissão; sem isso, digitar ou bipar
  com leitor externo continua funcionando.
- Segunda aprovação exige um segundo administrador de verdade: loja
  com um único admin deve ajustar os limites na central.
- Item cujo ajuste deixaria o estoque negativo (estoque baixou depois
  da contagem) fica pendente com o motivo, para aplicar de novo após
  conferir — os demais itens não são duplicados.

Contrato do backend: `docs/INVENTARIO-BACKEND.md` do Painel Master.
Fluxos detalhados: `docs/FLUXOS.md` deste módulo.
