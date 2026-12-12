# Bancada — documentação individual

## Funcionamento
1. Técnico logado na base abre Extras → Bancada: o Painel lista OS da
   APIv2 e filtra as do técnico (`tecnico.id` = usuário logado) mais as
   importadas por ele (`app_bancada_os_importadas`).
2. Busca importa qualquer outra OS **em aberto/em andamento** para a
   bancada dele. **Filtro de status** (rota `bancada/os` do Painel): OS
   encerrada não entra nas listas — etapas **finalizada, faturada e
   cancelada** da tabela `os_status` da base (a etapa decide, nunca o
   nome do status; a APIv2 traz `etapa`/`status_id` e, sem etapa, o
   Painel consulta `os_status` no banco da base). Mantidas: orçamento,
   aberta, em andamento e aguardando. Busca que encontra OS encerrada
   devolve `avisos`/`ocultadas` e a tela avisa (amarelo); importar OS
   encerrada (`bancada/importar_os`) é recusado com mensagem clara;
   abrir pelo número (`bancada/os_detalhe`) mostra em consulta com
   `aviso`/`encerrada`.
3. Laudo: `PATCH /os/{id}` campo `laudo_tecnico` via Painel + anotação
   curta de registro. Anotações: `POST /os/{id}/anotacoes` (textos
   longos quebrados em partes pelo Painel, limite da API ~240 chars).
4. Foto/vídeo: captura no navegador (`getUserMedia`/`MediaRecorder`),
   pacotes para `bancada/gravar_chunk` (temporário na base),
   `bancada/finalizar_anexo` entrega ao Painel, que faz
   `POST /os/{id}/anexos` (multipart) na APIv2. Vídeo máx. 120 s.
5. Pedido: rota `pedidos/criar` do Painel com origem OS.
6. Tela cheia (`bancada/tela_cheia[/<os_id>]`): mesma bancada sem o
   layout da base (standalone), no modelo aprovado pelo Edgar: topo
   no tema da base "Bancada Técnica" (seletor de câmera, Ligar Câmera,
   zoom com slider, Espelhar), vídeo grande com estado vazio
   ("Nenhuma câmera ativa no momento"), cards laterais com títulos em
   caixa alta coloridos (ORDEM DE SERVIÇO / CONTROLE DE BANCADA /
   LAUDO / ANOTAÇÕES TÉCNICAS), cronômetro grande centralizado,
   Iniciar Serviço verde / Finalizar Serviço laranja; cores do tema
   da base (`--mapos-*`), responsivo. Cronômetro é só do navegador
   (sem persistência). Laudo e anotação enviados dali voltam para a
   tela cheia (`voltar=tela_cheia`).
7. Anexos da OS (normal e tela cheia, partial `bancada_anexos.php`):
   grade de miniaturas a partir do resumo do Painel em
   `bancada/os_detalhe` (id/nome/tipo/extensão/tem_miniatura — sem URL
   Bearer nem caminho interno); clicar abre lightbox (imagem ampliada,
   vídeo reproduz, documento abre/baixa). O binário vem de
   `bancada/anexo/<os>/<anexo>[?miniatura=1|?download=1]` (sessão +
   `pmBancada` no `permissions_map`), que pede ao Painel
   (`bancada/anexo_arquivo`, só chave da Bancada) e este baixa da
   APIv2 (`GET /os/{id}/anexos/{anexo}`) com a credencial da
   instalação. Tipo fora da lista segura (imagem/vídeo/pdf/texto)
   vira download; sempre `nosniff` + CSP `sandbox`. Sem Range (a
   base não suporta): vídeo carrega inteiro ao abrir.
8. Tema da tela cheia: standalone precisa dos atributos do `<html>`
   da base — `temaAtributosHtml($configuration)` (classe `dark`,
   `data-tema` da cor, preferência do usuário) + `tema.js` +
   `layout.css`. Só `tema.js` não basta: ele lê localStorage e a
   preferência gravada no usuário/servidor não chegava à tela.
9. Câmera: o controller sobrescreve `Permissions-Policy` nas telas da
   Bancada (`camera=(self), microphone=(self)`, resto bloqueado) e
   acrescenta `media-src 'self' blob:` à CSP da base, pois a base
   bloqueia câmera/microfone por padrão.

## Dados e tabelas
- `app_bancada_os_importadas` (os_id, usuarios_id) — só o Painel acessa.
- Laudo/anotações/anexos são nativos da OS na base.

## Arquivos implantados pelo Painel
`application/controllers/Bancada.php`,
`application/views/bancada/bancada.php`,
`application/views/bancada/bancada_tela_cheia.php`,
`application/views/bancada/bancada_anexos.php`,
`assets/css/pm_bancada.css`,
`assets/js/pm_bancada.js`, menu Extras, rota em `permissions_map.php`
(patch `php_config`), config `application/cache/pm_mapos-bancada_painel.json`.

## Limites conhecidos
- Câmera/microfone exigem HTTPS (ou localhost) e permissão do navegador.
- Formato do vídeo depende do navegador (webm ou mp4).
- A lista de OS do técnico lê até 100 OS recentes da API e filtra no Painel.
- Vídeo anexo sem Range/seek progressivo (base não suporta): carrega inteiro.
