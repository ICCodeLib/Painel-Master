# Segurança de módulo — análise estática do pacote

**Autor/Criador:** Edgar Meireles · Licença MIT

Regra de arquitetura: **dados de módulo transitam só pelo Painel**
(API de módulos, com a chave gravada no deploy). Um pacote que acessa
banco/arquivos/rede direto na base pode extrair informações (clientes,
vendas, OS, credenciais) fora desse controle. Por isso, na
**importação** o Painel analisa o ZIP **estaticamente, sem executar
nada do pacote** (só leitura de texto e tokenização PHP, comentários
removidos), e mostra o resultado **durante a instalação**.

## O que é detectado

| Categoria | Exemplos |
|---|---|
| `clientes` / `vendas` / `os` | SQL ou query builder direto nas tabelas nativas `clientes`, `vendas`, `os`, `lancamentos`, `produtos_os`… |
| `banco` | `mysqli`, `new PDO`, `$this->db` (CodeIgniter), SQL em tabela `app_*` direto |
| `credenciais` | leitura de `.env`, `application/config/database.php`, constantes `DB_*`, `$_ENV`, `getenv()` de segredo, cabeçalho de autenticação, tabela `usuarios`/`configuracoes` |
| `rede` | `curl`/`file_get_contents`/`fopen`/`fetch` para host externo literal, socket direto, cURL com destino em variável |
| `arquivos` | `file_get_contents`/`file_put_contents`/`unlink`/`rename`/`scandir`/upload fora do padrão, patch declarado em arquivo da base, migração fora do prefixo `app_` |
| `codigo` | `eval` (crítico; com `base64_decode`/`gzinflate`/`str_rot13` no mesmo arquivo, idem), `create_function`, `exec`/`shell_exec`/`passthru`/`system`/`proc_open`, `preg_replace /e`, `assert` com string, `include` dinâmico, `unserialize`, `call_user_func` dinâmico, `$$`, bloco codificado longo (possível ofuscação), `eval`/`Function` no JS |
| `sessao` | `$_COOKIE`, segredo em `$_SESSION`, `document.cookie` (cookie CSRF da tela = baixo, esperado) |

Cada achado tem **categoria, risco** (`baixo`/`medio`/`alto`/`critico`),
**arquivo e linha** (quando viável) e contagem. O risco do pacote é o
maior achado. Padrões esperados do desenho **não** viram alarme:
chamada HTTP à API do Painel (`api=modulos`, `painel_url`,
`X-Module-Key`) e leitura da própria configuração
`application/cache/pm_<slug>_painel.json` são risco **baixo**; módulo
sem achado acima de baixo é **limpo** e o modal diz que ele só usa a
API do Painel.

## Onde aparece

- **Modal pós-importação** (instalar/atualizar nas bases) e
  **Instalar/Associar** do card: confirmação de risco alto segue a
  configuração em **Administração → Segurança na instalação de
  módulos** (1.7.1m). Padrão é **não perguntar** — nem a primeira
  vez; instala direto e registra no console/auditoria. O admin pode
  trocar para confirmar **uma vez por leva** (resumo único + um
  checkbox) ou **perguntar em cada módulo**. Nos modos que
  perguntam, o servidor confere de novo; sem confirmação, nada é
  aplicado.
- **Console de importação e console do módulo**: primeira importação
  registra o resumo; risco alto gera `WARN` de segurança.
- **Não bloqueia por padrão**: a decisão é do administrador, na
  configuração acima; o registro fica na auditoria
  (`module.security_ack`). Backup preventivo e demais guardas
  (versão, vínculo, colisão) continuam valendo.

## Atualização: só avisa se abrir brecha nova

A impressão (fingerprint) e os achados de **cada versão** ficam no
catálogo (`ext_module_security_analyses`, único por slug+versão). Na
atualização, o Painel compara a análise nova com a da versão anterior
(no catálogo) e com a instalada (no modal):

- **Brecha nova** — capacidade (regra+categoria+detalhe, ex.: novo host
  externo, nova tabela nativa, nova função perigosa) com risco
  `medio`+ que a versão anterior não tinha nesse nível → aviso no
  **console de importação, no console do módulo e no modal**
  ("Esta atualização abre acesso novo fora da API do Painel"), com
  confirmação conforme a configuração, se a brecha nova for alta/crítica.
- **Mudança só visual** (cor de botão, CSS, texto) ou sem capacidade
  nova → **não informa nada**: nenhum aviso de segurança no console
  nem bloco no modal.
- Versão anterior sem análise gravada (importada antes desta
  função): o modal mostra o resumo completo uma vez, dizendo que não
  há base de comparação; o console não acusa brecha nova sem prova.

## Limites (honesto)

**Análise estática não é garantia absoluta.** Código ofuscado pode
escapar: nomes de função/tabela/host montados em tempo de execução,
blobs codificados decodificados na hora, chamadas indiretas, código
baixado depois da instalação. O analisador sinaliza alguns sinais de
ofuscação (blob longo, `eval`+decode), mas não prova ausência de
risco. Também há falsos positivos possíveis (ex.: módulo legítimo que
apaga o próprio cache, Relógio que lê `configuracoes` e busca clima
fora — exceção de exibição conhecida). É um instrumento de decisão
humana na instalação, não um antivírus nem um bloqueio automático.

Arquivos muito grandes (>1,5 MB cada ou >8 MB no total de código) são
pulados e a análise é marcada como truncada. Nenhum trecho de código
do pacote é gravado/exibido — só arquivo, linha, categoria e, quando
relevante, host ou tabela.
