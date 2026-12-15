## 3.2.11

- Sem mudança de uso; sobe junto p/ manter todos os módulos na mesma numeração (APK do entregador identificado com a loja, código de acesso e pagamento/conferência no Financeiro; Core 1.8.11m).

## 3.2.8

- Sem mudança de uso; sobe junto p/ manter todos os módulos na mesma numeração (Entregas ganha o site de rastreio do cliente; Core 1.8.10m).

## 3.2.5

## 3.2.6
- Sem mudança de uso; sobe junto p/ manter todos os módulos na mesma numeração (Compras ganha leitura da foto da notinha com IA; Core 1.8.9m).

- Sem mudança de uso; sobe junto p/ manter todos os módulos na mesma numeração (Crediário do Cliente ganha área do cliente com comprovante Pix; Core 1.8.8m).

## 3.2.3 — tela do caixa (2026-12-12)

- Backend garante o contrato: malote/caixa automático no abrir,
  senha de fechamento conferida no servidor, garantia da OS só
  leitura e emergência identificando o PDV (Painel 1.8.6m).

- Abertura após o login: número do caixa automático das
  configurações (só exibido), número do malote opcional e fundo de
  troco; PDV fechado não mostra a tela do caixa. Atualizar mantém
  o registrado (turno do servidor/local, rascunho da abertura e
  venda em curso do mesmo turno/UUID, sem duplicar).
- Leitor de código de barras/QR (F5/botão): webcam
  (BarcodeDetector/getUserMedia, com fallback) ou leitor
  tradicional no campo focado; o código entra no fluxo da busca
  (OS/pedido importa, produto/EAN/balança adiciona).
- Importar OS mostra a descrição do serviço; garantia só exibida,
  sem editar (prévia, lista e itens da venda).
- F12 mostra a linha discreta de atalhos logo acima do rodapé e
  Fxx executa (F2–F11 também direto; F10 cliente, F11 supervisor);
  F12 de novo é emergência identificando o PDV. Alt+M e demais
  atalhos mantidos.
- Fechar o PDV pede senha (operador logado ou administrador) no
  modal de conferência e só fecha com o backend confirmando;
  offline/sem confirmação não fecha nem enfileira.

## 3.2.0 — essenciais (2026-12-12, Core 1.8.0m)

- Comissão do funcionário vinculado ao vendedor manda na venda; rotas ajax novas no mapa de permissões; erro não deixa a tela carregando.

- Fecha os essenciais aprovados em 2026-12-12 (detalhe na seção abaixo), com permissões por ação semeadas no deploy pelos perfis padrão e herança de quem já tinha o acesso (seedFrom), âncoras do Tutorial e backend no Core 1.8.0m.
- Todos os módulos na mesma numeração (3.2.0); importar o Painel/Core 1.8.0m antes dos módulos.

## Essenciais incluídos na 3.2.0 — essenciais aprovados (2026-12-12)

- Permissões por ação (`pmPdvDesconto/CancelarVenda/Devolucao/Relatorios`),
  conferidas no Painel; sangria segue exigindo autenticação de administrador.
- Suspender venda, orçamento com validade e recuperar/excluir suspensas.
- Consultar venda antiga (nº PDV/base, cliente, serial/IMEI), 2ª via,
  enviar resumo por WhatsApp e devolução parcial (estoque volta; dinheiro
  vira estorno no turno ou vale-troca; Pix/cartão/TEF estornar no
  banco/maquininha/pinpad).
- Vale-troca com saldo/validade; vendedor selecionável e comissão por
  vendedor nos relatórios; leitura X sem fechar; exportar vendas CSV/XLS.
- Pix com QR copia-e-cola gerado pelo Painel e **confirmação manual**:
  sem credencial do banco/PSP não há confirmação automática — o operador
  confere o recebimento e confirma; com `pix_exige_confirmacao`, a venda
  só finaliza com a cobrança confirmada.
- TEF manual (`tef_ativo`): registra NSU/autorização do pinpad, **sem
  acionar o pinpad** (exige integração/credencial do adquirente).
- Serial/IMEI e garantia por item; venda fracionada/pesável e etiqueta de
  balança (EAN-13 prefixo 2, preço ou peso) quando ligados na configuração;
  busca avisa produto sem estoque.
- Abrir gaveta por pulso ESC/POS via impressora térmica (depende da
  impressora ligada à gaveta); troca rápida de operador suspende a venda
  atual e volta ao login (o turno passa a ser o do novo operador).

## 1.6.41 — PHP mínimo 8.2 (2026-12-12)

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

## 1.6.42 — menu consistente + relatórios centralizados (2026-12-12)

- Menu consistente: Frente de Caixa > Retaguarda + PDV; relatórios declarados com permissão p/ a área central (retaguarda esconde quando centralizado). (Core 1.6.25m.)

- Ponte módulo→Painel pelo helper único do Core (`pm_painel_helper.php`, distribuído no deploy): assinatura HMAC v1 (a chave não viaja), usuário da sessão vencendo o corpo, erro sem URL p/ não-admin e TLS verificado (Core 1.6.25m). Controller só delega, sem cURL próprio.
- `minPhpVersion` de 8.5.0 para **8.2.0** (geração 1.6.25m do Core, provado
  rodando em PHP 8.2.32). Sem mudança de comportamento. O módulo roda
  dentro da base: baixar o piso não libera base antiga (MapOS v6 exige
  PHP alto por conta própria).

## 1.6.40 — executáveis Windows: hashes publicados e limites (2026-12-12)

- README ganha a seção "Executáveis Windows": tabela com tamanho e
  SHA-256 do `PDV-Caixa.exe` e da cópia do `PM-Impressao.exe`,
  fonte Go correspondente, o que foi conferido do binário
  (metadados de build `go1.23.4`/trimpath/windows-amd64, funções e
  strings do fonte) e o limite honesto: sem toolchain Go no
  ambiente, sem rebuild — não se afirma identidade bit a bit com o
  fonte atual.
- Duplicação do `PM-Impressao.exe` (cópia aqui + dono no
  Gerenciador de Impressões, hashes iguais conferidos) mantida de
  propósito: remover qualquer cópia quebra a instalação avulsa de
  um dos módulos (PDV sem `requiresModules`; cada ZIP de instalador
  sai da cópia local). Motivo documentado nos dois READMEs.
- Assinatura digital: nenhuma (diretório de segurança/Authenticode
  do PE zerado nos dois `.exe`); SmartScreen pode avisar "editor
  desconhecido" — conferir o SHA-256 publicado. Processo de
  assinatura (signtool/osslsigncode) documentado p/ quando houver
  certificado; nenhum certificado existe hoje.
- Só documentação + versão: nenhum `.exe` nem comportamento mudou.
  Constantes/manifesto/assets sincronizados (`?v=1640`).

## 1.6.39 — rodapé colado embaixo + importar sem botões (2026-12-11)

- **Rodapé do caixa colado na parte inferior** (pedido do Edgar: havia
  espaço inútil abaixo da barra do rodapé e a interface saía do padrão
  combinado). Causa: a barra de status era `position:fixed` e o app
  reservava `padding-bottom:38px` para ela — dentro do sistema a barra
  flutuava sobre o rodapé da base e a interface encolhia; no caixa
  direto/app sobrava faixa vazia. Agora o caixa é coluna flex de altura
  total (`100dvh` no caixa direto/app instalado e em tela cheia):
  interface flexível ocupando todo o espaço acima (só a grade de itens
  rola por dentro) e a barra de status é o último item do fluxo,
  colada embaixo (com safe-area), sem reserva de espaço. Menu de
  chamada abre logo acima do rodapé, no fluxo. Vale PC e celular,
  tema claro/escuro, sem moldura colorida e sem créditos/"?" no caixa.
  Login por senha de operador intacto (só layout).
- **Sem botões de importar na tela do caixa** (Edgar): retirados
  "Importar Pedido"/"Importar OS" da tela — a grade de itens ganha o
  espaço. Importação agora é (a) bipando/digitando na **pesquisa de
  produtos** o QR/código de OS/pedido (`PMOS1:…`, `PMPEDIDO1:…`,
  `OS 123`, `PEDIDO 45`) + Enter, que reconhece e abre a prévia, ou
  (b) pelo **modal de importação (F3)**, buscando/escolhendo por
  teclado (setas + Enter; prévia pronta foca o confirmar). Código de
  produto/EAN continua adicionando produto. Câmera/QR do modal e
  validações do Painel intactos.
- QR bipado resolve sempre pela rota `importar_os` (cross-import do
  Painel): postar `PMPEDIDO1` na rota de pedidos recusava pedindo
  `pedido_id` (provado no ambiente); aba/título do modal acompanham a
  origem da prévia.
- Assets `?v=1639` alinhados à versão do módulo (estavam em 1637).

## v1.6.37 — telas só com o necessário

## 1.6.38 — sem moldura laranja (2026-12-11)

- Retirada a moldura (borda laranja) de botões/cards/módulo: borda
  neutra do tema (`--mapos-border`), padrão do MapOS nativo. Botão
  primário preenchido e widget do Relógio/clima não mudam.

- Textos explicativos removidos/encurtados no caixa e na Retaguarda (parágrafos de orientação, dica de QR/pagamento e "como funcionam as chamadas"); atalhos, erros, confirmações e avisos funcionais curtos mantidos. Caixa sem créditos/"?" como já era. Manifesto encurtado (descrição/ajudas/relatórios/permissões) e nome sem sufixo.

## v1.6.36 — QR de OS e de pedido no caixa (2026-12-11)

