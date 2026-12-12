# Testes estruturais do Core

Suíte sem framework, só CLI, criada na geração 1.0.1 (quebra do
`lib.php` por domínio) para provar refatoração sem mudança de
comportamento e guardar a estrutura daqui em diante.

```bash
php tests/run.php                    # roda tudo e compara com o snapshot
php tests/run.php --update-snapshot  # regrava tests/snapshot-lib.json
PAINEL_TEST_URL=http://127.0.0.1:8082/ php tests/run.php   # + smoke HTTP
```

Use PHP 8.2+ (piso do Painel; no ambiente de teste:
`~/workspace/ambiente-teste/tools/php tests/run.php`).

O que é verificado (detalhe no cabeçalho de `run.php`):

1. Lint de todos os `.php` do Core.
2. Nenhuma função/classe/constante top-level duplicada entre `lib.php`
   e `lib/*.php` (tokenizer, sem executar; código gerado em
   strings/heredocs não conta).
3. `lib.php` carrega isolado (`snapshot.php`) e a superfície pública —
   funções com assinatura, classes com métodos, constantes — é idêntica
   a `snapshot-lib.json`. Mudou de propósito? Regrave com
   `--update-snapshot` e cite na doc da geração.
4. Versão única (**falha** se divergir): `version.txt` ==
   `PAINEL_MASTER_VERSION` == cabeçalhos de `lib.php`/`index.php`;
   `api/v1.php` e `site.php` usam a constante, sem número hardcoded;
   `.htaccess`/`sw.js` sem versão hardcoded; exemplo de ZIP sem versão
   velha; nenhum fallback `modulo_versao` inventado; piso de PHP é o
   documentado (8.2.0). Com os repositórios dos módulos ao lado
   (desenvolvimento), confere também `minPhpVersion` dos 17 módulos +
   privado, TV/Relógio × manifesto e literais `modulo_versao`.
5. Cada `lib/*.php` (exceto a guarda `lib/index.php`) é requerido
   exatamente uma vez pelo `lib.php`.
6. Linhas/funções por arquivo (relatório).
7. Smoke HTTP opcional (`PAINEL_TEST_URL`).
8. Backend do Site funcional (`site-backend.php`, SQLite temp).
9. Essenciais do Core (`core-essenciais.php`, SQLite temp; inclui
   a semeadura `seedFrom` das permissões novas).
10. Com os módulos ao lado: toda âncora dos tours existe na tela
    (e raiz `data-pm-tutorial-tela`, exceto `painel-menu`/`relogio`),
    permissões dos manifestos válidas com `seedFrom` interno e
    `minPanelVersion` da geração (Relógio sem backend novo fica
    em 1.0.1).

11. Rastreamento em tempo real do entregador (`entregas-rastreio.php`:
    config/sinal/throttle/downsample/andamento/rotas).

Acesso web a esta pasta é bloqueado (`.htaccess` + `index.php` 403);
`run.php`/`snapshot.php` também recusam SAPI que não seja CLI.
