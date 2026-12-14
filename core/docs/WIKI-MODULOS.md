# Wiki dos módulos — fonte única no manifesto

Cada módulo declara o bloco `wiki` no `mapos-module.json`. Essa é a
fonte que alimenta, sem duplicar texto:

- a **Wiki do Painel** (menu Wiki, busca em tudo);
- a **Wiki nas configurações do módulo** na base (Extras → Config.
  do Painel → grupo do módulo → Wiki — como funciona);
- o **detalhe e a Wiki automática da PM Store** (abas Descrição,
  Recursos, Casos de uso, Configurações e FAQ, mais as capturas).

Módulo sem bloco `wiki` continua ganhando Wiki automática da ajuda
(`ajuda`), das configurações (`configSchema`), das permissões e dos
relatórios declarados — mas a página completa, com casos de uso
passo a passo, só vem do bloco `wiki`. Não invente recurso: escreva
só o que o módulo faz de verdade, em linguagem de quem usa a loja.

## Formato

```json
"wiki": {
  "resumo": "Para que serve, em uma ou duas frases.",
  "onde": "Menu Extras → Nome, na base.",
  "recursos": [{"titulo": "Recurso", "texto": "O que faz e o benefício."}],
  "casos": [{"titulo": "Situação real", "passos": ["Passo 1.", "Passo 2."]}],
  "configuracoes": ["O que dá para ajustar e quem pode."],
  "atencao": ["Limite honesto que o usuário precisa saber."],
  "imagem": {
    "arquivo": "nome-da-imagem.png",
    "legenda": "Tela do módulo (ilustração fiel da tela, modo escuro, marcações numeradas, dados de exemplo)",
    "tipo": "ilustracao",
    "marcacoes": ["1ª área marcada", "2ª área marcada", "3ª área marcada"]
  }
}
```

Mínimo esperado: resumo, onde fica, 6+ recursos, 2+ casos de uso
com passos, configurações/permissões, atenções e imagem com 3
marcações. O teste `tests/wiki.php` confere isso nos módulos
padrão e Pro quando os repositórios estão ao lado do Core.

## Imagem: captura real ou ilustração, sempre declarado

- Imagem em modo escuro, com marcações numeradas no que importa e
  legenda explicando cada número.
- Só declare `"tipo": "captura-real"` para captura de verdade, sem
  dado pessoal nem dado de loja. Hoje só as telas do app Master
  Entregas (módulo Entregas) são captura real.
- Sem captura real, use ilustração fiel da tela (mesmos títulos,
  botões e fluxo) com dados de exemplo e declare
  `"tipo": "ilustracao"` e "ilustração fiel da tela" na legenda —
  nunca fingir print.
- A imagem mora em `assets/wiki/` no Core (servida pela rota da
  Wiki, com whitelist) e uma cópia vai no repositório do módulo em
  `docs/wiki/`, junto do `docs/WIKI.md` gerado do mesmo bloco.

## Cobertura atual

25 módulos com Wiki completa: 19 padrão (Bancada, Compras,
Entregas, Equipamentos, Gerenciador de Impressões, Faturamento,
Importar/Exportar, Integrações Externas, Inventário e Auditoria,
Orçamentos, Crediário do Cliente, PDV, Pedidos & Trocas,
Relatórios, Site, Relógio, Tutorial, TV Corporativa e DDNS) e
6 Pro (Contratos, Franquia, Multifiliais, PM Store, Preços e
Estoque e RH). Cada um com imagem própria — nenhum cai mais na
imagem genérica de configurações.

Limite das imagens: fora o Master Entregas, são ilustrações fiéis
geradas a partir dos recursos reais de cada módulo, não capturas
do sistema rodando; servem para reconhecer a tela e o fluxo, e a
legenda diz isso. Quando houver captura real sem dados pessoais,
troque o arquivo, mude o tipo para `captura-real` e ajuste a
legenda no manifesto e no Core.