- Caixa de QR nas **duas abas** de importar (Pedido e OS): etiqueta
  de OS (`PMOS1`) entra com os valores e, após o pagamento, fatura a
  própria OS pelo processo do sistema (`os/{id}/faturar`: lançamento
  financeiro + status de faturamento configurado); etiqueta de
  pedido (`PMPEDIDO1`) vira **venda do PDV** (conversão única).
  QR de lote do balanço/venda é recusado com orientação para o botão
  QR da barra de pesquisa. Login só com senha de operador intacto.
- Requer Core 1.6.9m (parser QR genérico + cross-import).

## v1.6.35 — Login sem bloqueio que impede testar (2026-12-10)

- Limite de tentativas PRÓPRIO do PDV no Painel (tabela
  `app_pdv_login_tentativas`, chave HMAC sem identificador/IP
  puros): 10 falhas por operador e 100 por IP em 15 min, pausa
  curta de 60 s dobrando com teto de 5 min, mensagem com os
  segundos que faltam e contagem regressiva na tela. Não usa mais
  o `Limite_login` nativo (escopo `usuario` compartilhado com o
  login do sistema: falha no caixa bloqueava o sistema e o teste
  por até 1h, sem nem conferir a senha).
- Só senha errada/identificador desconhecido contam; sem senha
  definida, usuário inativo, sem permissão e erro de banco não
  contam. Sucesso zera o operador; admin definir a senha também
  desbloqueia. Login do sistema não é afetado pela pausa do caixa.
- Recusa nomeia a causa na tela em uma linha
  (`senha_pdv_nao_confere · operador #N`, tentativas restantes) e
  no log do Painel; erro de banco na identidade é 502 nomeado,
  CPF sem coluna orienta ID/e-mail, só inativo é `usuario_inativo`.
- Requer o Core 1.6.5m da mesma entrega (backend do login/limite).

## v1.6.34 — Login sem 502 do banco da base (2026-12-10)

