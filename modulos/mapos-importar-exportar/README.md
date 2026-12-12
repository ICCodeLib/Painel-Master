# Importar / Exportar — módulo extra (Painel Master)

**Autor/Criador:** Edgar Meireles · Licença MIT · https://github.com/ICCodeLib/-Map-OS---Painel-Extra

Módulo do menu **Extras → Importar / Exportar** da base (MapOS, rota
`importar_exportar`, sem prefixo). Versão **1.0.1**, PHP 8.2+, Painel
Master 1.0.1+.

**Módulo independente, sem `requiresModules`**: transfere OS,
vendas e **pedidos** — um objeto completo ou um **lote** deles — de
um MapOS para outro pelo arquivo **`.edg`** (ambos com este módulo
instalado), em **abas separadas de Exportar e Importar**. Quando o
pacote traz equipamento vinculado, o destino também precisa do
módulo **Equipamentos** ativo; com pedido, do módulo **Pedidos /
Trocas** — sem eles, a importação é recusada sem gravar nada,
pedindo a instalação pelo Painel (Extras). É a base para a futura
sincronização offline/multiempresas (ver `docs/FLUXOS.md`).

## O que faz

### Exportar (`importar_exportar/exportar`)
- Busca OS/venda/pedido por **número/código, nome ou documento do
  cliente** (filtro de status), **seleciona vários objetos** (pode
  misturar tipos) com resumo do lote e gera o **`.edg`** para
  download: manifesto (versão do formato, UUID, origem, lista de
  objetos, módulos necessários com versões mínimas), cada objeto
  completo (cliente, itens produtos/serviços com EAN, valores,
  status, anotações, laudo, equipamentos vinculados, financeiro) e
  anexos da OS dentro do pacote — tudo com **checksums SHA-256**.
- **Apagar após exportar** (opcional, fluxo separado): só admin,
  depois da exportação concluída, com ciência + digitar **EXCLUIR**
  + modal; apaga só os objetos exportados naquele pacote, com
  auditoria completa. Nunca por padrão, nunca sem exportar antes.

### Importar (`importar_exportar/importar`)
- Envia o `.edg` e mostra **prévia por objeto** com **de/para
  consolidado** (repetidos entre objetos uma vez só) de clientes,
  produtos, serviços e equipamentos. **Objeto/item idêntico já
  existente não mostra de/para**: objeto idêntico (mesmo pacote,
  mesma origem já importada ou pacote desta própria base) é pulado
  sem duplicar; cliente/produto/serviço/equipamento idêntico
  (documento/e-mail, EAN, nome, IMEI/série) é vinculado
  automaticamente. O restante é escolha item a item entre
  **incluir** (cadastrar novo) ou **vincular**. **Nada é gravado
  antes da confirmação** e o resultado é **por objeto** (um falhar
  não derruba o lote; reimportar retoma só os que faltam).
- Registro entra com **número novo** no destino e **todo o
  histórico** (origem, datas, status, itens/valores, anotações,
  financeiro) nas observações/anotações.
- **Idempotente por objeto**: importar o mesmo `.edg` duas vezes
  não duplica (UUID + chave do objeto registrados na base; avisa e
  mostra o registro já criado).
- **Pedido** entra com código novo, itens/trocas disponíveis e
  histórico; **não nasce convertido** (conversão única respeitada).
- Pacote que exige módulo ausente/inativo no destino é **recusado
  sem gravar nada**, listando o que falta e as versões mínimas.

### Relatórios (`importar_exportar/relatorios`)
- Exportações/importações/**exclusões após exportar**/recusas e
  valores por período, direção/status, tipo (OS/venda/pedido) e
  instalação de origem/destino, com últimas exclusões/recusas.

### Configurações
Em **Extras → Configurações do Painel** (schema no manifesto):
tamanho máximo do pacote, levar anexos, refaturar financeiro, status
ao importar, validade padrão do pacote (dias) e retenção da cópia do
pacote no Painel (dias, p/ rebaixar do histórico). O tema segue a
escolha do MapOS (sem campo de tema).

### Senha, permissões e desfazer
Exportar aceita **senha** (pacote cifrado AES-256-GCM, formato 1.2,
manifesto sem cliente/valores) e **validade** (pacote expirado é
recusado). Permissões separadas de **exportar/importar/apagar**
(`pmImportarExportar` = tudo). No histórico: **rebaixar** a cópia do
pacote e **desfazer importação** (trava se já faturado/convertido).
Lote importa registro a registro com progresso/cancelar/retomar;
prévia mostra anexos com miniatura.

## Arquitetura

- Tela só apresentação (controller `MY_Controller` + `layout()`,
  tema da base via variáveis `--mapos-*`, CSS embutido com nonce CSP
  + asset versionado, responsivo PC + celular, rodapé padrão de
  integração).
- Dados **só pelo Painel**: `index.php?api=modulos&route=transferir/…`
  (`buscar`, `exportar`, `previa`, `importar`,
  `excluir_apos_exportar`, `desfazer_importacao`, `pacote_baixar`,
  `historico`, `relatorios`, `config`) com
  a chave da instalação; o pacote é montado/validado pelo Painel e
  viaja em base64 entre tela e Painel.
- Dados nativos só pela **APIv2 via Painel**; equipamentos pelo mesmo
  caminho controlado do módulo Equipamentos (a APIv2 não os expõe).
- Tabelas próprias na base (via Painel): `app_transferir_pacotes`
  (idempotência/auditoria de pacotes) e `app_transferir_auditoria`.

## Documentação

- `docs/FORMATO-EDG.md` — formato do pacote, validação e evolução;
- `docs/FLUXOS.md` — fluxos, regras, limites honestos da APIv2 e o
  caminho para sincronização offline/multiempresas;
- backend no Core: `docs/IMPORTAR-EXPORTAR-BACKEND.md` do Painel
  Master.

Licença: MIT.

## v1.1.2 — Ajuda embutida

Botão "?" de ajuda (objetivo, ações, permissões, limites) declarado no manifesto e servido pelo Painel na tela principal.
