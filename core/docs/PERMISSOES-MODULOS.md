# Permissões por módulo e ícones do menu Extras

**Autor/Criador:** Edgar Meireles · Licença MIT ·
https://github.com/ICCodeLib/-Map-OS---Painel-Extra

## Modelo

Cada módulo declara as permissões no manifesto e o Painel Master
(Core) faz o resto no deploy — o módulo nunca lê/grava permissão
direto na base:

```json
"permissions": [
  {"code": "pmPdvCaixa", "label": "PDV — caixa",
   "description": "Abrir a frente de caixa e vender.",
   "defaultProfiles": ["admin", "caixa"]},
  {"code": "pmPdvDesconto", "label": "PDV — desconto",
   "description": "Dar desconto na venda do caixa.",
   "defaultProfiles": ["admin", "caixa"], "seedFrom": "pmPdvCaixa"}
],
"extraMenu": {"group": "Extras", "label": "PDV / Frente de Caixa",
              "route": "pdv", "icon": "barcode", "permission": "pmPdvCaixa"}
```

- `code`: `pm` + CamelCase. É gravado na tabela `permissoes` da base
  (mesmo formato serializado das permissões nativas), então a tela
  nativa de Permissões da base continua funcionando.
- `defaultProfiles`: quem ganha o código **na instalação/atualização**
  (o deploy só adiciona, nunca remove). Perfis reconhecidos pelo
  nome do grupo e/ou pelas permissões nativas dele:
  - `admin` — grupo id 1, com `cSistema` ou nome "Administrador"
    (sempre incluído, mesmo se o manifesto esquecer);
  - `caixa` — nome com caixa/pdv/balcão, ou `vVenda`+`aVenda` sem `eOs`;
  - `tecnico` — nome com técnico/bancada, ou `vOs`+`eOs` sem `aVenda`;
  - `vendedor` — nome com vendedor/vendas, ou `vVenda`+`aVenda`;
  - `todos` — qualquer grupo ativo.
- `seedFrom` (1.8.0m, permissões por ação dos essenciais): código
  novo de ação declara de qual código antigo ele herda na semeadura.
  No deploy, grupo que **já tinha** o código de origem antes da
  atualização ganha o novo — grupo personalizado (ex.: gerente) que
  não casa com perfil padrão não perde o uso atual. Grupo novo ou
  sem a origem segue só os `defaultProfiles`, então ação sensível
  nova (excluir pedido, estornar, publicar site) continua restrita
  ao padrão. A herança usa a foto de antes do deploy: código
  concedido agora pelo perfil não vira origem no mesmo deploy.
  Admin nunca tranca: `admin` é forçado nos padrões e as rotas
  aceitam `cSistema`/grupo 1. Ajuste fino é na matriz central
  (abaixo), que lista **todos** os códigos declarados nos manifestos
  dos módulos ativos na base — código novo aparece ao aplicar o
  módulo atualizado na base.
- As rotas do controller entram no `permissions_map.php` da base pelo
  patch `php_config` do manifesto, **sempre** como
  `'metodo' => ['pmCodigo', 'cSistema']`: quem tem o código do módulo
  **ou** é admin da base (`cSistema`) entra. Assim o admin nunca fica
  trancado fora, mesmo se a concessão automática falhar (banco da
  base inacessível no deploy vira aviso amarelo, não sucesso).
- Sem permissão: o item some do menu Extras (guarda injetada pelo
  Core no item, com o código de `extraMenu.permission` ou o primeiro
  código declarado) e a rota responde acesso negado da base
  (403/redirect com mensagem). O menu nunca é a única barreira.

## Padrões por módulo

| Módulo | Código(s) | Padrão |
|---|---|---|
| PDV caixa (`pdv`, `pdv/caixa`) | `pmPdvCaixa` | caixa + admin (técnico **não** abre o PDV) |
| PDV administração (`pdv/admin`) | `pmPdvAdmin` | só admin |
| Bancada | `pmBancada` | técnico + admin |
| Pedidos & Trocas | `pmPedidos` | caixa, técnico, vendedor + admin |
| Equipamentos | `pmEquipamentos` | caixa, técnico, vendedor + admin |
| Equipamentos admin | `pmEquipamentosAdmin` | só admin |
| Importar / Exportar | `pmImportarExportar` | só admin |
| Relatórios Avançado | `pmRelatorios` | só admin (gerente libera na central) |
| Pagar Depois (caixa) | `pmPagarDepois` | caixa + admin |
| Pagar Depois admin (limite/termômetro/ajuste/estorno) | `pmPagarDepoisAdmin` | só admin |
| Pagar Depois relatórios | `pmPagarDepoisRelatorios` | só admin (gerente libera na central) |
| Exemplo / integradores (APIv2, NF-e, Google, Mercado Livre, pagamentos, WooCommerce, Configurações Master, teste) | `pm<Nome>` | só admin |
| Central de configurações | `pmPainelConfiguracoes` | só admin |
| Relógio | `pmRelogio` | caixa, técnico, vendedor + admin; sem o código o widget some p/ o perfil |
| Ações novas dos essenciais (1.8.0m) | `pm<Modulo><Acao>` | ver o manifesto de cada módulo; semeadura por perfil + `seedFrom` (acima) |

## Como o admin ajusta

Extras → **Config. do Painel** → card **Permissões dos módulos**
(na grade, junto dos módulos): **tela única resumida com todos os
módulos**, matriz compacta **grupo × permissão** no padrão da tela
nativa de permissões da base — linhas são as permissões agrupadas
por módulo, colunas são os grupos (contador "x de y",
marcar/desmarcar tudo por coluna), sem lista sem fim e sem
rolagem lateral no PC e no celular, busca filtrando linhas sem
tirar caixa do formulário. **Um Salvar só** grava todos os grupos
(lote `grupos[]` na rota `permissoes/central`, só chave da central
+ `usuario_admin`, validando todos os grupos antes de gravar;
formato antigo de um grupo continua aceito), preservando as
permissões nativas de cada grupo e sem refresh/piscar nem 403 de
token velho (fila + renovação de CSRF da central). Grupo
administrador aparece travado com tudo marcado: o Painel força
todos os códigos para não trancar o admin fora.
Reinstalar/atualizar módulo concede
os padrões de novo aos grupos que casam com o perfil (só adiciona);
para tirar um código de um grupo, desmarque na central depois.

## Ícones no menu Extras

`extraMenu.icon` é o nome do ícone **Lucide** (padrão da base v5,
sprite `assets/vendor/lucide/icones.json`): `wrench`, `barcode`,
`monitor`, `shopping-cart`, `refresh-cw`, `settings` etc. O Core
injeta `icon('<nome>', ['class' => 'size-5'])` no item, igual aos
itens nativos. Nome fora do sprite daquela base cai para `package`
(o `icon()` da base lança exceção para nome desconhecido — nunca
quebra o menu). Legado Boxicons (`bx-wrench` etc.) continua aceito
e é traduzido pelo Core. Atualizar um módulo já implantado regrava
o item com o ícone novo, com backup prévio do `menu.php`.

## Admin da base passa sempre (1.8.0m)

Admin é id 1, grupo 1, grupo com `cSistema` ou grupo chamado Administrador/Admin — passa em qualquer código `pm*`, sem depender de permissão de grupo, inclusive em base migrada sem `situacao`/colunas novas (permissões do grupo em serializado ou JSON). O helper único leva o usuário da sessão em todo GET (sem isso o backend recebia `usuario_id=0` e negava até o admin — bug do Faturamento/Financeiro). Rota `ajax_*` sem entrada no snippet do mapa de permissões falha a suíte.