- Core: parse do `.env` da base como o phpdotenv (senha com #/espaço/aspas não é mais mutilada), conexão tenta localhost e 127.0.0.1 (socket x TCP do cPanel), host com porta/socket e diagnóstico curto no 502 (`banco_base_<motivo>`).
- Consultas do login (ID/e-mail) com fallback: exceção não vira mais 502.

## v1.6.33 — Login sem erro 500 e tela enxuta (2026-12-10)

- Login do caixa não vira mais HTTP 500 INTERNAL: consultas
  acessórias (grupo/permissões, turno aberto, schema/config) têm
  fallback p/ base migrada antiga (ex.: sem `permissoes.situacao`)
  e a exceção do Core é logada no servidor com diagnóstico curto.
- Tela de entrada com pouco texto: ID/e-mail + senha do operador,
  erro em uma linha com código curto. Causa detalhada fica no log.
- Requer o Core da mesma entrega (backend do login).

## v1.6.32 — Login do caixa com auto-recuperação de comunicação (2026-12-10)

- Login do operador (ID/e-mail + senha do PDV) não fica mais
  "indisponível" por bloqueio da hospedagem: se o POST JSON ou o
  header da chave forem barrados (WAF/proxy, resposta sem JSON ou
  401), o caixa repete urlencoded com a chave no corpo server-side.
- URL do Painel gravada errada (sem `/app`, http, www) é provada em
  variantes do próprio site com ping autenticado; a URL que responde
  como Painel é usada e regravada na configuração do módulo.
- Chave também vai como Bearer. Resposta válida do Painel (inclusive
  senha inválida) nunca é repetida. Requer Core com o transporte de
  reserva em `api/modulos.php` (mesma entrega).

## v1.6.31 — Banco local (offline) baixa de verdade (2026-12-10)

- **Causa**: `pdv/cache` pagina produtos+clientes na APIv2 (até
  2.000+2.000, 100/página = até 40 chamadas no Painel), mas o
  controller cortava a chamada em **30s** — base grande nunca
  baixava. E a falha era **engolida em silêncio**: a barra só dizia
  "sem cache", sem causa; o ping de 30s ainda disparava downloads
  sobrepostos e, se o estado inicial falhava, o JS nem tentava.
  Sessão perdida no caixa standalone virava "HTTP 200 sem JSON"
  genérico (a base devolve a tela de login).
- **Correção**: timeout próprio de **120s** no `ajax_cache`
  (150s no navegador), erro com HTTP/código, download **ao abrir o
  caixa, ao abrir o turno, ao reconectar e a cada
  `cache_atualizacao_minutos`** (em erro, nova tentativa a cada
  2 min, nunca sobreposta), **botão "Baixar banco local"** na barra
  de status (visível também com caixa fechado) e no modal da fila.
- **Barra honesta**: baixando / atualizado (hora + produtos +
  clientes) / desatualizado há X min / **ERRO ao baixar com a causa
  exata** no título e no log local (sessão expirada nomeada, chave/
  URL do Painel, timeout, offline desativado, sem rede, IndexedDB
  bloqueado/sem espaço — gravação confirmada antes de dizer
  "atualizado"; reserva em localStorage só se o IndexedDB falhar).
- Diagnóstico local: mesma causa precisa, timeout próprio e
  reserva na chave que o caixa lê (`kv_cache`). Assets `?v=1631`.

## v1.6.30 — Conferência: filtros no topo e aprovados ocultos (2026-12-10)

- Filtros da conferência de fechamentos (período, caixa, operador, estado) movidos para o **topo** da seção, antes dos pendentes.
- **Fechamentos aprovados ocultos por padrão** na lista do período, com contagem dos ocultos; marque **“Mostrar aprovados”** (ou filtre Estado = Conferido) para vê-los. O recém-aprovado continua visível uma vez, destacado, para conferir o efeito da aprovação.
- Assets `?v=1630`.

## v1.6.29 — Aprovação de conferência destravada (2026-12-10)

- Quem fechou pode aprovar o próprio fechamento como autoaprovação auditada (antes qualquer outro usuário com permissão geral bloqueava para sempre e o botão ficava desabilitado).
- Erro ao aprovar/divergir aparece na própria seção de conferência, com diagnóstico, sem sumir no topo da tela.
- Assets `?v=1629`.

## v1.6.28 — Login do caixa: comunicação robusta + diagnóstico preciso (2026-12-10)

- **Problema real (Edgar)**: senha do operador criada, login por e-mail e
  por ID recusado com "Login do caixa indisponível no momento" — a tela
  escondia HTTP/código e a causa (comunicação caixa→Painel), parecendo
  problema de senha. Definir a senha na central não testa a chave/URL
  gravadas na base (`pm_mapos-pdv_painel.json`).
- **Diagnóstico preciso na tela** (sem expor chave nem senha): HTTP,
  código do Painel, causa provável e ação — chave inválida/revogada
  (401 `UNAUTHORIZED`: reimplantar o PDV p/ regravar a chave), módulo
  desconectado (403), URL do Painel errada/Core antigo sem a rota
  (404), banco da base inacessível ao Painel (502), redirect p/ outro
  host, resposta não-JSON (WAF/erro PHP), falha de rede/DNS/SSL
  (cURL), configuração ausente/ilegível — com a URL chamada (sem a
  chave), versões do Painel/PDV e a base.
- **Comunicação robusta** (caixa, Retaguarda e diagnóstico): URL
  normalizada (gravada com `/index.php` no fim não vira
  `/index.php/index.php`), redirect seguido **só no mesmo host**
  (http→https mantendo método/corpo; outro host não recebe chave nem
  senha), User-Agent próprio (WAF bloqueia o padrão do cURL), JSON
  tolerante a aviso PHP antes do objeto e uma nova tentativa em falha
  de conexão/DNS. Diagnóstico local testa `ping` autenticado pela
  chave (health público escondia chave revogada) e mostra
  HTTP/código/causa.
- **Backend no Core (lib.php, sem mudar a geração)**: gravar a
  configuração do módulo normaliza a URL pública, não emite/revoga
  chave sem URL, restaura a chave anterior se a gravação na base
  falhar e deploy/atualização/reativação só marcam "connected" com a
  configuração gravada.
- Login continua **só com a senha do operador** (e-mail ou ID/crachá/
  CPF). Assets `?v=1628`.

## v1.6.27 — Login só pela senha do operador (2026-12-10)

- Login do caixa simplificado (decisão do Edgar): só a senha de acesso do PDV definida pelo admin no cadastro de operadores; sem depender da senha da base/autofill.
- Corrigida regressão: JS não remove nem bloqueia mais senha preenchida (quebrava o login no navegador).
- Tela clara: não é a senha do sistema; primeiro acesso orienta o admin a definir a senha de cada operador. Sem senha definida, mensagem orienta onde definir.
- Assets `?v=1627`. Requer Core com backend atualizado (lib.php) junto.

## v1.6.26 — Senha de acesso do PDV por operador (2026-12-10)

- **Alternativa garantida de entrada no caixa**: o administrador
  (pmPdvAdmin) define uma **senha de acesso do PDV** por operador
  em Retaguarda → **Operadores e senha do PDV** ou em Extras →
  Configurações do Painel → PDV → **Operadores**. Se a senha da
  base não conferir no login do caixa (senha salva antiga do
  aplicativo instalado, hash truncado/legado, usuário duplicado),
  o Painel tenta a senha do PDV do operador identificado
  (ID/crachá/CPF/e-mail) e, conferindo, autentica igual ao fluxo
  normal (sessão da base, permissão de caixa/Retaguarda, usuário
  ativo, limite de tentativas da base) — sem tocar a senha da base.
- **Segurança**: só admin define/troca/remove (permissão reconferida
  no Painel contra a base), mínimo de 6 caracteres com confirmação,
  remoção com confirmação, guardada **só como hash**
  (`password_hash`, tabela `app_pdv_operador_senhas` via Painel),
  nunca exibida de novo nem guardada no navegador; a recusa de
  login não revela se o operador tem senha do PDV.
- **Diagnóstico**: entrada pela senha do PDV fica registrada
  (auditoria `login_senha_pdv`, método `senha_pdv` no log) e a tela
  de escolha avisa "Você entrou com a senha de acesso do PDV";
  a tela de entrada e a mensagem de recusa lembram que ela entra
  no mesmo campo de senha. Assets `?v=1626`.

## v1.6.25 — Configurações locais do PDV instalado sem rolagem (2026-12-10)

- **Sem rolar a página (PC)**: configurações locais (web do app,
  página local do `.exe` e página de arquivo do pacote) em grade
  compacta `100dvh` — todas as configurações visíveis, sem rolagem
  vertical/horizontal no tamanho típico; só logs/prévia/diagnóstico
  rolam por dentro. Celular empilha.
- **Só no PDV instalado**: link na entrada e página
  `pdv_caixa/diagnostico` aparecem somente com `pm_app`/terminal
  (PWA standalone revela pelo `display-mode`); na web comum o link
  some e a rota responde aviso curto (403), sem configurações.
- **Impressora em lista**: página local do `.exe` lista as
  instaladas no Windows (nome/padrão/status); na web do app e no
  modal do caixa, seleção entre padrão do sistema/conhecidas, com
  fallback honesto ("Outra impressora") — navegador não enumera o
  Windows, a lista completa é do lançador.
- **Impressão sem confirmação em um clique**: botão ativa a
  silenciosa, fixa a impressora escolhida como padrão do Windows
  (`.exe`) e mostra o estado (ativa/desligada, impressora, padrão
  atual); `--kiosk-printing` vale na próxima abertura do caixa.
- **Sincronização autopreenchida**: tempo do banco local nasce do
  padrão da central (`cache_atualizacao_minutos`, lido pelo Painel
  server-side), nunca vazio; valor local salvo continua valendo.
- **Testar rede atualiza o banco local e mostra logs**: na web do
  app, o teste baixa o cache p/ o IndexedDB do caixa e registra
  rede/Painel/cache nos logs exibidos na própria tela (sem sessão
  de operador, avisa honestamente que o download exige entrar uma
  vez); no `.exe`, testa a base, registra e devolve logs/diagnóstico
  na tela (banco local vive no perfil do caixa).
- Entrada do caixa sem a mensagem "(sem login)" no botão de
  configurações locais. Assets `?v=1625`; `.exe` recompilado
  (testes Go + vet Windows; sem Windows real nesta leva).

## v1.6.24 — Login do aplicativo: senha salva não entra mais no lugar da digitada (2026-12-10)

- **Causa raiz do `senha_nao_confere` só no instalador/app**
  (formato=bcrypt, registros=1, mesma senha entrava na web): o
  instalador abre Edge/Chrome com **perfil próprio do terminal** e
  a **senha salva nesse perfil** (antiga, de antes da troca) era
  preenchida automaticamente sem o operador perceber — inclusive
  **de novo após o erro limpar o campo e focar**, e a digitação
  por cima concatenava salva+digitada. A detecção antiga só
  avisava (o envio ia mesmo assim) e qualquer tecla no campo
  (Tab/Shift) marcava a senha como "manual", desligando o aviso.
  Servidor/codificação não eram o problema: provado no ambiente
  de teste com senha com `@ # ç ã % + & =` e espaço interno
  entrando na web nativa, no PDV multipart e no PDV urlencoded.
- Correção na tela de entrada (`pm_pdv_entrada.js`): senha do
  caixa é sempre digitada/colada — valor que aparece sem
  digitação é **removido com aviso** (abertura, foco, timers e
  após erro), envio com senha automática é **bloqueado**,
  "manual" só conta edição de verdade, ID pré-preenchido é
  selecionado ao focar (digitação/leitor substitui, nunca
  concatena) e o splash não rouba mais o foco de quem já está
  num campo (timer de saída focava o ID 360ms depois).
- POST do login igual ao da web: `application/x-www-form-urlencoded;
  charset=UTF-8` (antes multipart via FormData) +
  `accept-charset="UTF-8"` no formulário (sem JS também).
- Diagnóstico na tela passa a trazer `cliente=app_instalado|
  terminal|navegador` e `senha_automatica=sim|nao`.
- Assets `?v=1624` em todas as telas (entrada, caixa, Retaguarda,
  diagnóstico e SW): o `?v=` parado em 1620/1621 fazia o perfil
  do aplicativo segurar JS antigo em cache.
- Versão coordenada: **1.6.24** é a mesma geração do gate de
  configurações locais só no PDV instalado (trabalho paralelo na
  mesma versão; manifesto já bumpado aqui).

## v1.6.23 — Aprovar/divergir com efeito visível na Retaguarda (2026-12-10)

- Ao aprovar ou marcar divergência, a seção mostra confirmação
  destacada (Redução Z, estado novo, quem conferiu e quando), o
  fechamento **sai dos pendentes** na recarga, a linha do período
  fica destacada e abre o detalhe com a trilha de auditoria.
  Lista/detalhe informam `conferido_por_nome`. Antes o retorno era
  só um aviso no topo da tela e parecia que nada tinha acontecido.
- Assets `?v=1623`.

# Changelog

## v1.6.22 — Conferência de fechamentos + mensagens na Retaguarda (2026-12-10)

- **Mensagens do PDV não apareciam na Retaguarda (causa raiz)**: a
  tela só lia `comunicacao/pendentes` sem caixa — chamada de
  supervisor vai para a TV e nunca entrava; histórico, destinos e
  envio eram exclusivos da chave da TV no Core, o erro era
  silencioso e confirmar emergência era recusado ("não exige
  confirmação"). Agora a Retaguarda (só `pmPdvAdmin`, conferido no
  Painel) lista **ativas + histórico** com entregas/confirmações,
  **envia mensagem** aos caixas/TVs (destino nomeado) e **confirma
  ciência** de chamada/emergência; contador de ativas na aba e erro
  visível. Rotas novas `ajax_mensagens_historico`,
  `ajax_mensagens_destinos`, `ajax_mensagem_enviar`,
  `ajax_mensagem_confirmar` no `permissions_map`.
- **Conferência de fechamentos**: lista já informa
  `pode_aprovar`/`motivo_nao_aprovar` — quem fechou com outro admin
  ativo vê o botão Aprovar desabilitado com o motivo (antes só
  tomava 403 ao clicar e parecia quebrado); admin único vê o aviso
  de autoaprovação auditada. Divergência pede o motivo **inline**
  (sem `prompt()`, que some/bloqueia em app instalado).
- Assets `?v=1622`.

## v1.6.21 — Fundo/protetor com imagem da biblioteca da TV (2026-12-10)

- URL relativa da biblioteca (`uploads/pm-tv/...`) resolve contra a raiz da base: fundo do caixa e protetor não quebram mais em `/pdv/caixa`. Sem mídia/playlist, o protetor mostra a **imagem padrão** da TV Corporativa (config `imagem_padrao_url`) antes do relógio/nome.

# Changelog

## v1.6.20 — Chamada do caixa chega à TV + diagnóstico de entrega (2026-12-10)

- **Causa raiz (Edgar nunca viu/ouviu chamada na TV)**: a tela logada
  da TV (`tv_corporativa/tela`, polling `tv/terminal`) **nunca
  recebia** o campo `comunicacao` do Painel — só a tela pública
  vinculada (`tv_exibir`) recebia. Corrigido no Core (`tv/terminal`
  com `comunicacao`, tela identificada por `?dispositivo_id=`) e na
  TV v1.6.3 (fila de POSTs serializada contra o CSRF regenerado).
- **Fila do supervisor na Retaguarda**: Mensagens e chamadas lista
  as solicitações ativas de qualquer caixa (mesmo com destino só-TV)
  com **Confirmar ciência**; confirmar não esconde da TV.
- **Diagnóstico de entrega** na Retaguarda
  (`pdv/ajax_diagnostico_comunicacao` → `comunicacao/diagnostico`):
  destino resolvido do cliente/supervisor, dispositivos online/
  offline, som/voz efetivos e a última chamada/supervisor/mensagem
  com estado (aguardando/entregue/exibida na tela/expirada) e o
  motivo quando não entregou. O retorno da chamada no caixa já
  avisa na hora se nenhum dispositivo do destino está online.
- Assets `?v=1620`.

## v1.6.19 — Instalador refeito, login no app e impressora (2026-12-10)

- **Causa raiz (login só falhava no app e botão de impressão
  morto)**: a CSP da base é `script-src 'self'` **sem nonce**
  (nonce só no `style-src`) — todo o JS inline de
  `pdv_entrada.php`/`pdv_diagnostico.php` era bloqueado pelo
  navegador. No navegador o form nativo mascarava; no app
  instalado (perfil próprio, sem sessão quente) morriam a
  renovação de CSRF (403 sem retry), o alerta de senha salva
  (autofill) e o splash; no diagnóstico, rede/config/logs e o
  teste de impressão nunca ligavam.
- JS das duas telas externalizado para
  `assets/js/pm_pdv_entrada.js` e `pm_pdv_diagnostico.js`
  (mesma origem, declarados no manifesto), com `pm_app=1` do
  servidor reconhecendo o app mesmo sem `display-mode: standalone`.
- Actions/fetch/destinos/redirects **relativos à origem atual**:
  URL do instalador divergente da `base_url` (http×https,
  www×sem www) não perde mais sessão/CSRF da janela do app.
  Manifest `start_url` e link de diagnóstico preservam `pm_app=1`.
- **Teste de impressão de verdade** (diagnóstico sem login e
  página local): conteúdo pré-renderizado, largura 58/80 mm por
  classe + `@page` nomeadas no CSS (sem `<style>` dinâmico, que a
  CSP bloqueava), largura salva nas configurações locais e aviso
  ao abrir a impressão na impressora padrão.

- **Instalador refeito**: pacote limpo (só `PDV-Caixa.exe` com logo
  solto + `dados/`), lançador com modos `--configuracoes`,
  `--teste-impressao`, `--diagnostico`, `--listar-impressoras` e
  `--reparar-login`; configurações locais sem login servidas pelo
  próprio .exe em 127.0.0.1, com **seleção da impressora instalada
  no Windows** (vira a padrão do caixa), **teste de impressão real**
  na escolhida (58/80 mm), iniciar com o Windows, atalho, tela
  cheia, diagnóstico de rede/internet e **logs carregados
  automaticamente ao abrir** (atualizar/exportar .txt). Assets `?v=1619`.

## v1.6.18 — Auditoria definitiva de layout (2026-12-10)

- **Zero atributo `style=`** em views/controllers/JS (CSP da base
  bloqueia): título da cobrança e ponto do crediário viraram classes;
  documentos standalone do instalador (`instalar.html`,
  `configuracoes-locais.html`) e a página offline do service worker
  usam `<style>`/classes próprios, fora da CSP da base.
- **CSS embutido (nonce) idêntico ao externo** `pm_pdv.css` nas duas
  views (caixa e Retaguarda): unificadas as regras que só existiam
  num lado (instalador/config-abas do embutido do caixa; bobina/
  prévia do comprovante, fechamentos e campo inválido do externo;
  a Retaguarda estava com subconjunto antigo). Classes usadas e não
  definidas criadas (`pm-pdv-item-*`, `pm-pdv-pag-card`,
  `pm-pdv-sb-clone`).
- **Bordas na cor dos botões do tema** (`--mapos-primary`) na
  Retaguarda/admin (cards, fieldsets, fechamentos, instalador,
  resultados, navegação), entrada e diagnóstico; **caixa mantém o
  visual próprio**, sem mudança de fluxo.
- **Reforço anti-reset da base** (`layout.css` `:where(.v5-shell) *`
  com `!important`): propriedades críticas (display/width/padding/
  margin/border/background/border-radius/appearance) com
  `!important` nas regras escopadas em `#pm-pdv-app` + bloco final
  de reforço, preservando a cascata e o responsivo do caixa.
- Assets `?v=1618`.

## v1.6.17 — Animação de abertura do PDV instalado (2026-12-10)

- **Splash ao abrir o PDV instalado no PC**: logo PDV / Frente de
  Caixa (código de barras no gradiente do caixa), nome e barra de
  carregamento por ~1,1 s, com fade para o login/escolha. Só no
  aplicativo/terminal (token do instalador ou janela standalone),
  uma vez por abertura da janela (`sessionStorage`), nunca no
  navegador comum nem ao recarregar.
- **Sem atrasar a operação**: qualquer tecla/clique pula na hora e
  o primeiro caractere digitado/lido pelo leitor de crachá vai para
  o campo de ID; foco no campo ao sair. Respeita
  `prefers-reduced-motion` (sem animação, ~200 ms). Card de entrada
  com fade de entrada suave. De quebra, atributos `style=` da tela
  de entrada viraram classes (CSP da base bloqueia `style=`,
  guia item 77). Assets `?v=1617`.

## v1.6.16 — Redução Z + verificação dos fechamentos (2026-12-10)

- **Redução Z ao fechar o caixa/turno** (operador, Retaguarda
  remota/offline e fechamento offline sincronizado): numeração
  sequencial **geral da base**, snapshot congelado (formas,
  vendas/cancelamentos, sangrias/suprimentos, fundo, esperado ×
  contado × diferença, operador/caixa/terminal, abertura/
  fechamento), **idempotente** (fechar de novo não duplica) e
  backfill cronológico dos fechamentos antigos.
- **Modal pós-fechamento Imprimir/Não** no caixa (sem travar) e
  oferta de impressão no fechamento remoto, no layout da bobina
  configurado (58/80 mm, mesmo renderizador do comprovante);
  **reimprimir** na Retaguarda a partir do snapshot.
- **Conferência de fechamentos** como primeira aba da Retaguarda:
  pendentes em destaque, filtros período/caixa/operador/estado,
  detalhe com trilha de auditoria, aprovar ou divergência com
  **motivo obrigatório**, estados pendente/conferido/divergente —
  só `pmPdvAdmin` (rota + conferência no Painel). **Sem
  autoaprovação** quando há outro admin ativo; admin único aprova
  com exceção auditada (`autoaprovacao`).
- Relatório `pdv-fechamentos` declarado no manifesto (área central)
  e bloco `fechamentos` na fonte `pdv/relatorios`. Assets `?v=1616`.
  Contrato: `docs/REDUCAO-Z.md`.

## v1.6.15 — Login do app instalado sem senha salva antiga + caixa fechado só com opções dele (2026-12-10)

- **Login só falhava no aplicativo instalado** (`senha_nao_confere`,
  base/e-mail certos, navegador entrava): `autocomplete`
  `username`/`current-password` fazia o Edge/Chrome da janela do
  app preencher a **senha salva antiga** sem o operador perceber.
  Campos agora `autocomplete="off"` (caixa compartilhado, login
  por ID/crachá + senha digitada, sem autocapitalize/correção);
  preenchimento automático que escapar do `off` é **detectado e
  avisado na tela** (conferir em Mostrar ou apagar e digitar;
  atualizar/remover a senha salva do aparelho), com botão
  Mostrar/Ocultar, aviso de Caps Lock, senha limpa após erro,
  envio duplicado barrado (já existia) e origem
  (app instalado/terminal/navegador) + `senha_automatica` só no
  log do servidor e como contexto ao Painel — sem senha e sem
  comprimento na tela (`senha_chars` já é só do log do Painel).
  Assets `?v=1615` (estavam em 1613: perfil do app segurava JS
  antigo) e rodapé da entrada atualizado.
- **Caixa fechado**: sem turno, só **Abrir caixa**,
  **Configurações locais** (app local/aplicativo instalado:
  impressora, impressão silenciosa, cache, logs deste aparelho)
  e **Sair** (`pdv_caixa/sair`, volta ao login do PDV sem logoff
  da base; Sair também na escolha pós-login). Operação inteira
  invisível e inacessível antes de abrir o turno (faixa,
  botões da barra de status, cobrança/importação/chamada,
  banner, protetor e atalhos F2/F4/F6/F7/F8/chamada barrados);
  barra de status só informa. Estado já renderizado no servidor.
- **Diagnóstico local sem login** (`pdv_caixa/diagnostico`, view nova
  no manifesto): botão na tela de login do aplicativo e link nas
  configurações locais do caixa fechado; configurações do terminal,
  teste de rede/internet (aparelho, base com latência, Painel via
  base sem expor URL/chave), impressora padrão, teste de impressão
  58/80 mm e logs locais exportáveis — nenhum dado da base.
  Página local do instalador com teste de rede do PC até a base e
  instruções claras de como ver (login/caixa fechado/.bat/logs).

## v1.6.14 — Central de configurações organizada (2026-12-10)

- **Central organizada**: rótulos/ajudas curtos na central de configurações (grade de módulos sem rolagem horizontal, seções em chips, campos alinhados em grade, Salvar sempre visível).
- Rótulos/ajudas longos encurtados (Vendas, formas de pagamento, Comprovante, Instalador, Comunicação, Aparência, Protetor, Offline). Tema do PDV mantido (configuração própria da tela isolada).

## v1.6.13 — Login do caixa sem 403 de token velho (2026-12-10)

- **Erro 403 ao autenticar**: o token CSRF da base regenera a cada
  POST; a tela de login aberta há um tempo (ou com outra aba/janela
  do sistema postando) enviava o token velho e o POST caía em 403
  HTML antes de chegar ao controller — sem renovação nem retentativa.
  Agora o token é lido do cookie no envio, os envios são
  serializados e, num 403/sem JSON, a tela renova em
  `pdv_caixa/token` (rota pública, sem sessão nem permissão de
  caixa antes de autenticar) e repete uma vez; persistindo, mostra
  mensagem amigável com o HTTP, nunca 403 cru. Mesmo padrão na
  tela de escolha pós-login.

## v1.6.12 — Login conferindo duplicados + configurações locais sem login + teste de impressão (2026-12-10)

- **Senha correta recusada (`senha_nao_confere`)**: o validador do
  Painel conferia só a PRIMEIRA linha com o e-mail (LIMIT 1, sem
  filtrar situação) — usuário duplicado com o mesmo e-mail (inativo/
  antigo na frente) sombreava o ativo e a senha certa não conferia,
  enquanto o login nativo (situacao=1) entrava. Agora confere TODAS
  as linhas do e-mail/CPF (ativos primeiro), variantes de
  codificação de senha com acento (latin1/windows-1252/NFC/NFD,
  promovendo o hash ao padrão), hash bcrypt truncado com diagnóstico
  próprio (`hash_truncado`) e diagnóstico preciso no log do Painel
  (registros duplicados, formato/comprimento do hash, banco e
  instalação conferidos — base errada aparece) + orientação na tela.
  Validador único também na autorização de sangria (e-mail com
  números não vira ID).
- **Configurações locais sem login**: o pacote do instalador ganha
  `dados/Configuracoes-Locais.bat` + `dados/configuracoes-locais.html`
  — URL do caixa, nome, impressora padrão, impressão
  silenciosa/automática, iniciar com o Windows, atalho, tela cheia,
  cache e largura da bobina, lendo/gravando `dados/pdv-caixa.json`
  no PC, sem login, sem dados da base e sem operação de caixa; ao
  fechar, reaplica atalhos/iniciar/impressora.
- **Teste de impressão** nas configurações locais: página de teste
  no layout do comprovante e na largura configurada (58/80 mm, com
  régua), na impressora padrão, sem logar nem abrir turno.

## v1.6.11 — Destino da chamada de clientes nas Configurações (2026-12-10)

- **Campo de escolha em Extras → Configurações do Painel → PDV →
  Comunicação**: "TV que exibe a chamada de clientes (dispositivo ou
  grupo)" lista nomeada (Todas as TVs, grupos e dispositivos ativos
  do tipo TV, com local/grupo e online/offline) — nada de digitar id.
  É o mesmo campo da TV Corporativa (TV de chamada de cliente),
  sincronizado ao salvar nos dois lados; destino legado tipo+id é
  preservado até a primeira escolha nova.
