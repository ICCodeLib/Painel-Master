# Painel Master 1.0.1

### Gestão centralizada de instalações MapOS, módulos e operações SaaS.

![PHP](https://img.shields.io/badge/PHP-8.2%2B-777BB4?logo=php&logoColor=white)
![Bootstrap](https://img.shields.io/badge/Bootstrap-5.3-7952B3?logo=bootstrap&logoColor=white)
![License](https://img.shields.io/badge/License-MIT-green.svg)
![Version](https://img.shields.io/badge/Version-1.0.1-blue.svg)

## Sobre o projeto

O **Painel Master** centraliza o gerenciamento de múltiplas instalações do MapOS em um único ambiente administrativo. O Painel é o **Módulo Core**; o MapOS é o **módulo base**; os recursos extras são **módulos** instalados e atualizados pelo Painel.

Os módulos transitam dados com o MapOS **através do Painel, nunca diretamente**. A edição de arquivos do MapOS também é feita pelo Painel ao importar ou atualizar um módulo, sempre com backup prévio e restauração possível.

Interface moderna e responsiva (PC e celular), instalável como app (PWA), pensada para funcionar também em hospedagens compartilhadas, com instalação simplificada via navegador, FTP ou cPanel.

> Um único painel. Múltiplas instalações. Gestão centralizada.

## Principais funcionalidades

| Recurso | Descrição |
|---|---|
| Instalações | Cadastro e gerenciamento de instalações MapOS |
| Módulos | Importação, atualização, ativação e desinstalação por um botão único |
| Integração | Card de cada módulo confirmando a ligação com a base: versões, estado, credencial, backup e último teste |
| Configurações | Central única de configurações e permissões dos módulos, no padrão do MapOS |
| Financeiro SaaS | Preço por módulo, cobrança por dia, créditos do cliente e extrato (desligável) |
| Backups | Backup antes de qualquer alteração nos arquivos da base, com restauração |
| Auditoria | Histórico de operações, instalações e alterações |
| Usuários | Controle de acesso e permissões |
| PWA | Instalável como aplicativo, ao lado do app do MapOS |

## Módulos 1.0.1

| Módulo | Versão |
|---|---|
| Relógio & Previsão do Tempo | 1.0.1 |
| Pedidos, Insumos & Trocas | 1.0.1 |
| Bancada do Técnico | 1.0.1 |
| PDV / Frente de Caixa | 1.0.1 |
| Equipamentos | 1.0.1 |
| Importar / Exportar | 1.0.1 |
| Relatórios Avançado | 1.0.1 |
| Crediário do Cliente | 1.0.1 |
| TV Corporativa | 1.0.1 |
| Compras | 1.0.1 |
| Inventário e Auditoria | 1.0.1 |
| Gerenciador de Impressões | 1.0.1 |
| Entregas e Delivery | 1.0.1 |
| Faturamento | 1.0.1 |
| Site | 1.0.1 |
| DDNS | 1.0.1 |
| Tutorial | 1.0.1 |
| Status do Painel (exemplo de expansão) | 1.0.1 |

Cada módulo é distribuído em ZIP próprio, versionado e com documentação individual. Módulos novos seguem o guia de criação em `core/docs/GUIA-NOVOS-MODULOS.md`.

## Tecnologias e requisitos

- PHP **8.2 ou superior**
- Bootstrap 5.3
- SQLite local (PDO) e MySQL/MariaDB (MySQLi)
- Extensões: `curl`, `zip`, `pdo_sqlite`, `mysqli`
- Apache/cPanel ou ambiente PHP compatível, inclusive hospedagem compartilhada
- HTTPS recomendado

## Instalação (autoinstalação)

O Painel se instala sozinho: basta extrair o ZIP numa pasta **dentro do mesmo servidor onde estiver o MapOS** e abrir pelo navegador — o instalador faz o resto.

1. Baixe o código-fonte deste repositório: botão **Code → Download ZIP** ou clone com `git clone https://github.com/ICCodeLib/Painel-Master.git`.
2. No mesmo servidor do MapOS, extraia o conteúdo da pasta `core/` (o Painel) numa subpasta ao lado do MapOS — por exemplo `/app/` ou `/painel/` (pelo Gerenciador de Arquivos do cPanel ou FTP).
3. Acesse o endereço dessa pasta no navegador (ex.: `https://seudominio.com.br/app/`) e siga o instalador na tela: ele verifica os requisitos, cria a configuração e o banco local.
4. Crie o primeiro usuário administrador.
5. Cadastre sua instalação MapOS e importe os módulos da pasta `modulos/` pelo botão **Importar / Atualizar** — o Painel identifica o que é Core, módulo ou pacote e pede confirmação para atualizar as bases.

## Segurança

- Módulos falam só com o Painel, por chave de instalação revogável; a credencial do MapOS nunca chega ao módulo.
- Senhas com hash seguro, proteção CSRF, sessões protegidas e cabeçalhos de segurança.
- Segredos fora do código e mascarados nas telas.
- Nenhuma modificação nos arquivos da base sem backup registrado.

## Histórico de versões

### 1.0.1 — Primeira publicação

- Painel Core com gestão de instalações base e módulos de recursos extras.
- 18 módulos na versão 1.0.1.
- Central de configurações e permissões, financeiro SaaS com créditos e PWA instalável.

## Licença e créditos

Licença **MIT** — consulte o arquivo [LICENSE](LICENSE).

Criado e mantido por **Edgar Meireles**.

Sugestões e contribuições são bem-vindas: abra uma Issue ou envie um Pull Request.

---

<p align="center"><strong>Painel Master</strong><br>Gestão inteligente, integração e controle centralizado.<br>© Edgar Meireles</p>
