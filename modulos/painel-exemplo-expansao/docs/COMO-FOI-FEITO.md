# Como foi feito — expansão de exemplo

1. **Manifesto** `mapos-module.json` igual ao dos módulos de base,
   mais `"target": "painel"`. É esse campo que separa expansão do
   Painel de módulo de base: sem ele, o Painel trata como módulo de
   base (menu Extras, patches, deploy).
2. **Tela** declarada em `painelScreens` (`screens/main.html`). Sem
   declaração, o padrão é `screens/main.html`.
3. **Dados** só pela API de conexão: a tela declara os escopos em
   `apiScopes` e pede rotas pela ponte `postMessage`. O Painel
   confere sessão de admin + escopos do manifesto antes de responder;
   a tela nunca vê chave, cookie ou credencial de base.
4. **Configurações** em `configSchema`: aparecem na área da expansão
   (só admin) e a tela lê os valores pela rota `expansion/config`.
5. **Relatório**: a própria tela é o relatório de status (saúde,
   instalações, módulos, créditos) — regra de relatórios dos módulos
   com fluxo de dados.

Para uma expansão nova: copie esta pasta, troque `slug`/`name`/
`version`, ajuste telas/escopos/configurações e compacte em `.zip`.
Gateway de pagamento futuro é uma expansão deste tipo com escopo
`write:credits` (ver `docs/FATURAMENTO-MODULOS.md` no Core).