- **Retaguarda conferida**: só uso diário (turnos/caixas abertos,
  sincronização, relatórios, mensagens/chamadas); nenhuma
  configuração restou nela — o texto de orientação aponta para as
  Configurações do PDV.

## v1.6.10 — Retaguarda de uso diário + instalação/configurações na central + QR com informações (2026-12-10)

- **Retaguarda enxuta (pedido do Edgar)**: só uso diário em abas,
  abrindo em **Turnos e caixas abertos** (incl. fechar caixa
  offline), sincronização/conflitos, relatórios e mensagens/chamadas
  (pendentes com confirmação de ciência; emergência em destaque).
  Atalho discreto p/ a central; ajuda "?" atualizada.
- **Instalação/configuração de uso único na central** (Extras →
  Configurações do Painel → PDV): baixar instalador genérico/por
  caixa/por terminal (gerar token com confirmação), criar caixa,
  vincular terminal e **todas** as configurações — venda, formas de
  pagamento ativas (novas chaves `forma_*`), permissões do caixa
  (`permissao_*` + sangria), comprovante com **editor e prévia ao
  vivo**, instalador/impressora (iniciar com o Windows, atalho, tela
  cheia, impressora, impressão silenciosa/automática), comunicação,
  aparência com prévia do fundo, protetor e offline. Contrato
  genérico novo no Core: `centralActions`/`centralPreview` no
  manifesto (CSRF com fila/renovação, sem 403 ao baixar/gerar token).
  Cliente padrão segue por id (busca da antiga tela não foi levada).
