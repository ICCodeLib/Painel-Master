# DDNS — expansão do Painel Master

Versão 1.0.1 · Painel Master 1.0.1 ou mais novo.

Um lugar para cada loja/filial: domínio, chave própria, IP atual,
última atualização, status e histórico curto. A tela fica no menu
DDNS do Painel, só para administrador. A chave FICA no card do lugar
(só administrador vê e copia; no banco, hash para conferir + cópia
cifrada) — não é "só aparece uma vez". Lugar antigo, sem cópia
cifrada, precisa trocar a chave uma vez para ela aparecer no card.

Lugar ativo sem atualizar há mais que o limite configurado (padrão
24h, 0 desliga) aparece com alerta na tela. Nas Configurações da
tela: TTL padrão, alerta (horas) e destino padrão (esquema, porta e
caminho) de lugar novo.

## Roteador

TP-Link ER605, Custom DDNS, com a URL modelo da tela do lugar:

`https://seu-painel/api/ddns.php?username=[USERNAME]&password=[PASSWORD]&domain=[DOMAIN]&ip=[IP]`

Usuário é o domínio, senha é a chave do lugar. Genérico:
`api/ddns.php?host=loja.suaempresa.com.br&key=CHAVE&ip=1.2.3.4`
(sem `ip`, vale o IP da chamada). Resposta curta: `good`, `nochg`,
`badauth`, `nohost`. Use HTTPS e TTL curto (60s é o padrão).

Integração extra via Painel Master · Painel v1.8.0 · DDNS v1.0.1 ·
© Painel Master · GitHub
