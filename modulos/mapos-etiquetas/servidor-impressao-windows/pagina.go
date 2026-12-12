package main

// Página local de configurações (127.0.0.1, sem login: só este
// computador). Cada situação escolhe impressora/perfil/colunas/
// posicionamento deste terminal, com teste e limpeza de fila por
// impressora. Responsiva PC/celular, sem rolagem lateral.
const paginaConfiguracoes = `<!doctype html>
<html lang="pt-BR"><head><meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Gerenciador de Impressões — Painel Master</title>
<style>
*{box-sizing:border-box}body{margin:0;font-family:system-ui,Segoe UI,Arial,sans-serif;background:#111827;color:#f3f4f6}
main{max-width:1180px;margin:0 auto;padding:16px}
h1{font-size:20px;margin:0 0 4px}.sub{color:#9ca3af;font-size:13px;margin:0 0 14px}
.grade{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(320px,100%),1fr));gap:12px}
.card{background:#1f2937;border:1px solid #F37338;border-radius:10px;padding:12px;min-width:0}
.card h2{font-size:15px;margin:0 0 8px;overflow-wrap:anywhere}
label{display:block;font-size:12px;color:#d1d5db;margin:8px 0 3px}
input,select{width:100%;padding:7px;border-radius:6px;border:1px solid #4b5563;background:#111827;color:#f3f4f6}
.linha{display:grid;grid-template-columns:1fr 1fr;gap:8px}
button{padding:8px 12px;border-radius:7px;border:1px solid #4b5563;background:#374151;color:#fff;cursor:pointer}
button.primario{background:#F37338;border-color:#F37338;font-weight:600}
.acoes{display:flex;flex-wrap:wrap;gap:8px;margin-top:10px}
#aviso{position:sticky;bottom:0;background:#065f46;color:#fff;padding:10px 14px;border-radius:8px;margin-top:14px;display:none;overflow-wrap:anywhere}
#aviso.erro{background:#991b1b}.miudo{font-size:12px;color:#9ca3af;overflow-wrap:anywhere}
.nao-encontrada{color:#fbbf24}
</style></head><body><main>
<h1>Gerenciador de Impressões</h1>
<p class="sub" id="resumo">Carregando impressoras deste computador…</p>
<div class="card" style="margin-bottom:12px"><h2>Este terminal</h2>
<div class="linha"><div><label>Nome do terminal</label><input id="terminal-nome" placeholder="Ex.: Balcão 1"></div>
<div><label>Porta local (vale ao reabrir)</label><input id="porta" type="number" min="1024" max="65535"></div></div>
<div class="linha"><div><label>Token (opcional; o navegador manda no cabeçalho)</label><input id="token" placeholder="vazio = manter atual; - = remover"></div>
<div><label>Origens permitidas (hosts da base, separados por vírgula)</label><input id="origens" placeholder="vazio = qualquer origem"></div></div>
<label><input type="checkbox" id="permitir-raw" style="width:auto"> Permitir bytes ESC/POS prontos (raw_base64)</label>
<div class="linha"><div><label>URL do Painel (sync direta do log, opcional)</label><input id="painel-url" placeholder="https://…/app"></div>
<div><label>Token do servidor (Gerenciador → Servidor)</label><input id="servidor-token" type="password" placeholder="vazio = manter atual"></div></div>
<label>Chave do módulo (só p/ sync direta; vazio = sincroniza pelo navegador logado)</label><input id="module-key" type="password" placeholder="vazio = manter atual">
<p class="miudo">Sem token/origens, qualquer site aberto neste PC poderia pedir impressão. Recomendado: informe o host da base (ex.: clientes.exemplo.com.br). Configurações e log sincronizam com o módulo pelo navegador logado na base.</p>
</div>
<div class="grade" id="situacoes"></div>
<div class="acoes"><button type="button" class="primario" id="salvar">Salvar configurações deste terminal</button>
<button type="button" id="recarregar">Recarregar impressoras</button></div>
<div id="aviso" role="status"></div>
<p class="miudo">Integração extra via Painel Master · Gerenciador de Impressões · © Edgar Meireles</p>
</main><script>
'use strict';
var estado=null;
var ROTULOS={produto_preco:'Etiqueta de produto / preço',codigo_barras:'Etiqueta de código de barras',os_equipamento:'Etiqueta de OS (QR)',prateleira:'Etiqueta de prateleira',envio_retirada:'Etiqueta de envio / retirada',lote_balanco:'Etiqueta de lote do balanço',troca_devolucao:'Etiqueta de troca / devolução',pedido:'Etiqueta de pedido',equipamento:'Etiqueta de equipamento',pdv_comprovante:'PDV — comprovante de venda',pdv_reducao_z:'PDV — Redução Z / fechamento',documento_a4:'Documento A4',termo:'Termo / comprovante térmico avulso',documento:'Documento (apelido de termo)',padrao:'Padrão (demais situações)'};
function $(id){return document.getElementById(id)}
function esc(v){return String(v==null?'':v).replace(/[&<>"]/g,function(c){return{'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c]})}
function aviso(msg,ok){var a=$('aviso');a.textContent=msg;a.className=ok?'':'erro';a.style.display='block'}
function api(rota,corpo){return fetch(rota,{method:corpo?'POST':'GET',headers:{'Content-Type':'application/json'},body:corpo?JSON.stringify(corpo):undefined}).then(function(r){return r.json()})}
function opcoesImpressoras(selecionada){
 var html='<option value="">(padrão do Windows)</option>';
 (estado.impressoras||[]).forEach(function(i){html+='<option value="'+esc(i.nome)+'"'+(i.nome===selecionada?' selected':'')+'>'+esc(i.nome)+(i.padrao?' [padrão]':'')+(i.offline?' [offline]':'')+'</option>'});
 if(selecionada&&!(estado.impressoras||[]).some(function(i){return i.nome===selecionada})){
  html+='<option value="'+esc(selecionada)+'" selected>'+esc(selecionada)+' [gravada, NÃO encontrada neste Windows]</option>'}
 return html}
function opcoesPerfis(selecionado){return Object.keys(estado.perfis||{}).map(function(k){
 return '<option value="'+k+'"'+(k===selecionado?' selected':'')+'>'+esc(estado.perfis[k].rotulo)+'</option>'}).join('')}
function montar(){
 $('terminal-nome').value=estado.terminal_nome||'';$('porta').value=estado.porta;
 $('origens').value=(estado.origens_permitidas||[]).join(', ');
 $('permitir-raw').checked=!!estado.permitir_raw;$('painel-url').value=estado.painel_url||'';
 $('resumo').textContent='Terminal '+estado.terminal_id+' · '+(estado.impressoras||[]).length+' impressora(s) neste Windows · '+
  estado.logs_pendentes+' log(s) aguardando sincronizar com o módulo'+(estado.impressoras_erro?' · Erro ao listar: '+estado.impressoras_erro:'');
 $('situacoes').innerHTML=Object.keys(ROTULOS).map(function(chave){
  var sit=(estado.situacoes[chave]||{}),c=sit.config||{};
  return '<div class="card" data-situacao="'+chave+'"><h2>'+esc(ROTULOS[chave])+'</h2>'
  +'<label>Impressora deste terminal</label><select data-campo="impressora">'+opcoesImpressoras(c.impressora||'')+'</select>'
  +(c.impressora&&!sit.encontrada?'<p class="miudo nao-encontrada">Nome gravado não encontrado; resolvida: '+esc(sit.impressora_resolvida||'nenhuma')+'. Se o nome mudou no Windows, escolha a nova ou informe um trecho abaixo.</p>':'')
  +'<label>Trecho p/ achar se o nome mudar</label><input data-campo="impressora_busca" value="'+esc(c.impressora_busca||'')+'" placeholder="Ex.: Argox">'
  +'<div class="linha"><div><label>Perfil</label><select data-campo="perfil">'+opcoesPerfis(c.perfil)+'</select></div>'
  +'<div><label>Colunas (80 mm)</label><select data-campo="colunas">'
  +[1,2,3].map(function(n){return '<option value="'+n+'"'+(Number(c.colunas||1)===n?' selected':'')+'>'+n+'</option>'}).join('')+'</select></div></div>'
  +'<div class="linha"><div><label>Largura etiqueta (mm)</label><input data-campo="largura_etiqueta_mm" type="number" step="0.5" value="'+esc(c.largura_etiqueta_mm||'')+'"></div>'
  +'<div><label>Altura etiqueta (mm)</label><input data-campo="altura_etiqueta_mm" type="number" step="0.5" value="'+esc(c.altura_etiqueta_mm||'')+'"></div></div>'
  +'<div class="linha"><div><label>Margem esquerda (mm)</label><input data-campo="margem_esquerda_mm" type="number" step="0.5" value="'+esc(c.margem_esquerda_mm||0)+'"></div>'
  +'<div><label>Margem topo (mm)</label><input data-campo="margem_topo_mm" type="number" step="0.5" value="'+esc(c.margem_topo_mm||0)+'"></div></div>'
  +'<div class="linha"><div><label>Espaço entre colunas</label><input data-campo="espacamento_colunas" type="number" min="1" max="10" value="'+esc(c.espacamento_colunas||2)+'"></div>'
  +'<div><label>Avanço final (mm)</label><input data-campo="avanco_mm" type="number" step="0.5" value="'+esc(c.avanco_mm||0)+'"></div></div>'
  +'<div class="linha"><div><label>Cópias</label><input data-campo="copias" type="number" min="1" max="20" value="'+esc(c.copias||1)+'"></div>'
  +'<div><label>Cortar ao fim</label><select data-campo="cortar"><option value="">Padrão do perfil</option>'
  +'<option value="1"'+(c.cortar===true?' selected':'')+'>Sim</option><option value="0"'+(c.cortar===false?' selected':'')+'>Não</option></select></div></div>'
  +'<div class="acoes"><button type="button" data-acao="teste">Imprimir teste</button>'
  +'<button type="button" data-acao="fila">Excluir fila desta impressora</button></div></div>'}).join('');
 document.querySelectorAll('[data-acao]').forEach(function(btn){btn.addEventListener('click',function(){
  var chave=btn.closest('[data-situacao]').dataset.situacao;
  if(btn.dataset.acao==='teste'){aviso('Enviando teste…',true);
   api('/api/teste',{situacao:chave}).then(function(r){aviso(r.ok?r.mensagem:(r.erro||'Não imprimiu.'),!!r.ok);carregar()})
   .catch(function(e){aviso('Não imprimiu: '+e.message,false)})}
  else{if(!confirm('Excluir todos os trabalhos pendentes da fila desta situação?'))return;
   api('/api/limpar-fila',{situacao:chave}).then(function(r){aviso(r.ok?r.mensagem:(r.erro||'Não limpou.'),!!r.ok)})
   .catch(function(e){aviso('Não limpou: '+e.message,false)})}})})}
function coletar(){
 var situacoes={};
 document.querySelectorAll('[data-situacao]').forEach(function(card){
  var c={};card.querySelectorAll('[data-campo]').forEach(function(campo){
   var v=campo.value;
   if(['colunas','espacamento_colunas','copias'].indexOf(campo.dataset.campo)>=0)v=Number(v)||0;
   if(['largura_etiqueta_mm','altura_etiqueta_mm','margem_esquerda_mm','margem_topo_mm','avanco_mm'].indexOf(campo.dataset.campo)>=0)v=Number(v)||0;
   if(campo.dataset.campo==='cortar')v=(v===''?undefined:v==='1');
   c[campo.dataset.campo]=v});
  situacoes[card.dataset.situacao]=c});
 return{terminal_nome:$('terminal-nome').value,porta:Number($('porta').value)||17890,
  token:$('token').value,permitir_raw:$('permitir-raw').checked,painel_url:$('painel-url').value,module_key:$('module-key').value,servidor_token:$('servidor-token').value,
  origens_permitidas:$('origens').value.split(',').map(function(s){return s.trim()}).filter(Boolean),
  situacoes:situacoes}}
function carregar(){api('/api/estado').then(function(r){estado=r;montar()})
 .catch(function(e){aviso('Não carregou o estado local: '+e.message,false)})}
$('salvar').addEventListener('click',function(){api('/api/config',coletar()).then(function(r){
 aviso(r.ok?r.mensagem:(r.erro||'Não salvou.'),!!r.ok);if(r.ok)carregar()})
 .catch(function(e){aviso('Não salvou: '+e.message,false)})});
$('recarregar').addEventListener('click',carregar);
carregar();
</script></body></html>`