- **QR do comprovante com informações ao lado**: venda/OS, número,
  data, valor, empresa, "Aponte a câmera para consultar…" e o código
  em texto — no editor (central), impressão real, reimpressão e
  offline (mesmo renderizador). 80 mm lado a lado; 58 mm empilha sem
  cortar. Respeita mostrar número/data do layout.


## v1.6.9 — Instalador organizado + ícone + login do instalador corrigido (2026-12-10)

- **Bug real corrigido**: e-mail com números (ex.: `usuario123@exemplo.com`)
  era normalizado para "ID 123" e o PDV instalado recusava dados
  corretos. Agora quem tem `@` é e-mail (verificado primeiro), ID/
  crachá continua, e **CPF** também identifica. Erro mostra
  diagnóstico (`senha_nao_confere`, `email_nao_encontrado`…) e a base,
  sem expor senha; indisponibilidade/configuração continua com
  mensagem própria. Tela de login mostra a base/terminal.
- **Logo/ícone no PDV-Caixa.exe** (ícone embutido via rsrc,
  `instalador-windows/pdv-caixa.ico` + `build.sh` recompila com ele).
- **Instalação melhor**: opções na Retaguarda (Instalador do caixa) e
  na central — iniciar junto com o Windows, atalho na área de
  trabalho, tela cheia, impressora padrão, impressão sem confirmação
  e **imprimir automaticamente ao finalizar** (desligável). Na
  primeira abertura o lançador aplica via `dados/instalar.ps1`
  (perfil do usuário, sem admin/senha); reaplicar por
  `dados/Instalar-PDV.bat`.
- **Pastas organizadas**: na pasta instalada fica só o
  `PDV-Caixa.exe`; config, atalhos, scripts, ícone e logs na
  subpasta `dados/` (`.exe` lê `dados/pdv-caixa.json`, com fallback
  p/ pacote antigo).

## v1.6.8 — PDV sempre autentica ao abrir (2026-12-10)

- Abrir o PDV pede ID/leitor + senha mesmo já logado na base; recarregar em operação não pede de novo.
- Com turno aberto do operador, entra direto no caixa após autenticar.
- Sem turno: PDV local (instalador/caixa direto) confirma **abrir o PDV** ou **somente configurações** (Retaguarda, conforme permissão); no navegador, só questiona se quer **abrir o caixa** (sem configurações nessa pergunta).
- Sem permissão de PDV: recusa amigável sem logoff da base; 2FA conclui sem senha nova.


## v1.6.7 — Chamadas cliente/supervisor/emergência, autenticação de sangria/suprimento, barra fixa (2026-12-10)

- F12 abre o menu de chamada; F12 de novo chama o **cliente** na TV
  de chamada (tela/voz educadas, cliente/OS quando houver, sem
  motivo interno); 1–6 chamam o **supervisor** discreto; **E** é
  emergência com confirmação (supervisão + caixas/Retaguarda).
- Sangria/suprimento exigem autenticação de administrador
  (`pmPdvAdmin`) no ato por padrão — autorização pontual, sem
  trocar usuário/turno/venda, senha nunca guardada, offline
  bloqueado, auditoria operador × autorizador.
- Caixa sem créditos/rodapé de integração e sem "?"; barra de
  status fixa na viewport, acima de modal/protetor. Retaguarda com
  ajuda "?", banner de emergência e configuração nova.

## v1.6.6 — Editor de layout do comprovante com prévia ao vivo (2026-12-10)

- **Retaguarda → Configuração → Comprovante** vira editor completo do
  layout de impressão, com **exemplo ao vivo em bobina** (58/80 mm)
  atualizando a cada alteração, usando o mesmo renderizador da
  impressão real do caixa/reimpressão.
- Editável: nome/documento/endereço/telefone/logo (URL) da empresa,
  cabeçalho livre, título, campos exibidos (cliente, operador,
  caixa/terminal, data/hora, nº venda/OS, código do item, descontos,
  pagamentos, troco), rodapé livre, largura 58/80 mm, fonte
  compacto/normal/grande, 1/2 vias (2ª via — cópia), QR da venda/OS
  (PMOS1/PMVENDA1, só com número; PNG via `mpdf/qrcode` na base, sem
  lib sai o código em texto) e chave Pix impressa. Texto livre sempre
  escapado (HTML não entra no cupom). Só `pmPdvAdmin` edita.
- Chaves `comprovante_*` no `configSchema` (seção Comprovante da
  central) sincronizadas com `app_pdv_config` como as demais;
  padrões = cupom anterior. Código do item e nome do cliente passam
  a ser gravados p/ reimpressão fiel. Impressora padrão/impressão
  silenciosa inalteradas. Contrato: `docs/COMPROVANTE.md`.

## v1.6.5 — Retaguarda + fechar caixa offline + lançamento amigável + barra em 2 partes (2026-12-10)

- **Administração agora é Retaguarda**: menu **Extras → Frente de
  Caixa → Retaguarda** (antes Administração) + **PDV**, título/textos/
  ajudas da tela, manifesto e docs atualizados. Rota `pdv/admin` e
  permissões (`pmPdvAdmin`/`pmPdvCaixa`) mantidas; caixa isolado fora
  da base mantido.
- **Fechar caixa/turno offline pela Retaguarda**: fechamento
  administrativo de turno aberto sem contato com o terminal, só
  `pmPdvAdmin`, com esperado por forma, contagem opcional, motivo
  obrigatório e auditoria completa; turno marcado fechado pela
  Retaguarda/offline. Fila que sincronizar depois reconcilia sem
  duplicar (UUID idempotente) e sem reabrir: venda/movimentação entram
  como **ajuste pós-fechamento** visível na Retaguarda, fechamento da
  fila só confirma o já fechado e divergências continuam conflito
  para conferência. Contrato em `docs/OFFLINE.md`.
- **Lançamento financeiro amigável**: descrição ao faturar vira
  “Venda PDV · Caixa X · Venda Nº N · Operador: Nome” (OS paga no PDV,
  fiado/crediário identificados); UUID só interno/auditoria, nunca na
  descrição nem em observações visíveis (venda/OS/crediário revisados;
  sangria/suprimento não geram lançamento financeiro).
- **Barra de status em 2 partes**: fixa (caixa, online/offline,
  usuário, turno) + deslizante em looping quando não couber (banco
  local, fila/pendências, sincronização, logs, Solicitar/mensagens,
  versão), pausando no mouse/toque/foco, sem roubar foco; barra fina
  de uma linha no PC e no celular horizontal;
  `prefers-reduced-motion` desliga o deslize (rolagem manual).

## v1.6.4 — Administração em abas + instalador sem 403 + menu Frente de Caixa (2026-12-10)

- Configurações/administração reorganizadas: compactas no padrão da base,
  **abas** (uma seção por vez) e **sub-abas** na configuração (Comprovante,
  Venda, Formas, Permissões, Comunicação, Aparência, Protetor), salvar
  sempre visível, campos/busca em tamanho normal, textos curtos — sem
  campo cortado nem rolagem sem fim (PC e celular).
- **Menu Extras**: **Frente de Caixa** é o item principal (grupo no padrão
  nativo da base), com subitens **Administração** (primeiro, `pmPdvAdmin`) e
  **PDV** (`pmPdvCaixa`, tela isolada em nova janela) — separação caixa ×
  administração mantida, grupo visível p/ quem tem alguma das permissões.
- **403 ao criar/baixar o instalador corrigido**: os formulários comuns
  (criar caixa/terminal, gerar token) carregavam o token CSRF de quando a
  página abriu; qualquer POST ajax no meio regenerava o token e o envio
  caía em 403. Agora o JS mantém os campos ocultos sincronizados, renova
  o token via `pdv/ajax_token` antes de enviar e repete POST ajax que
  tomou 403 (admin não tinha rota de renovação). Erro 403 cita a
  permissão da tela (pmPdvAdmin no admin).

