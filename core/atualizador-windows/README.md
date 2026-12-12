# Painel Atualizador (Windows)

Programinha para manter os programas do Painel Master em dia neste
computador. Ele mostra o local, a versão do Painel e os programas
(.exe) com atualização esperando; baixa, confere e troca os arquivos
com cópia de segurança. Também pede ao Painel para atualizar o Painel
e os módulos.

## Instalar

1. Baixe o `Painel-Atualizador.exe`.
2. Abra o arquivo. Ele pergunta se quer instalar neste computador —
   diga **Sim**. Não pede senha de administrador: fica na sua conta
   do Windows, com atalho na Área de Trabalho e entrada em
   "Aplicativos instalados" para desinstalar depois.
3. Se preferir não instalar, diga Não: ele abre mesmo assim (e não
   pergunta de novo; dá para instalar depois nas configurações).

> O Windows pode mostrar um aviso de "editor desconhecido" ao abrir,
> porque o programa ainda não tem assinatura digital (certificado).
> Para conferir que o arquivo é o original, compare o SHA-256 dele
> com o publicado no `Painel-Atualizador.exe.sha256` que acompanha o
> download.

## Configurar (primeira vez)

1. Abra o **Painel Atualizador** e toque na engrenagem (canto
   superior direito).
2. Crie a **senha local** (mínimo 4 caracteres). Ela protege as
   configurações neste computador; fechou a janela, pede de novo.
3. Informe o **endereço do Painel** (ex.: `https://seusite.com.br/painel`)
   e o **token do local** (gerado no Painel para este computador).
4. Toque em **Testar conexão** — deve aparecer o nome do local.
   Depois **Salvar**.

Nas configurações também dá para escolher a pasta onde ficam os
programas (.exe), ligar o **iniciar com o Windows** (verifica em
silêncio e só abre a tela se houver atualização) e o **verificar ao
abrir**.

## Usar

- **Verificar**: confere no Painel o que tem de novo.
- **Atualizar**: baixa e troca os programas com atualização (ou um
  por um, no botão de cada programa). Antes de trocar, guarda cópia
  do arquivo atual em `backup/<data-hora>/` dentro da pasta dos
  programas. Se o programa estiver aberto, a troca acontece mesmo
  assim — feche e abra ele de novo para usar a versão nova.
- **Atualizar Painel e módulos**: pede ao Painel para se atualizar
  pelo GitHub configurado nele.
- Fechar a janela **não cancela** uma atualização em andamento: ela
  continua e, ao reabrir, você vê o andamento ou o resultado. Para
  fechar o atualizador de vez: Configurações → **Fechar o
  atualizador**.

## Onde ficam a senha e o token

- A **senha local** nunca é guardada: só um resumo dela (hash com
  salt), impossível de reverter. Esqueceu a senha? Apague o arquivo
  `config.json` (abaixo) e configure tudo de novo — vai precisar do
  token outra vez.
- O **token do local** fica no arquivo
  `%LOCALAPPDATA%\PainelAtualizador\config.json`, só acessível pela
  sua conta do Windows. Na tela ele aparece só com os últimos 4
  caracteres, e nunca entra nos registros (logs).
- Registros ficam em `%LOCALAPPDATA%\PainelAtualizador\logs\`.

## Desinstalar

Pelo Windows (Configurações → Aplicativos → Painel Atualizador) ou
rodando `Painel-Atualizador.exe --desinstalar`. Remove o atalho, o
iniciar com o Windows, o registro de desinstalação e a pasta do
programa — **incluindo a configuração e o token**. Só a pasta de
registros (`logs`) fica, para diagnóstico; pode apagar na mão.

## Para quem compila

Go, sem dependências externas. `./build.sh` roda os testes, confere
o código para Windows e gera
`assets/atualizador/Painel-Atualizador.exe` + `.sha256`, com ícone e
metadados (`versioninfo.json`) embutidos via `goversioninfo` quando
disponível (senão usa o `rsrc_windows_amd64.syso` versionado).

Autor: Edgar Meireles · Licença MIT.
