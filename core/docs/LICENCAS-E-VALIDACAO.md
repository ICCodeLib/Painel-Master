# Licenças comerciais, Painel Pro e validação

Um Painel só, um código só. Não existe "versão Pro" separada:
recurso Pro e módulo vendido ligam por **licença** (feature flag)
no mesmo Core. Módulo livre continua MIT, sem trava.

## Honestidade primeiro

PHP editável não é inquebrável: quem tem o código e o servidor pode
remover qualquer trava local. A força real é o conjunto:

1. **Backend no Painel de quem vende** (emissor): quem emite,
   transfere, renova e revoga é o emissor — cópia sem chave válida
   não ativa, e revogação reflete na revalidação.
2. **Token assinado** verificável offline (Ed25519 via sodium).
3. **Ativação vinculada a 1 servidor** (UUID do Painel + host).
4. **Hash dos arquivos do pacote**: editou, o módulo licenciado para.
5. **Titular + certificado A1** no Pro (abaixo).

Isso barra cópia casual, revenda de chave e edição silenciosa.
Não barra programador com acesso total ao servidor — nenhum
sistema em PHP aberto barra, e prometer o contrário seria mentira.

## Quem é quem

- **Emissor** (Painel de quem vende): gera a chave em
  **Licenças → Gerar licença p/ cliente**. A chave aparece **uma
  vez**; no banco fica só o hash SHA-256 dela.
- **Cliente**: importa o módulo, abre **Licenças → Ativar chave
  neste servidor**, lê e aceita o contrato e ativa. Se a chave foi
  gerada em outro Painel, o cliente aponta o **endereço de
  validação** do emissor em Licenças → Configurações:
  `https://painel-de-quem-vendeu/index.php?api=licenca&route=validar`
  (HTTPS obrigatório fora da rede local).

Módulo licenciado é o que declara no manifesto `license` diferente
de `MIT` (ex.: `"license": "Comercial"`). Sem declaração, vale MIT.

## Regras da licença

- **1 servidor por licença** (padrão; dá p/ vender com mais).
  Ativar em outro servidor é recusado com mensagem curta.
- **Prazo ou vitalícia.** Vencida, o módulo pausa até renovar.
- **Transferir**: libera o servidor atual p/ a mesma chave ativar
  no novo (o antigo perde o uso). **Revogar**: para na próxima
  validação. **Renovar**: soma dias e reemite o token.
- **Carência offline**: padrão 15 dias (configurável 1–90) sem
  revalidar online. A revalidação acontece sozinha ao admin abrir
  o Painel (no máximo 1x/dia, só o token assinado vai ao emissor)
  ou pelo botão **Revalidar agora**. Sem internet dentro da
  carência, tudo continua funcionando.
- **Integridade**: na ativação (pacote presente) ou pelo botão
  **Registrar conferência dos arquivos**, o Painel guarda o
  SHA-256 de cada arquivo do pacote (`storage/modules/<slug>.zip`).
  Arquivo alterado, faltando ou a mais = módulo licenciado bloqueia
  com "Arquivo do módulo foi alterado. Reinstale o pacote original".
  Atualizar o módulo exige registrar a conferência do pacote novo
  (admin, auditado) — é o "aceito este pacote como original".
- **Aceitação de contrato**: MIT e comercial registram quem
  aceitou, quando, versão do módulo e hash do texto
  (`ext_aceitacoes`). MIT é só registro, nunca trava o uso.

## Token assinado (offline)

Formato `pmlic1.<alg>.<payload>.<assinatura>`, com módulo, cliente,
fingerprint do servidor, prazo, recursos, titular e até quando a
validação vale (carência).

- **`ed25519`** (sodium, preferido): o emissor assina com a chave
  secreta (guardada cifrada com a `app_key`); o cliente fixa a
  chave **pública** do emissor na 1ª ativação e confere offline.
  Pública não forja token. Se a pública mudar depois, a ativação
  recusa até o admin confirmar — proteção contra servidor falso.
- **`hs256`** (fallback sem sodium): HMAC-SHA256. Quem verifica
  precisa do segredo, então o cliente recebe o segredo cifrado com
  a `app_key` dele. Admin com banco + `app_key` consegue forjar —
  é só rede de segurança p/ hospedagem sem sodium. Prefira sodium
  (vem no PHP da maioria das hospedagens).