## [1.6.3] - 2026-12-10

- **Solicitação discreta na barra de status** (ajuda/troco/sangria/falar com o gerente): sai o botão laranja chamativo da faixa e o modal; fica o botão **🔔 Solicitar (F12)** na barra de status, painel compacto logo acima dela com motivos rápidos + motivo livre e retorno na própria barra, sem interromper a venda.
- **Barra de status mais fina**: uma linha só, texto compacto (conexão/cache/fila/logs/mensagens legíveis, rolagem horizontal se faltar espaço).
- **Caixa só operação**: removidos os botões **Administração do PDV** e **Sistema** da tela do caixa — administração só pela tela própria (menu Extras).
- **Modal de pagamento sem rolagem**: campos, espaçamentos e botões menores e proporcionais à altura da tela; formas/valores/botões cabem inteiros no PC e no celular.
- **PDV horizontal no móvel**: layout otimizado deitado (landscape baixo compacto, cobrança em 3 colunas), manifest `orientation: landscape`, tentativa de travar horizontal em tela cheia/app instalado e aviso discreto de girar em retrato, sem quebrar a operação.
- **Importar OS pelo QR code**: em Importar OS, leitura pela **câmera** (quando o aparelho tem `BarcodeDetector`; câmera liberada só na tela do caixa), pelo **leitor de código** ou digitando/colando o conteúdo. Formato documentado p/ a geração futura em `docs/QR-OS.md` (`PMOS1:os=<id>;base=<base>`, sem dados sensíveis), validado pelo Painel (formato/base/OS importável) com a mesma prévia da busca.

## [1.6.2] - 2026-12-10

- "Chamar TV / administrador" não cai mais em HTTP 403 sem JSON: POSTs do caixa serializados (CSRF da base regenera a cada POST e chamadas em paralelo disputavam o token), renovação automática do token via `ajax_estado` com uma retentativa e erro com diagnóstico útil (rota, token/sessão/permissão `pmPdvCaixa`, reimplantar pelo Painel). Assets versionados (`?v=162`) para o navegador não segurar JS antigo.

## [1.6.1] - 2026-12-10

- Login do caixa: erro volta à tela de login com mensagem amigável (nunca JSON cru; JSON só para ajax de verdade) e sucesso entra direto no caixa, mesmo sem JavaScript.
- Validação robusta espelhando o login nativo: senha com espaços aparados, ID do leitor com prefixo/zeros/separadores, e-mail sem diferenciar maiúsculas e hash legado (md5/sha1/sha256/texto) conferido e promovido a `password_hash`; Painel desatualizado/chave inválida avisa indisponibilidade em vez de "senha inválida", com diagnóstico em log sem senha/hash.

- Login próprio do PDV isolado por ID/crachá (leitor) ou e-mail + senha, validado server-side via Painel (`pdv/usuario_login`), sem exigir e-mail no campo e sem expor e-mail/hash ao navegador; erro claro de ID/senha inválidos, limite de tentativas e 2FA preservados.
- Instalador isolado com configurações locais (`pdv-local.json`: URLs base/caixa/Painel sem credencial, caixa/terminal, impressora padrão, impressão silenciosa `--kiosk-printing`, frequência do banco local) e logs locais com rotação/exportação.
- Barra de status com banco local atualizado/desatualizado, última verificação, frequência configurável e pendências; offline→sincronização idempotente conferidos.

## [1.5.0] - 2026-12-10

- **Relatórios centralizados de verdade**: com a opção "Relatórios centralizados" ligada em Extras → Configurações do Painel e o módulo Relatórios instalado na base, menu/abas/botões de relatório somem da tela deste módulo e os relatórios aparecem só na área central (módulo Relatórios). Desligando a opção, voltam a aparecer aqui e somem da área central. Sem o módulo Relatórios instalado, nada some: os relatórios continuam neste módulo. A rota do relatório continua existindo (o card da área central abre ela).

- **Cobrança em modal amplo (pedido do Edgar)**: finalizar pagamento
  abre em modal com mais espaço — formas, valores, recebido/troco,
  cliente (só se necessário/chamado) e fiado/crediário — com fluxo
  inteiro **sem mouse**: `F4` abre a cobrança (na coluna fica só o
  resumo total/restante/cliente + botão Cobrar), `Enter` avança
  forma → recebido → Finalizar, `Alt+1`…`Alt+5` preenche o restante
  na forma, `F7` identifica o cliente dentro do modal, `F4` dentro
  do modal finaliza, foco **preso no modal** (Tab circula) e `Esc`
  volta aos itens **sem perder a venda nem os valores digitados**.
  Campos só numéricos mantidos (máscara/validação da v1.4.1); erro de
  validação aparece no modal e, se o campo inválido é de item/
  desconto, o modal fecha e foca o campo.
- **Caixa sempre em tela isolada fora do MapOS**: o acesso ao caixa
  (`pdv`, item do menu Extras) redireciona para o standalone
  `pdv/caixa` (sem sidebar/topbar/menus da base, token de terminal
  preservado). O item do menu Extras do caixa aponta direto para
  `pdv/caixa` com `openInNewWindow` (nova janela/app, nunca embutido
  no MapOS); links caixa↔administração também abrem em nova janela.
  Administração continua item/tela própria (`pdv/admin`, com layout
  da base e permissão própria).
- **Chamada do caixa em F12, tecla escolhível**: atalho padrão muda
  de F10 para **F12**; a tecla é configurável (`chamada_tecla`:
  F12/F10/F11/sem tecla) na central (Extras → Configurações do
  Painel → PDV → Comunicação) **e** na Administração do PDV, mesma
  chave sincronizada pelo Painel (`app_pdv_config`). Na TV a chamada
  aparece **sem botão de confirmação** — só a tela da chamada com
  100% de foco no PDV chamando, som mantido, expira e volta à
  programação (payload `exige_confirmacao:false`, `acoes:[]`; TV
  Corporativa v1.5.1). Mensagem do administrador mantém
  confirmar/recusar/fechar.
- **Avisos fora da área de pagamento (bug relatado pelo Edgar)**:
  mensagens de cache, atualização, sincronização e offline ficavam
  no meio do pagamento; agora vivem **somente na barra de status**
  (rodapé: cache atualizado/offline/fila/sync, texto curto + detalhe
  no title) e na **área de mensagens** abaixo da faixa — nunca sobre
  pagamento/itens, sem cobrir a operação nem roubar foco
  (`feedback` sem `scrollIntoView`). Erro de validação da cobrança
  continua no modal de cobrança (é da operação, não aviso de
  cache/sync).
- **Solicitações do caixa p/ tela específica**: motivos rápidos
  categorizados (ajuda, troco, sangria, gerente, outro + motivo
  livre) vão como tipo `solicitacao_caixa` para o destino próprio
  configurável por dispositivo/grupo na TV (tela dos caixas/
  supervisão), com fila dedicada (caixa/operador/motivo/hora), som
  configurável, sem botão de confirmação (expira/retorna) e
  histórico registrado no Painel.
- Assets `?v=150`.

## [1.4.1] - 2026-12-10

- **Correção (bug relatado pelo Edgar): campo de valor aceitava
  texto.** Agora TODOS os campos de valor/quantidade do caixa —
  pagamentos por forma, recebido/troco, desconto no total e por
  item, preço editável, quantidade, fundo de troco (abertura),
  sangria/suprimento e conferência do fechamento — e os numéricos
  do admin (desconto máximo %, prazo do fiado, id do cliente
  padrão, minutos do protetor, operador permitido do terminal,
  cliente/turno/desconto dos ajustes de conflito de sincronização)
  só aceitam números:
  - digitar letra/símbolo é bloqueado (`keydown`/`beforeinput` +
    sanitização no `input`, cobre autofill/IME); moeda com
    **máscara em centavos pt-BR ao digitar** (`12345` → `123,45`,
    `1234567` → `12.345,67`; vírgula/ponto não alteram, a máscara
    posiciona a vírgula); quantidade inteira só dígitos
    (quantidade fracionária importada de Pedido/OS intocada é
    mantida; ao editar, vira inteira); percentual com uma vírgula
    e até 2 casas;
  - **colar/arrastar sanitizado**: só os dígitos do texto entram,
    no lugar da seleção (`abc123,45xyz` em campo vazio/selecionado
    → `123,45`; `R$`/sinal de menos descartados, nunca negativo);
  - `inputmode="decimal"` (quantidade/id: `"numeric"`), `pattern`
    e `autocomplete="off"` — teclado numérico no celular;
  - **validação no envio**: inválido/negativo/acima do permitido
    (desconto > subtotal ou > valor do item, recebido < dinheiro,
    percentual fora de 0–100, minutos fora de 1–240 etc.) não
    finaliza/salva, com mensagem clara, campo destacado e foco
    nele. Valores vindos do servidor/importação são formatados ao
    preencher (`1.234,56`).
  - Busca de produto/cliente **não** é campo de valor: continua
    livre (leitor de código de barras, Enter, atalhos F2/F4/F6/
    F7/F8/F9/F10/Esc e Enter forma→forma→Finalizar intactos).
- **Controller reforçado** (sem mudar contrato): os ajax de
  abertura/fechamento/movimentação/finalização, ajustes de conflito
  e salvar configuração recusam centavos/quantidade em texto
  (`"123abc"`), negativos e fora da faixa com erro JSON claro, em
  vez de truncar/clamp silencioso; id de operador do terminal idem.
  A fila offline (`ajax_sync`) segue validada pelo backend do
  Painel (centavos), como antes.
- Assets `?v=141`.

## [1.4.0] - 2026-12-10

