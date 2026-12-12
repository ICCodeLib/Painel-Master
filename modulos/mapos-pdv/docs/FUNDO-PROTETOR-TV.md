# Fundo amigável, protetor de tela e TV corporativa no PDV (v1.0.9; fundo da TV conferido na v1.2.0)

Autor/Criador: **Edgar Meireles** · Licença MIT ·
https://github.com/ICCodeLib/-Map-OS---Painel-Extra

O caixa do PDV (tela normal `pdv`, caixa direto `pdv/caixa` e tela
cheia) ganhou **fundo amigável** atrás dos cards e **protetor de
tela** por inatividade, que pode exibir a **playlist da TV
corporativa** consumida pelo Painel Master. Dados continuam
transitando **só pelo Painel** (`index.php?api=modulos&route=...`),
nunca direto na base.

## Configuração

Declarada no `configSchema` do manifesto — aparece em **Extras →
Configurações do Painel** (seções *Aparência* e *Protetor de tela*) —
na central (seção *Aparência — fundo do
caixa e TV corporativa* + *Protetor de tela*, com **prévia do fundo**),
salvando pela rota existente `pdv/admin/config`.

| Chave | Tipo | Padrão | O que faz |
|---|---|---|---|
| `fundo_tipo` | select `padrao\|cor\|gradiente\|imagem` | `padrao` | Tipo de fundo do caixa. `padrao` = gradiente suave no tema da base (`--mapos-*`). |
| `fundo_cor` | text (hex) | `#1b5e3f` | Cor principal do fundo sólido/gradiente. |
| `fundo_cor2` | text (hex) | vazio | Segunda cor do gradiente; vazio = tom derivado da cor principal. |
| `fundo_imagem_url` | text | vazio | URL da imagem de fundo (https ou caminho da própria base). |
| `tv_corporativa_ativa` | boolean | `false` | Liga o consumo da TV corporativa (polling + fundo/playlist). |
| `protetor_ativo` | boolean | `true` | Liga o protetor de tela. |
| `protetor_minutos` | number | `5` | Minutos de inatividade até o protetor. |
| `protetor_tipo` | select `tv\|imagem\|video` | `tv` | Conteúdo do protetor. |
| `protetor_midia_url` | text | vazio | URL da imagem/vídeo do protetor (fallback quando a TV não tem playlist). |
| `protetor_relogio` | boolean | `true` | Relógio ao vivo + data sobre o protetor. |
| `protetor_nome_empresa` | text | vazio | Nome exibido no protetor; vazio = nome da base/empresa quando disponível. |
| `protetor_nao_com_venda` | boolean | `true` | Com itens/pagamento em curso, o protetor é adiado. |

**Upload de mídia não é no PDV**: fica no módulo **TV Corporativa**
(mídia servida pela base). No PDV, fundo/mídia são campos de **URL**.

### De onde a tela do caixa lê os valores

O controller mescla, para as chaves acima, os valores da **central**
(rota `config` da API de módulos, com fallback para `ping`) com o
`pdv/estado` (e o mesmo no `ajax_estado` do ping de 30s e no admin).
Precedência: valor da **central** **>** valor do `pdv/estado` **>**
padrão do manifesto/JS. A central já reflete o que o Retaguarda do PDV
salvou (sincronização legada `app_pdv_config`, com preferência do
legado na leitura da central) e os padrões do `configSchema` são os
oficiais — padrão divergente do backend (ex.: `protetor_ativo=false`
em `pdvConfigPadrao`) não sobrescreve a central. Assim o fundo/protetor funciona **mesmo
enquanto o backend do PDV no Core (`pdvLerConfig`/`pdvConfigPadrao`)
ainda não conhece as chaves novas**: basta configurar na central. Se o
admin salvar e o backend ainda ignorar as chaves (resposta com
`ignoradas`), a tela avisa em amarelo e aponta para a central — nunca
finge que salvou.

## Como ativar o fundo publicado pela TV Corporativa (v1.2.0)

1. Instale/ative o módulo **TV Corporativa** na mesma base e publique
   uma playlist ou campanha com **fundo** (cor, gradiente ou imagem),
   destinada a **todos**, ao **caixa** ou ao **terminal** desejado
   (prioridade: terminal > caixa > todos; agenda dias/horário vale).
2. No PDV, ligue **`tv_corporativa_ativa`** — em Extras →
   Configurações do Painel → PDV → Aparência
   (Extras → Configurações do Painel → PDV → Aparência, com prévia).
3. Abra o caixa (normal, direto ou tela cheia) com o turno/terminal
   identificado: o fundo da TV **tem precedência sobre o fundo local**
   do PDV e **atualiza sozinho a cada 60s** (polling `tv/terminal`
   via Painel), sem recarregar a tela. Trocar o fundo na TV reflete
   no caixa em até ~1 minuto.