## Painel Pro + certificado A1

Recurso Pro é feature flag da licença: ao gerar, informe
**CNPJ do titular** e **Recursos** (ex.: `painel-pro`). O código
pergunta antes de liberar o recurso:

```php
if (licencaRecursoProValido($db, 'painel-pro')) { /* recurso Pro */ }
```

O certificado A1 da empresa **só valida titular e validade**:

- Certificado sozinho **não ativa nada** — sem licença Pro ativa
  neste servidor, o recurso fica desligado.
- Certificado de **outra empresa** não ativa nem mantém o Pro de
  uma licença vinculada a outro titular (CNPJ do certificado
  precisa conferir com o titular da licença).
- Certificado **vencido** bloqueia até renovar e importar o novo.
- A **chave privada nunca sai do servidor nem é guardada**: na
  importação (Licenças → Painel Pro), o `.pfx/.p12` é aberto em
  memória com a senha digitada, lemos só titular, CNPJ, validade,
  emissor e impressão digital, e descartamos arquivo, senha e
  chave privada.
- Transição: sem certificado importado, o Pro libera pela licença
  e a tela avisa a pendência. Ligando **Exigir certificado A1 do
  titular p/ liberar o Pro** em Configurações, sem certificado
  não libera. Certificado divergente/vencido bloqueia sempre.

Ou seja: o identificador da licença pode começar simples e depois
ser amarrado ao certificado da empresa — e importar o certificado
de outra empresa não vira atalho p/ ativar Pro alheio.

## Gate p/ quem programa módulo/Core

```php
// Módulo licenciado (MIT sempre retorna true):
if (!licencaModuloValida($db, 'mapos-exemplo-pro')) {
    $estado = licencaModuloEstado($db, 'mapos-exemplo-pro');
    // $estado['mensagem'] é curta e pronta p/ mostrar ao usuário.
    // $estado['codigo']: sem_ativacao|outro_servidor|vencida|revogada|
    // carencia|token_invalido|integridade_alterado|...
}

// Recurso Pro (feature flag) no mesmo Core:
if (licencaRecursoProValido($db, 'painel-pro')) { /* ... */ }
$pro = licencaRecursoEstado($db, 'painel-pro'); // codigo + mensagem
```

Opções do gate: `caminho_arquivos` (pasta ou `.zip` onde o módulo
realmente roda, p/ conferir edição fora do pacote guardado),
`fingerprint`, `host`, `cfg`, `agora` (testes).

## Junto à telemetria de instalação (sem misturar)

Os **passos de validação** moram junto ao aviso de instalação:
aceitação MIT pendente, licenças ativas, Pro/certificado e
carência aparecem em Licenças → Validação desta instalação
(`telemetryPassosValidacao`). A telemetria **não mudou**: payload
igual, nada de módulo/licença/cliente entra no aviso, e sem
consentimento nada dela é enviado. Revalidar licença é contrato
com o emissor (só o token), separado do consentimento da
telemetria. Ver `docs/TELEMETRIA.md`.

## Tabelas e auditoria

- `ext_licencas` — chave (só hash + prefixo curto), módulo,
  cliente, titular (nome/CNPJ), recursos, tipo, prazo, estado.
- `ext_licenca_ativacoes` — servidor vinculado (fingerprint, host),
  token, última validação e carência.
- `ext_aceitacoes` — aceitação MIT/comercial (quem, quando, hash
  do texto).
- Conferência de arquivos e certificado (só dados públicos) ficam
  em `ext_settings`. Auditoria registra emitir/ativar/recusar/
  transferir/revogar/renovar/aceitar/certificado **sem chave,
  sem token e sem senha**.

## Limites conhecidos

- Trocar domínio ou regenerar o ID único do Painel muda o
  fingerprint: pede transferência (é o vínculo anti-cópia).
- Relógio do servidor muito errado afeta prazo/carência.
- Integridade confere o pacote registrado; edição só nos arquivos
  já implantados na base só é pega se o gate passar
  `caminho_arquivos` apontando p/ eles.
- Sem sodium, o fallback HMAC é mais fraco (acima).
- Revogação em cliente offline só reflete ao revalidar ou quando
  a carência acabar — por isso carência curta p/ licença sensível.