- **Chamada do caixa p/ TV/administrador**: botão **🔔 Chamar (F10)**
  na faixa do caixa (normal, direto e tela cheia), modal leve com
  motivos rápidos ou motivo livre opcional (`Enter` envia, `Esc`
  cancela, só teclado), identificando caixa/terminal/operador do
  estado atual via Painel (`comunicacao/chamar`). Feedback de destino
  sem travar a venda (foco volta à busca); anti-spam <10s do backend
  volta como aviso (amarelo) e o botão espera 10s. Offline avisa e
  não chama (venda segue pelo cache).
- **Banner de mensagem do administrador**: polling ~10s silencioso
  (`comunicacao/pendentes?contexto=pdv`), banner no fluxo abaixo da
  faixa — não cobre itens/pagamento, não rouba o foco, caixa sem
  rolagem mantido. Fila uma por vez com contador e contagem de
  expiração; **Confirmar/Recusar/Fechar** por botão ou
  `Alt+C`/`Alt+R`/`Alt+X`, registrado via `comunicacao/acao` com o
  usuário logado; expira sozinho sem registrar ação; mensagem nova
  acorda o protetor de tela.
- **Permissão**: reusa `pmPdvCaixa` (caixa/admin) nas três rotas
  novas (`ajax_chamar`, `ajax_mensagens`, `ajax_mensagem_acao`,
  registradas no patch `php_config`); nenhuma permissão nova.
- **Administração/relatório**: seção "Chamada do caixa e mensagens do
  administrador" no admin do PDV explicando o fluxo e onde configurar
  destino/som (módulo TV Corporativa); relatório `pdv-comunicacao`
  declarado no manifesto (fonte `comunicacao/historico`) p/ a área
  central de relatórios. Contrato completo: `docs/COMUNICACAO.md`.
  Assets `?v=140`.

## [1.3.0] - 2026-12-10

- **Caixa sem cortes** (pedido do Edgar: campos ainda cortando):
  corrigidas as causas — `min-height` fixo do app e card de
  pagamento com `overflow:hidden` cortavam Finalizar/Cancelar em
  tela baixa. Agora o caixa encolhe de verdade em 1366×768,
  1280×720 e celular, **sem rolar a página** (só a grade de itens
  rola internamente; secundário some antes de cortar).
- **Cliente oculto por padrão**: irrelevante na venda comum; só
  aparece ao chamar (**F7** ou botão discreto “Cliente (F7)”) ou
  quando necessário (fiado/crediário com valor, `exigir_cliente`,
  cliente padrão configurado, cliente já identificado). O espaço
  liberado vai para os **itens** (coluna mais larga, linhas mais
  baixas, mais itens visíveis).
- **Pagamentos compactos**: uma linha por forma (forma + valor),
  recebido/troco legíveis, teclado igual (Enter avança, atalhos
  mantidos, foco visível). No celular o caixa empilha sem rolar:
  itens flexíveis no meio, pagamento compacto embaixo.
- **Preparado p/ gateways futuros de recebimento** (módulos de
  gateway p/ Painel e MapOS, ainda não implementados): registro
  declarativo de forma/provedor (`formas_gateway`), estados
  pendente/aprovado/recusado/expirado, referência externa única
  por provedor, conciliação (`pdv/pagamentos`,
  `pdv/pagamentos/estado`) e relatório por provedor/estado.
  Formas manuais atuais seguem iguais; forma de gateway declarada
  sem provedor aparece desabilitada com aviso. Contrato:
  `docs/GATEWAYS-PAGAMENTO.md`.

## [1.2.0] - 2026-12-10

- **Cliente só no PAGAMENTO** (pedido do Edgar): o bloco de cliente
  saiu da tela principal do caixa e mora compacto no card de
  pagamento — buscar/cadastrar/selecionar ali (**F7**), termômetro do
  crediário discreto mantido, sem atrapalhar a venda rápida sem
  cliente. **Fiado/crediário continua exigindo cliente identificado**
  no pagamento (tela e backend); `exigir_cliente` idem.
- **Cliente padrão configurável** (`consumidor_final_cliente_id`):
  seleção por **busca ou id** no admin do PDV e por id na central
  (Extras → Configurações do Painel → PDV → Vendas, com sincronização
  legada corrigida no Core — antes o valor da central não chegava ao
  backend). Venda finalizada sem cliente identificado é lançada nele
  **online e offline (ao sincronizar)**, no lugar do genérico
  “Consumidor Final” automático; a tela mostra quem é o padrão e o
  nome é resolvido pelo Painel quando só o id foi informado. Cliente
  padrão excluído na base gera erro claro, sem trocar a configuração
  em silêncio.
- **BUG do botão de inserir corrigido**: a linha de resultado da busca
  era um botão sem rótulo de ação (pesquisava, mas não se via como
  inserir). Agora cada resultado tem botão **“Inserir”** visível
  (produto) / **“Selecionar”** (cliente), a linha continua clicável,
  **setas ↑/↓ + Enter** navegam/inserem, Enter na busca mantém o
  leitor de código de barras (exato vence) e o **foco volta à busca**
  após inserir — no caixa normal, direto e tela cheia, online e
  offline (cache).
- **Sem mouse revisado**: F2 busca · F4 pagamento/finalizar · F6
  desconto · **F7 cliente no pagamento** · F8 cancelar · F9 tela
  cheia · Esc fecha resultados/modal e volta à busca · Enter no
  pagamento avança de forma em forma até o Finalizar · foco visível ·
  Tab preso no modal. O **ping de 30s não rouba mais o foco** de quem
  está digitando (antes `renderTurno`/`renderPagamentos` derrubavam o
  foco a cada ping). Caixa continua cabendo em `100dvh`, sem rolagem
  de página.
- **Baixar instalador do caixa visível**: card em destaque no topo da
  **Administração do PDV** com download genérico, **por caixa**
  (`pdv/instalador?caixa_id=`) e **por terminal** (gera token e
  baixa), mais botão na seção Configuração e orientação na central.
- **Caixa × administração separados**: caixa só operação de venda
  (sangria/suprimento/fechar caixa são operação e ficam), link
  discreto “Administração do PDV” só para administrador; administração
  em tela/rota própria (`pdv/admin`, permissão `pmPdvAdmin`) com
  instalador, caixas/terminais, relatórios e configurações. Admin
  compacto: nav de seções fixa + seções recolhíveis (menos rolagem).
- **PDV-Caixa.exe + login por ID/crachá**: o ZIP do instalador traz
  executável Windows (Go, fonte em `instalador-windows/`) que abre o
  caixa direto em janela de aplicativo do Edge/Chrome com a URL já
  configurada, sem pedir/guardar/transmitir senha. A tela de login
  aceita **ID do usuário ou leitura do crachá** (leitor + Enter →
  senha) além do e-mail, resolvendo o e-mail via Painel server-side.
- **Fundo pela TV Corporativa conferido/completado**: com
  `tv_corporativa_ativa`, o fundo publicado na playlist/campanha
  destinada ao caixa/terminal (terminal > caixa > todos) tem
  precedência sobre o fundo local e atualiza por polling de 60s sem
  recarregar — passo a passo em `docs/FUNDO-PROTETOR-TV.md`.

## [1.1.0] - 2026-12-10

- **PDV OFFLINE sincronizando com o MapOS através da API do Painel**:
  cache local em IndexedDB (produtos, clientes, configuração, formas
  de pagamento, caixa/terminal e operador via `pdv/cache`, com
  versão/timestamp/hash, renovado periodicamente e ao reconectar) e
  **fila persistente** de operações (abertura de turno, vendas,
  sangria/suprimento, cancelamentos e fechamento) que sobrevive a
  fechar/recarregar e envia sozinha ao reconectar (evento online,
  polling e botão **Sincronizar agora**) por `pdv/sync` em lote,
  idempotente por UUID, com resultado por operação.
- Venda offline completa pelo cache (busca produto/cliente, itens,
  desconto, dinheiro/PIX/cartão registro manual, comprovante 80mm
  marcado **OFFLINE**, cancelar venda ainda não sincronizada).
  **Fiado/Pagar Depois bloqueado offline** (limite/termômetro do
  cache podem estar desatualizados) — na tela e no backend.
- **Conflitos** (preço/estoque mudado, cliente/produto excluído,
  turno fechado, fiado offline) não somem nem travam a fila: ficam
  registrados e o administrador aceita mesmo assim, ajusta
  (cliente/turno/desconto) ou descarta com motivo em Administração →
  Sincronização offline (`pdv/sync/conflitos|resolver`), com
  relatório de enviadas/pendentes/conflitos por período e terminal
  (`pdv/sync/relatorio`, declarado em `reports` como
  `pdv-sincronizacao`, somado ao relatório existente).
- Barra de status com online/offline, pendências na fila, conflitos,
  última sincronização e erro; **service worker do caixa direto**
  (`pdv/sw`, escopo `pdv/`) para abrir `pdv/caixa` offline após o
  primeiro acesso online (ajax nunca em cache). Configuração
  `offline_ativo` na central (seção Offline). Contrato e limites:
  `docs/OFFLINE.md`.

## [1.0.10] - 2026-12-10

- Relatórios centralizados: manifesto declara `"reports"` (relatório deste módulo aparece na área de relatórios do módulo Relatórios Avançado, quando instalado na base, com card ligando para a tela daqui) e `relatorios_ativos` no `configSchema` (seção Relatórios, padrão ligado; desligar esconde só da área central — o relatório continua neste módulo).

## [1.0.9] - 2026-12-10

- **Fundo amigável do caixa** (normal, direto `pdv/caixa` e tela
  cheia): camada atrás dos cards com véu de contraste (cards opacos/
  legíveis), padrão em gradiente suave no tema da base; tipos
  `padrao|cor|gradiente|imagem` (imagem por URL; upload fica no
  módulo TV Corporativa).
