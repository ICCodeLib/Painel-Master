# Centralização — um lugar só para o que se repete

Regra: ação do dia a dia fica onde o usuário está. Tela e
configuração repetida ficam num lugar só. Se o destino não estiver
instalado, o caminho local continua (como já é nos Relatórios).

## Como ficou

| Assunto | Lugar único | Quem usa |
|---|---|---|
| Auditoria/logs | Painel → Auditoria, com filtro módulo/área, usuário e período | Todos. Módulo não tem tela de log própria. Inventário e Auditoria é contagem de estoque, assunto dele, e fica. |
| Mídia (imagem/logo/foto de tela) | Biblioteca `app_tv_midia`, rota `midia/listar` | TV, PDV, Gerenciador de Impressões e Entregas escolhem da mesma lista. Upload segue na TV. |
| Impressão | Gerenciador de Impressões (`impressoes/padrao`, `impressoes/botoes`) | Módulo pede para imprimir; impressora/modelo não se configura em cada módulo. Sem o Gerenciador, o módulo imprime pelo navegador, sem servidor local. |
| Financeiro | Faturamento/Financeiro, descrição humana única (`pmDescricaoLancamento`) | Módulo gera o fato (venda, compra, acerto, holerite); lançamento, conta e pagamento saem padronizados. |
| Comunicação/avisos | `lib/comunicacao.php` + configurações de chamada na central | TV, PDV e aviso de entrega usam o mesmo motor de mensagem/som/destino. |
| Tutorial/ajuda | Motor único do Tutorial | Módulo só declara os passos. |
| Cadastro rápido | Rotas `cadastros/cliente`, `cadastros/produto`, `cadastros/usuario` | Pedidos, Bancada e PDV abrem o mesmo formulário onde precisam. |
| Relatórios | Tela de Relatórios, com caminho local sem ela | Todos os módulos com relatório. |
| Configurações e permissões | Extras → Configurações | Um subitem por módulo; permissões numa tela só. |

## Economia medida

- Relatórios (leva anterior): −4.172 linhas e −328.388 bytes
  líquidos, já medidos na geração 1.6.25m.
- Nesta leva: saíram assinatura e conferência de token duplicadas
  da `api/v1.php` (38 linhas). Auditoria e mídia não ganharam tela
  nova por módulo: o filtro entrou na tela que já existia e a
  biblioteca que já existia passou a atender PDV, Gerenciador e
  Entregas pela rota `midia/listar`.

## Não mexido nesta leva, e por quê

- **Config de etiqueta espelhada no PDV** (`etiquetas_*`): é o
  espelho que o instalador do caixa lê para o servidor local de
  impressão. Tirar agora quebra a impressão do caixa já instalado.
  Plano: o instalador passa a ler do Gerenciador e o espelho some
  numa leva com rebuild do instalador.
- **Texto de WhatsApp da entrega** nas configurações de Entregas:
  é texto da operação de entrega, não aviso genérico. Fica onde o
  usuário configura a entrega. Se um dia houver tela única de
  mensagens para o cliente, ele migra para lá.
- **Chamada TV/PDV** configurada nos dois lados: destino e som são
  de cada tela (TV chama, PDV pede). O motor já é um só; juntar a
  tela de configuração sem testar nos aparelhos arrisca quebrar a
  chamada que funciona.
- **Foto/assinatura da entrega**: é prova da entrega, guardada com
  ela. Não é mídia de tela e não entra na biblioteca.
