# Relógio & Previsão do Tempo — Barra Superior MapOS (MIT · v1.0.1 · Spec v2.0)

**Autor/Criador:** Edgar Meireles · Licença MIT · https://github.com/ICCodeLib/-Map-OS---Painel-Extra

Módulo visual leve e elegante que integra um **relógio digital em tempo real** e a **previsão do tempo para a região do dispositivo** diretamente na barra superior do **MapOS**, herdando automaticamente a tipografia, contraste e tema ativo (Claro e Escuro).

## Recursos Inclusos
- **Relógio em tempo real**: padrão só **hora e temperatura** na barra (sem segundos, sem data — ligáveis nas configurações).
- **Previsão do tempo da região do dispositivo**: usa a localização do dispositivo (com fallback automático por IP da região) + Open-Meteo (sem chave paga) para exibir temperatura atual, ícone climático, cidade e detalhes ao clicar (sensação térmica, mín/máx do dia, umidade e chance de chuva).
- **Cache inteligente (15 minutos)**: carrega instantaneamente ao navegar entre telas do MapOS. Previsão velha ou sem resposta aparece com selo "desatualizada" (com a hora da última), sem sumir nem mostrar erro cru.
- **Permissão por perfil (`pmRelogio`)**: sem ela (e sem `cSistema`), o widget não carrega para o perfil e a rota do clima recusa. Padrão: admin, caixa, vendedor e técnico.
- **Prefixo configurável (`app_`)**: salva preferências em `app_topbar_relogio_prefs`.
- **Integração segura com fallback**: busca `topo.php`, `menu.php` ou `rodape.php` automaticamente após backup do arquivo original.

## Configurações

As preferências do Relógio & Clima ficam em **Extras → Configurações do
Painel** (central de configurações, padrão das Configurações do MapOS),
declaradas no `configSchema` do manifesto: fuso horário, exibir segundos,
exibir data e sincronizar com o servidor (seção Relógio); exibir previsão
do tempo, intervalo de atualização e cidade/latitude/longitude padrão
(seção Clima). Ao salvar na central, o Painel sincroniza o arquivo que o
widget lê (`application/cache/pm_relogio_clima.json`).

**Sem menu e sem tela própria (v2.3.3):** o manifesto declara
`"extraMenu": false` — o módulo não aparece como item do menu Extras
(ao atualizar, o Painel remove o item antigo da base, com backup) e
não tem tela de interação; ele só aparece na central acima. A rota
antiga `relogio_clima` continua existindo por compatibilidade, mas
apenas redireciona para Extras → Configurações do Painel (seção deste
módulo), sem gravar nada. A rota de dados do widget,
`relogio_clima/clima`, e o widget na topbar seguem funcionando.

## Instalação, atualização e desinstalação (padrão Painel Master 1.0.1)

- **PHP 8.2 ou superior** e Painel Master Core v1.4.0+.
- Importe o ZIP pelo **botão único "Importar / Atualizar"** na aba
  Módulos do Painel; ele identifica o pacote e faz backup, catálogo e
  implantação pelas regras do Core. Dados transitam sempre pelo Painel,
  nunca direto entre módulo e base.
- **Desinstalar**: no card do módulo, aba "Desinstalar" (por base ou de
  todas + catálogo), com backup prévio; tabelas `app_` só são apagadas
  se o administrador marcar a opção.

## v2.3.5 — Ajuda embutida

Botão "?" de ajuda (objetivo, ações, permissões, limites) declarado no manifesto e servido pelo Painel; sem tela própria, aparece na central de configurações.