- **Protetor de tela** por inatividade configurável, só em tela cheia
  ou no caixa direto: imagem/vídeo por URL (autoplay mudo, loop) ou
  **playlist da TV corporativa** via Painel (`tv/terminal`, polling
  leve de 60s; exibição registrada em `tv/exibicao` com origem
  `pdv`), relógio + nome da empresa opcionais, volta com qualquer
  tecla/clique/toque sem perder a venda (foco retorna à busca) e é
  adiado com venda/modal em curso. Backend `tv/*` ausente (404)
  degrada sem quebrar o caixa; erro de mídia cai para relógio/nome
  (vídeo externo é bloqueado pela CSP da base — documentado).
- Configuração nova no `configSchema` (seções Aparência/Protetor de
  tela da central) e no admin do PDV com **prévia do fundo**,
  salvando por `pdv/admin/config`; a tela do caixa lê os valores da
  central (rota `config`, fallback `ping`) mesclados ao `pdv/estado`,
  funcionando mesmo sem o backend do PDV conhecer as chaves novas.
  Rotas `ajax_tv_terminal`/`ajax_tv_exibicao` registradas no
  `permissions_map`. Detalhes: `docs/FUNDO-PROTETOR-TV.md`.

## v1.0.8
- Busca de clientes corrigida (resultados abrem para cima, visíveis; erro aparece na lista).
- Vendedor = usuário logado, sem campo na tela do caixa.
- Barra de status de conexão no rodapé do caixa (base, usuário, caixa/terminal/turno, Painel/PDV, rede, data/hora).

## [1.0.7] - 2026-12-10

- Integração Pagar Depois (módulo `mapos-pagar-depois` implantado):
  a forma Fiado valida limite/saldo real do cliente na finalização
  (acima do limite bloqueia, exige admin ou pede confirmação no
  caixa, conforme a central), registra o uso e mostra o disponível
  ao selecionar o cliente; sem fiado e com cliente identificado,
  registra pagamento no ato no histórico do crediário; cancelar a
  venda estorna o uso. Ponto discreto do termômetro no seletor de
  cliente (sem texto, nunca no comprovante). Sem o módulo
  implantado, o PDV segue como antes.

## [1.0.6] - 2026-12-10
- Caixa sem rolagem de página (cabe na viewport, só a grade de itens rola; teclado/leitor, foco visível), administração dos PDVs separada do caixa (link só p/ admin), ícone Lucide no menu Extras e permissões `pmPdvCaixa` (caixa/admin; técnico não abre) + `pmPdvAdmin` (só admin). Correções de overflow em caixa e administração.

## [1.0.4] - 2026-12-10
- Rodapé de integração padrão: "Integração extra via Painel Master", versão do Painel e do módulo, © Painel Master e link do GitHub do projeto.

# Changelog — PDV / Frente de Caixa

## [1.0.3] - 2026-12-10
- **PDV em tela cheia** (pedido do Edgar): botão **⛶ Tela cheia** na
  faixa do caixa (Fullscreen API, alterna entrar/sair; atalho `F9`,
  `Esc` sai) põe **só o PDV** em tela cheia, sem sidebar/topbar/menus
  da base. O controller libera `fullscreen=(self)` na
  `Permissions-Policy` das telas do caixa (mesmo padrão da Bancada
  para câmera). Imprimir o comprovante sai da tela cheia antes (o
  cupom fica fora do elemento em tela cheia). Sem suporte no
  navegador/aparelho (ex.: iPhone), o botão desabilita com explicação.
- **Caixa direto / standalone** (`pdv/caixa`): mesma view, mesmo JS e
  fluxo completo do caixa (abrir caixa, itens, pagamento, finalizar,
  sangria/suprimento, fechamento, últimas vendas), **sem o layout da
  base** — acessível direto por URL própria para atalho, sem abrir o
  MapOS todo junto. Login/sessão da base mantidos (`MY_Controller`,
  rotas `caixa`/`manifest` registradas no `permissions_map` pelo
  patch do manifesto) e dados só pelo Painel, como antes. Botão
  **Caixa direto** na tela normal abre em nova aba; no standalone há
  **← Sistema** para voltar. Rodapé de conexão/versões mantido.
- **Manifest do caixa** (`pdv/manifest`, `display: standalone`,
  `start_url: pdv/caixa`, ícones da base) + tags de app na tela
  standalone para instalar/adicionar à tela inicial abrindo direto no
  caixa; link do manifest com `crossorigin="use-credentials"` (a rota
  exige a sessão). Guia de atalho (PC/Android/iPhone) em
  `docs/ACESSO-DIRETO.md`. Assets versionados `?v=103`.

## [1.0.2] - 2026-12-10
- **Configurações na central do Painel**: `configSchema` completo no
  manifesto (seções Geral, Vendas, Caixa, Comprovante e Aparência, com
  ajuda em cada campo) para a tela **Extras → Configurações do Painel**:
  nome padrão do caixa, exigir cliente, desconto máximo (%),
  consumidor final, prazo do fiado, sangria exige admin, largura/
  cabeçalho/rodapé do comprovante e tema. Salvamento na central
  sincroniza a configuração legada do PDV (`app_pdv_config`).
- **Continuam na administração do PDV** (`pdv/admin`): formas de
  pagamento ativas e permissões (listas/objetos), além dos relatórios;
  a tela ganhou aviso/link para a central, sem remover o formulário.

## [1.0.1] - 2026-12-09
- **Visual de PDV comercial, mais colorido**: faixa de status do
  caixa/operador em gradiente, itens grandes e legíveis, TOTAL
  gigante em painel escuro, botões grandes coloridos por função
  (finalizar verde, cancelar vermelho, desconto laranja/amarelo,
  sangria/suprimento azul, buscar azul), formas de pagamento como
  cartões coloridos com ícone (tocar preenche o restante), grade de
  produtos rápidos clicáveis, cards com acento por seção; tema
  claro/escuro pelas variáveis `--mapos-*`, responsivo PC+celular,
  atalhos e ids preservados. Administração harmonizada, mais sóbria.
- **Importar Pedidos e OS na venda**: botões "Importar Pedido" e
  "Importar OS" com modal de busca/prévia (rotas novas
  `pdv/importar_pedido` e `pdv/importar_os` no Painel). Itens entram
  na grade com selo de origem e são removíveis; cliente selecionado;
  crédito de troca vira desconto geral uma única vez (fora do limite
  de desconto do caixa). Finalizar marca o pedido faturado/importado
  com vínculo à venda; OS é faturada na própria base com anotação de
  pagamento (sem venda duplicada/estoque em dobro). Origem gravada em
  `app_pdv_vendas.origem_tipo/origem_id` (auditoria), idempotência por
  UUID mantida. Sem o módulo Pedidos na base, importar pedido
  responde mensagem clara (`PEDIDOS_NAO_INSTALADO`) — PDV segue sem
  `requiresModules`.

## [1.0.0] - 2026-12-09
- **Módulo novo, independente** (sem `requiresModules`: vende direto no
  balcão, não depende de Pedidos). Menu Extras → PDV / Frente de Caixa
  (rota `pdv` sem prefixo), PHP 8.5+, Painel 1.4.12m+.
- **Tela do caixa**: abertura de turno com fundo de troco; busca de
  produto por código/nome/EAN com campo focado e Enter adiciona
  (leitor), resultados clicáveis; grade de itens (quantidade, preço,
  desconto por item, cancelar item com motivo); desconto no total com
  máximo configurado; cliente opcional com busca + cadastro rápido em
  modal (`cadastros/cliente` via Painel) e vendedor; pagamentos
  múltiplos (dinheiro com recebido/troco, PIX, cartão crédito/débito,
  fiado — registro manual, sem TEF/gateway) com soma/restante/troco;
  finalizar; sangria/suprimento com motivo; fechamento com conferência
  por forma (esperado × contado, diferença); últimas vendas do turno
  com reimpressão e cancelamento com motivo.
- **Comprovante 80mm** (58mm opcional) por impressão do navegador, ao
  finalizar e na reimpressão.
- **Atalhos**: F2 buscar, F4 pagamento/finalizar, F6 desconto, F8
  cancelar venda, Esc fechar modal/voltar à busca.
- **Administração**: configuração (comprovante, exigir cliente, desconto
  máximo, sangria exige admin, formas ativas, permissões de
  desconto/cancelar/fechar), operadores/turnos/fechamentos com
  divergências e relatórios do período (por forma, por operador,
  ticket médio, cancelamentos, sangrias/suprimentos) com filtro de datas.
- **Contrato com o Painel** em centavos (`pdv/estado`, `pdv/caixa/*`,
  `pdv/movimentacao`, `pdv/produtos`, `pdv/clientes`,
  `pdv/venda/finalizar|cancelar`, `pdv/vendas`, `pdv/admin/*`); tela só
  apresentação, chave do deploy nunca vai ao navegador, erro mostra a
  URL sem a chave, rodapé discreto de conexão/versões.
- **UUID no cliente** por venda/movimentação (`crypto.randomUUID` com
  fallback) — preparação offline idempotente, ainda não ativa
  (`docs/OFFLINE.md`).
- CSS embutido com nonce CSP + assets externos idênticos versionados
  `?v=100`, tema `--mapos-*` com fallback, responsivo PC + celular,
  CSRF da base renovado nas respostas ajax.

## v1.0.5
- Créditos padronizados: autor/criador Edgar Meireles (rodapé, README, LICENSE MIT e manifesto).
- Entrada direta `pdv_caixa`: login da base e retorno automático ao caixa (destino fixo, sem open-redirect); manifest PWA por terminal.
- Caixas e terminais nas configurações (admin): cadastro, vínculo, operador permitido, ativo/inativo; turno/venda registram caixa+terminal; relatórios por caixa/terminal.
- Instalador do caixa em ZIP (atalhos Windows/Linux, página PWA, instruções), sem credencial.