4. Sem playlist/campanha aplicável (ou backend `tv/*` ausente), vale
   o fundo local configurado e o caixa segue normal, sem erro.

## Fundo do caixa

Camada `.pm-pdv-fundo` atrás de todo o conteúdo, com **véu de
contraste** sobre a imagem/cor; os cards continuam **opacos e
legíveis** nos temas claro/escuro. Vale para caixa normal, direto
(standalone) e tela cheia, responsivo PC + celular. Estilo dinâmico
(cor/imagem) é aplicado via CSSOM — a CSP da base não tem
`unsafe-inline` em `style-src`, mas CSSOM é permitido. URL de mídia só
é aceita em `https://` ou caminho da própria base (nada de
`javascript:`/`data:`).

## Protetor de tela

- **Só em tela cheia** (Fullscreen API, botão/F9) **ou no caixa direto**
  (`pdv/caixa`, standalone). Na tela normal dentro do layout da base,
  nunca aparece.
- **Inatividade configurável** (`protetor_minutos`): mouse, tecla,
  toque, rolagem e leitor de código de barras (teclas) reiniciam a
  contagem.
- Conteúdo: **imagem** ou **vídeo** por URL (autoplay mudo, loop,
  `playsinline`) ou **playlist da TV corporativa** (quando
  `tv_corporativa_ativa` e `protetor_tipo=tv`): itens rotacionam por
  `duracao_segundos`, texto/promoção estilizados, relógio ao vivo.
  **Relógio + nome da empresa** são opcionais e ficam sobre a mídia.
- **Qualquer tecla/clique/toque volta** ao caixa: o evento que acorda
  é consumido (não digita na busca, não dispara atalho/botão), o
  estado da venda em andamento fica **intacto** e o foco volta à
  busca. Sair da tela cheia também encerra o protetor.
- Com `protetor_nao_com_venda` e **itens/pagamento em curso** (ou
  modal aberto), a ativação é **adiada** (reconfere em 30s).
- Erro de mídia (URL inválida, bloqueio de CSP, arquivo fora do ar)
  cai para o **fallback relógio/nome** — o caixa nunca quebra.
- Teste rápido: `pdv/caixa?pm_protetor_segundos=3` encurta a
  inatividade para 3s (só o tempo; a elegibilidade tela
  cheia/standalone continua valendo).

## Contrato com a TV corporativa (backend no Core)

Consumido via controller do PDV (proxy server-side, chave do módulo
nunca vai ao navegador), rotas registradas no `permissions_map.php`
pelo patch `php_config` do manifesto (`pmPdvCaixa`/`cSistema`):

- `GET pdv/ajax_tv_terminal?caixa_id=&terminal_id=` → Painel
  `GET tv/terminal&caixa_id=&terminal_id=`, devolvendo
  `{playlist:{id,nome}|null, fundo:{tipo,cor,cor2,imagem_url}|null,
  itens:[{id,tipo:imagem|video|texto|relogio|promocao,titulo,texto,
  midia_url,duracao_segundos,ordem}]}`. Caixa/terminal vêm do estado
  conhecido pela tela (turno aberto/terminal identificado). O
  **fundo da TV**, quando presente, tem precedência sobre o fundo
  configurado no PDV.
- `POST pdv/ajax_tv_exibicao` → Painel `POST tv/exibicao`
  `{playlist_id,item_id,caixa_id,terminal_id,origem:'pdv'}`, a cada
  item da playlist exibido no protetor.
- **Polling leve de 60s** do `ajax_tv_terminal`, só com
  `tv_corporativa_ativa`, atualiza fundo/playlist sem recarregar.
- **Backend `tv/*` ausente (404) ou Painel inacessível**: o proxy
  devolve playlist/fundo vazios com `indisponivel: true` (e
  `registrado: false` na exibição) — o caixa segue normal, sem erro
  na tela do operador.

## CSP e mídia externa (limite honesto)

A base envia CSP restritiva: `img-src 'self' data: blob: https:` e
`media-src` cai no `default-src 'self'`. Na prática:

- **Imagem externa `https`** (fundo, protetor, item da TV): funciona.
- **Vídeo externo** (outro domínio): o navegador **bloqueia**; o
  protetor cai para o fallback. **Vídeo servido pela própria base**
  (mídia do módulo TV Corporativa) funciona.
- Mídia `http://` (sem TLS) também é recusada pela tela do PDV.

## Relatórios

As exibições da TV no protetor são registradas no Painel
(`tv/exibicao`, origem `pdv`, com caixa/terminal) — é o fluxo de
dados desta funcionalidade e alimenta os relatórios do módulo TV
Corporativa. O PDV em si não ganha tabela nem relatório novo nesta
versão; fundo/protetor são apresentação/configuração.
