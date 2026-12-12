# Mapeamento MapOS APIv2 & MySQLi — Relógio & Previsão do Tempo — Barra Superior MapOS

Versão do módulo: `2.3.9` | Licença: `MIT`

## Endpoints MapOS APIv2
| Método | Endpoint MapOS APIv2 | Escopo | Finalidade |
| :--- | :--- | :--- | :--- |
| `GET` | `/api/docs/openapi.json` | `discovery` | Valida versão do MapOS antes de instalar o widget no topo.php |

## Migrações MySQLi
- `app_topbar_relogio_prefs`: Armazena preferências do relógio e da previsão do tempo na barra superior

## Patches no Código-Fonte Original (com Backup Obrigatório)
- `application/views/tema/rodape.php`: Carrega os arquivos externos CSP-safe (pm_relogio.css e pm_relogio.js) do Relógio & Previsão do Tempo em todas as telas do MapOS