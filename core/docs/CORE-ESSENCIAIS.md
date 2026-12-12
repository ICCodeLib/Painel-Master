# Essenciais do Core — backup, senha, 2FA, sessões, alertas, auditoria, documentação

Frente Core dos essenciais aprovados pelo Edgar em 2026-12-12
(`ANALISE-MELHORIAS-MODULOS-2026-12-12.md`, seção Core). Código em
`lib/core-essenciais.php` + telas no `index.php`. Prova funcional:
`tests/core-essenciais.php` (SQLite temporário, seção 9 do
`tests/run.php`).

## Backups (menu Backups, admin; restaurar/importar só Super Admin)

- **Criar agora**: ZIP em `storage/backups/` com `snapshot-data.json`
  (todas as tabelas `ext_*` do banco do Painel), `CHECKSUM.sha256` e
  `manifest.json` (contagens, versão, kid da app_key).
- Fora do backup de propósito: `ext_backups` (o registro fica, p/ o
  pré-restauração continuar listado), sessões, tokens de recuperação,
  códigos de recuperação 2FA, tentativas de login e nonces — estado
  de segurança nasce limpo na restauração.
- **Conferir**: abre o ZIP sem extrair, valida checksum do arquivo e
  do registro, diz se é restaurável e quantos registros tem. Backup
  automático antigo (só snapshot de módulo/API, sem banco do Painel)
  aparece como "snapshot antigo" e não restaura por aqui.
- **Restaurar**: Super Admin + senha + digitar `RESTAURAR`. Confere o
  ZIP, cria backup pré-restauração obrigatório (sem ele, nada muda),
  volta as tabelas (só colunas que existem hoje), limpa
  sessões/tokens/códigos, encerra a sessão e manda p/ o login com a
  senha da época do backup. Desfazer = restaurar o pré-restauração.
  Backup de outro Painel (app_key/kid diferente) bloqueia, salvo
  confirmação explícita — credenciais cifradas não abririam.
- **Excluir**: apaga arquivo e registro, com confirmação e auditoria.
- **Retenção**: manter os N mais recentes (padrão 20), apagar com
  mais de X dias (0 = nunca) e alertar backup velho após Y dias
  (padrão 7). Roda ao criar backup manual e no botão "Aplicar agora".
  Nunca apaga os N recentes nem o restaurável mais novo.
- **Importar .zip**: backup baixado antes (desastre/troca de
  servidor) é conferido e registrado; não restaura sozinho.
- Lista com busca, filtro por tipo e paginação com total.

## Recuperar senha

- Login → "Esqueci minha senha": resposta sempre genérica (não revela
  se o e-mail existe). Token de 1 hora, uso único, só o hash no banco
  (`ext_password_resets`); limite 3/h por conta e 10/h por IP.
- Envio pelo `mail()` da hospedagem; remetente em Administração →
  "E-mail remetente (recuperar senha)" (sem ele, `nao-responda@host`).
  Se o e-mail não sair, o Super Admin gera o link em Usuários →
  "Link de senha" (mostrado uma vez, auditado).
- Redefinir a senha encerra todas as sessões da conta.

## 2FA (Minha conta)

- TOTP RFC 6238 (app autenticador), segredo cifrado com a app_key,
  janela ±1 passo e sem reuso do mesmo código.
- Ativar pede senha + código; gera 8 códigos de recuperação (só hash
  no banco, uso único, mostrados uma vez). Regenerar invalida os
  antigos. Desativar pede senha + código.
- Login com 2FA: senha → tela de código (5 min, 5 tentativas).
- Perdeu o aparelho: Super Admin desativa em Usuários → "Desativar
  2FA" (encerra as sessões, auditado).
- Cadastro no app é por chave manual/link `otpauth://` (sem QR:
  nada de imagem externa no Painel).

## Sessões ativas (Minha conta)

- Cada login registra a sessão (hash do ID, IP, aparelho, entrada e
  último uso) em `ext_user_sessions`. Sessão encerrada cai na
  próxima página. Dá p/ encerrar uma, as outras, ou o Super Admin
  encerrar as de um usuário em Usuários → "Sessões".
- Trocar/redefinir senha, desativar usuário e restaurar backup
  encerram sessões. Sessão anterior ao recurso é registrada ao
  acessar e segue válida.
- Trava de login: 5 falhas em 15 min p/ e-mail+IP (20 por IP).

## Menu e páginas por perfil

- Administração, Backups, Sistema, Financeiro, API/Banco/Arquivos,
  Velocidade e DDNS: admin e Super Admin.
- Usuários: só Super Admin. Auditoria: admin e auditor.
- Minha conta (senha/2FA/sessões) e Documentação: todos.
- A guarda vale no menu e na URL direta. Baixar backup só admin;
  exportar auditoria só admin/auditor.

## Alertas do dashboard ("Precisa de atenção")

Sem chamada de rede no dashboard; cada alerta tem botão p/ resolver:

- base offline (último teste falhou), recusou acesso (401/403),
  nunca testada ou sem teste há mais de 7 dias;
- nenhum backup, ou backup mais velho que o limite (padrão 7 dias);
- atualização de módulo esperando confirmação nas bases;
- Painel novo no GitHub (da última verificação em Sistema, gravada
  em `github_remote_version`);
- inadimplência e saldo de créditos baixo (financeiro ligado);
- DDNS ativo sem atualizar há mais que o limite (Administração,
  padrão 24h).
- Alertas administrativos só p/ admin/Super Admin.

## Auditoria

Filtro por área, nível, usuário, busca no evento/ação e período;
paginação (25/50/100) com "mostrando X–Y de Z" — sem corte calado.
Exportar CSV leva o filtro inteiro (sem o teto antigo de 1000).

## Documentação

Busca (sem acento/caixa) em guias embutidos (primeiros passos,
backup, segurança, perfis) + `docs/*.md` do pacote + README dos
módulos do catálogo. Conteúdo renderizado com markdown simples e
seguro (HTML escapado). Lista mostra total e trecho do resultado.

## Tabelas novas

`ext_user_sessions`, `ext_password_resets`, `ext_totp_recovery`,
`ext_auth_attempts`; colunas `totp_*` em `ext_users`;
`ext_backups.scope/trigger_type` viram texto livre no MySQL (ENUM
antigo recusaria `pre_restore`/`importado`). Migração automática em
`ensurePainelSchema` + schemas SQL atualizados.

## Limites conhecidos

- E-mail de recuperação depende do `mail()` da hospedagem (sem SMTP
  configurável ainda); o caminho garantido é o link pelo Super Admin.
- 2FA sem QR code (chave manual/link) p/ não depender de serviço
  externo.
- Backup é do banco do Painel; arquivos das bases/módulos seguem nos
  backups preventivos de instalação/atualização de módulo.
- Alerta de base usa o último teste manual, não monitoramento
  contínuo; atualização do Core usa a última verificação no GitHub.
