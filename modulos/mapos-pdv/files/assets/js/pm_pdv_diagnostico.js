// PDV Caixa — configuracoes locais e diagnostico do PDV INSTALADO
// (arquivo externo; CSP script-src 'self' sem nonce p/ script).
// Gate: o servidor so entrega esta pagina com pm_app/terminal.
// Impressora: lista (conhecidas neste aparelho + gravada); o
// navegador NAO enumera as impressoras do Windows — a lista
// completa e a definicao da padrao sao da pagina local do .exe
// (dados/Configuracoes-Locais.bat), fallback honesto na tela.
// Testar rede atualiza o banco local (IndexedDB do caixa, mesmo
// 'pm-pdv-offline'/kv 'cache') e mostra logs/resultados na tela.
'use strict';
(function(){
  var $=function(id){return document.getElementById(id);};
  var raiz=document.querySelector('.pm-diag');if(!raiz)return;
  function lsLer(chave,padrao){try{var v=localStorage.getItem('pm_pdv_offline_'+chave);return v?JSON.parse(v):padrao;}catch(e){return padrao;}}
  function lsGravar(chave,valor){try{localStorage.setItem('pm_pdv_offline_'+chave,JSON.stringify(valor));}catch(e){}}
  var app=false;try{app=matchMedia('(display-mode: standalone)').matches||navigator.standalone===true;}catch(e){}
  $('pm-abertura').textContent=(app||raiz.dataset.appInstalado==='1')?'aplicativo instalado':(raiz.dataset.terminal==='1'?'terminal do instalador':'navegador');
  // Padrao de sincronizacao vindo da central (servidor), nunca vazio.
  var cachePadrao=parseInt(raiz.dataset.cachePadrao,10);
  if(isNaN(cachePadrao)||cachePadrao<1)cachePadrao=15;
  var cfg=lsLer('config_local',{})||{};
  // ---- Logs locais (mesma chave do caixa), recentes no topo ----
  function logsAtuais(){return lsLer('logs_locais',[])||[];}
  function mostrarLogs(){
    var logs=logsAtuais();
    $('pm-logs').innerHTML=logs.length?logs.slice().reverse().slice(0,80).map(function(l){
        var d=document.createElement('div');
        d.textContent=new Date(l.em).toLocaleString('pt-BR')+' · ['+l.tipo+'] '+l.mensagem;
        return d.outerHTML;}).join('')
      :'Nenhum log neste aparelho ainda (o caixa registra eventos ao operar).';
  }
  function logLocal(tipo,mensagem){
    var logs=logsAtuais();
    logs.push({em:new Date().toISOString(),tipo:tipo,mensagem:String(mensagem||'').slice(0,300)});
    if(logs.length>500)logs=logs.slice(logs.length-500);
    lsGravar('logs_locais',logs);mostrarLogs();
  }
  mostrarLogs();
  $('pm-logs-exportar').addEventListener('click',function(){
    var texto=logsAtuais().map(function(l){return l.em+' ['+l.tipo+'] '+l.mensagem;}).join('\n');
    var a=document.createElement('a');
    a.href=URL.createObjectURL(new Blob([texto],{type:'text/plain'}));
    a.download='pdv-logs-locais.txt';a.click();
    setTimeout(function(){URL.revokeObjectURL(a.href);},2000);
  });
  // ---- Impressora em LISTA (nao digitar, salvo fallback) ----
  function impressorasConhecidas(){
    var lista=[];
    (cfg.impressoras_conhecidas||[]).forEach(function(n){if(n&&lista.indexOf(n)<0)lista.push(n);});
    if(cfg.impressora_padrao&&lista.indexOf(cfg.impressora_padrao)<0)lista.push(cfg.impressora_padrao);
    return lista;
  }
  function montarImpressoras(selecionada){
    var sel=$('pm-cfg-impressora'),lista=impressorasConhecidas();
    sel.innerHTML='';
    var o=document.createElement('option');o.value='';
    o.textContent='Padrão do sistema (Windows)';sel.appendChild(o);
    lista.forEach(function(nome){
      var op=document.createElement('option');op.value=nome;op.textContent=nome;sel.appendChild(op);
    });
    var om=document.createElement('option');om.value='__manual';
    om.textContent='Outra impressora (digitar o nome exato)…';sel.appendChild(om);
    sel.value=selecionada||'';
    if(sel.value!==(selecionada||''))sel.value='';
    $('pm-cfg-impressora-manual').classList.toggle('oculto',sel.value!=='__manual');
    $('pm-impressora-meta').textContent=lista.length
      ? lista.length+' impressora(s) conhecida(s) neste aparelho. A lista completa do Windows e a escolha da padrão ficam em dados/Configuracoes-Locais.bat (página local do aplicativo).'
      : 'O navegador não lista as impressoras do Windows: escolha “Padrão do sistema” ou abra dados/Configuracoes-Locais.bat para selecionar entre as instaladas neste PC (fallback: “Outra impressora”).';
  }
  function impressoraEscolhida(){
    var sel=$('pm-cfg-impressora');
    return sel.value==='__manual'?$('pm-cfg-impressora-manual').value.trim():sel.value;
  }
  function estadoSilenciosa(){
    var el=$('pm-silenciosa-estado');
    if(cfg.impressao_silenciosa){
      el.className='estado ok';
      el.textContent='Impressão sem confirmação: ATIVA neste terminal'
        +(cfg.impressora_padrao?' · impressora: '+cfg.impressora_padrao:' · impressora padrão do Windows')
        +' · vale na próxima abertura do caixa (--kiosk-printing do lançador).';
      $('pm-ativar-silenciosa').textContent='Impressão sem confirmação ativa ✓ (reaplicar)';
    }else{
      el.className='estado aguardando';
      el.textContent='Impressão sem confirmação: DESLIGADA — o navegador pode pedir confirmação ao imprimir.';
      $('pm-ativar-silenciosa').textContent='Ativar impressão sem confirmação';
    }
  }
  function mostrarCfg(){
    montarImpressoras(cfg.impressora_padrao||'');
    $('pm-cfg-silenciosa').checked=!!cfg.impressao_silenciosa;
    // Autopreenchido: valor local salvo ou padrao da central.
    var min=parseInt(cfg.cache_atualizacao_minutos,10);
    $('pm-cfg-cache').value=(isNaN(min)||min<1)?cachePadrao:Math.min(1440,min);
    $('pm-impressora-atual').textContent=cfg.impressora_padrao||'padrão do sistema';
    if(cfg.largura_bobina_mm===58||cfg.largura_bobina_mm===80)$('pm-largura').value=String(cfg.largura_bobina_mm);
    estadoSilenciosa();
  }
  function coletar(){
    cfg.impressora_padrao=impressoraEscolhida();
    if(cfg.impressora_padrao){
      cfg.impressoras_conhecidas=impressorasConhecidas();
      if(cfg.impressoras_conhecidas.indexOf(cfg.impressora_padrao)<0)
        cfg.impressoras_conhecidas.push(cfg.impressora_padrao);
    }
    cfg.impressao_silenciosa=$('pm-cfg-silenciosa').checked;
    var min=parseInt($('pm-cfg-cache').value,10);
    cfg.cache_atualizacao_minutos=isNaN(min)?cachePadrao:Math.max(1,Math.min(1440,min));
    cfg.largura_bobina_mm=parseInt($('pm-largura').value,10)===58?58:80;
    lsGravar('config_local',cfg);
  }
  mostrarCfg();
  $('pm-cfg-impressora').addEventListener('change',function(){
    $('pm-cfg-impressora-manual').classList.toggle('oculto',this.value!=='__manual');
    if(this.value==='__manual')$('pm-cfg-impressora-manual').focus();
  });
  $('pm-cfg-salvar').addEventListener('click',function(){
    coletar();mostrarCfg();
    $('pm-cfg-aviso').textContent=' Salvo neste aparelho.';
    logLocal('config_locais','Configurações locais salvas (impressora='+(cfg.impressora_padrao||'padrão do sistema')
      +', silenciosa='+(cfg.impressao_silenciosa?'sim':'não')+', sincronização='+cfg.cache_atualizacao_minutos+' min).');
  });
  // Um clique: ativa a impressao sem confirmacao neste terminal.
  $('pm-ativar-silenciosa').addEventListener('click',function(){
    coletar();
    cfg.impressao_silenciosa=true;
    $('pm-cfg-silenciosa').checked=true;
    lsGravar('config_local',cfg);mostrarCfg();
    logLocal('impressao','Impressão sem confirmação ativada neste terminal (impressora='
      +(cfg.impressora_padrao||'padrão do Windows')+'); --kiosk-printing vale na próxima abertura do caixa pelo lançador.');
    $('pm-imprimir-aviso').textContent=' Ativada. Feche e abra o caixa pelo aplicativo para valer.';
  });
  // ---- Banco local: mesmo IndexedDB do caixa ----
  function kvSetCache(dados){
    return new Promise(function(resolve){
      if(!window.indexedDB){lsGravar('kv_cache',dados);resolve(false);return;}
      var req=indexedDB.open('pm-pdv-offline',1);
      req.onupgradeneeded=function(){
        var db=req.result;
        if(!db.objectStoreNames.contains('kv'))db.createObjectStore('kv',{keyPath:'chave'});
        if(!db.objectStoreNames.contains('fila'))db.createObjectStore('fila',{keyPath:'uuid'});
      };
      req.onsuccess=function(){
        try{
          var tx=req.result.transaction('kv','readwrite');
          tx.objectStore('kv').put({chave:'cache',valor:dados});
          tx.oncomplete=function(){resolve(true);};
          tx.onerror=function(){lsGravar('kv_cache',dados);resolve(false);};
        }catch(e){lsGravar('kv_cache',dados);resolve(false);}
      };
      req.onerror=function(){lsGravar('kv_cache',dados);resolve(false);};
    });
  }
  function atualizarBancoLocal(){
    var el=$('pm-rede-cache');
    estado(el,null,'atualizando banco local…');
    var opcoes={credentials:'same-origin',cache:'no-store',
        headers:{'Accept':'application/json'}};
    var timer=null;
    if(window.AbortController){var ctrl=new AbortController();opcoes.signal=ctrl.signal;
      timer=setTimeout(function(){ctrl.abort();},150000);}
    return fetch(raiz.dataset.urlCache,opcoes)
      .then(function(r){return r.text().then(function(t){
        var d=null;try{d=JSON.parse(t);}catch(e){}
        return {status:r.status,d:d,urlFinal:r.url||'',texto:t};});})
      .finally(function(){if(timer)clearTimeout(timer);})
      .then(function(res){
        var dados=res.d&&res.d.data?res.d.data:null;
        // Sucesso e ok+data (HTTP 200 com dados e SUCESSO, nunca
        // "erro 200"): contagens do que baixou, mesmo se alguma
        // lista vier vazia.
        if(res.status>=200&&res.status<300&&res.d&&res.d.ok!==false&&dados&&typeof dados==='object'){
          return kvSetCache(dados).then(function(){
            var partes=[];
            [['produtos','produtos'],['clientes','clientes'],['servicos','serviços'],
             ['formas_pagamento','formas de pagamento'],['equipamentos','equipamentos']]
             .forEach(function(par){
               if(Array.isArray(dados[par[0]]))partes.push(dados[par[0]].length+' '+par[1]);});
            var msg='Banco local atualizado'+(partes.length?': '+partes.join(', '):'')
              +' · '+new Date().toLocaleTimeString('pt-BR');
            estado(el,true,msg);logLocal('cache',msg+'.');
          });
        }
        // Erro real: a base responde JSON {ok:false,error:...}
        // (inclusive com HTTP 200) — mostrar a MENSAGEM, nunca o
        // codigo como se fosse o erro. Sem sessao de operador o
        // cache (dados da base) nao baixa: honesto na tela/log.
        var detalhe=res.d&&(res.d.error||res.d.erro)?String(res.d.error||res.d.erro):'';
        var motivo;
        if(res.status===401||res.status===403)
          motivo='não atualizado aqui: entre no caixa uma vez para baixar os dados da base';
        else if(detalhe)
          motivo='não atualizado: '+detalhe;
        else if(!res.d&&(/\/login(\/|\?|$)/.test(res.urlFinal)||/formLogin|name="email"/.test(res.texto||'')))
          motivo='não atualizado: sessão do caixa expirada/perdida (a base devolveu a tela de login, HTTP '+res.status+' sem JSON). Entre no caixa uma vez e teste de novo — o banco local baixa logo após o login';
        else if(!res.d)
          motivo='não atualizado: a base respondeu HTTP '+res.status+' sem JSON (erro PHP/WAF na base?). Confira o log da base e reimplante o PDV pelo Painel';
        else
          motivo='não atualizado: a base não devolveu os dados do banco local'
            +(res.status>=400?' (HTTP '+res.status+')':'');
        estado(el,false,motivo);logLocal('cache','Teste de rede: banco local '+motivo+'.');
      })
      .catch(function(err){
        var motivo=(err&&err.name==='AbortError')
          ? 'não atualizado: tempo esgotado (150s) baixando produtos/clientes — base/Painel demorou demais (base grande pagina a APIv2). Tente de novo; se repetir, confira a hospedagem'
          : 'não atualizado (sem rede/base inacessível)';
        estado(el,false,motivo);
        logLocal('cache','Teste de rede: banco local '+motivo+'.');
      });
  }
  // ---- Rede: aparelho + base + Painel + banco local + logs ----
  function estado(el,ok,txt){el.className=ok===null?'aguardando':(ok?'ok':'erro');el.textContent=txt;}
  var testando=false;
  function testarRede(){
    if(testando)return;testando=true;
    estado($('pm-rede-aparelho'),navigator.onLine,navigator.onLine?'online':'offline (sem rede neste aparelho)');
    estado($('pm-rede-base'),null,'testando…');estado($('pm-rede-painel'),null,'testando…');
    var t0=performance.now();
    var pBase=fetch(raiz.dataset.urlToken,{credentials:'same-origin',cache:'no-store',headers:{'Accept':'application/json'}})
      .then(function(r){var ms=Math.round(performance.now()-t0);
        estado($('pm-rede-base'),r.ok,r.ok?'alcançou · '+ms+' ms':'respondeu HTTP '+r.status+' · '+ms+' ms');
        logLocal('rede','Base '+(r.ok?'alcançada':'HTTP '+r.status)+' em '+ms+' ms.');})
      .catch(function(){estado($('pm-rede-base'),false,'não alcançou (sem internet/rede ou base fora do ar)');
        logLocal('rede','Base não alcançada no teste de rede.');});
    var pPainel=fetch(raiz.dataset.urlAjax,
        {credentials:'same-origin',cache:'no-store',headers:{'Accept':'application/json'}})
      .then(function(r){return r.text().then(function(t){
        var d={};try{d=JSON.parse(t);}catch(e){}
        d._status=r.status;return d;});})
      .then(function(d){
        if(d._status===403&&d.code==='SOMENTE_APP_INSTALADO'){
          estado($('pm-rede-painel'),false,'não testado: abra pelo aplicativo instalado');
          logLocal('rede','Teste ao Painel barrado: configurações locais só no aplicativo instalado.');}
        else if(d.painel_ok){estado($('pm-rede-painel'),true,'alcançou · '+d.painel_ms+' ms');
          logLocal('rede','Painel Master alcançado a partir da base em '+d.painel_ms+' ms.');}
        else{var http=d.painel_http||(d._status>=400?d._status:0);
          // Diagnóstico preciso (v1.6.28): HTTP + código + causa
          // provável vindos do servidor (sem URL/chave do módulo).
          var diag=(http?'HTTP '+http:'sem resposta')+(d.painel_codigo?' · '+d.painel_codigo:'');
          estado($('pm-rede-painel'),false,'não alcançou ('+diag+')'+(d.painel_causa?' — '+d.painel_causa:' — avise o administrador'));
          logLocal('rede','Painel Master não alcançado a partir da base ('+diag+')'+(d.painel_causa?': '+d.painel_causa:'.'));}
      })
      .catch(function(){estado($('pm-rede-painel'),false,'não foi possível testar');
        logLocal('rede','Teste ao Painel Master não foi possível.');});
    // Sempre que testar a rede, atualiza o banco local e exibe logs.
    Promise.all([pBase,pPainel]).then(atualizarBancoLocal)
      .then(function(){mostrarLogs();testando=false;},
            function(){mostrarLogs();testando=false;});
  }
  $('pm-testar-rede').addEventListener('click',testarRede);
  // Excluir fila de impressao e desinstalar sao do Windows (fila,
  // atalhos, perfil): o navegador nao alcanca — delega a pagina
  // local do aplicativo, com o caminho exato na tela e no log.
  $('pm-fila-desinstalar').addEventListener('click',function(){
    var aviso=$('pm-imprimir-aviso');
    aviso.textContent=' Abra dados/Configuracoes-Locais.bat na pasta do PDV instalado'
      +' (ou o atalho “PDV Caixa - Configurações”): lá ficam “Excluir fila de impressão”'
      +' e “Desinstalar o PDV deste computador”. O navegador não acessa a fila nem o perfil do Windows.';
    logLocal('manutencao','Fila de impressão/desinstalar delegados à página local do aplicativo (dados/Configuracoes-Locais.bat).');
  });
  window.addEventListener('online',testarRede);window.addEventListener('offline',testarRede);
  testarRede();
  // ---- Teste de impressao (58/80 mm) ----
  function escapar(s){return String(s).replace(/[&<>"']/g,function(c){return{'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c];});}
  function testeImpressao(){
    var mm=parseInt($('pm-largura').value,10)===58?58:80,t=$('pm-teste-impressao');
    t.className='largura-'+mm;
    t.innerHTML='<strong>TESTE DE IMPRESSÃO</strong><br>PDV Caixa — Painel Master<br>'
      +new Date().toLocaleString('pt-BR')+'<br>Bobina '+mm+' mm<br>'
      +'Impressora: '+escapar($('pm-impressora-atual').textContent)+'<br>'
      +'--------------------------------<br>1x Produto de teste&nbsp;&nbsp;R$ 10,00<br>'
      +'2x Item de exemplo&nbsp;&nbsp;R$ 5,00<br><strong>TOTAL&nbsp;&nbsp;R$ 20,00</strong><br>'
      +'--------------------------------<br>Se leu até aqui sem corte,<br>a impressora está alinhada.<br>'
      +'<br>*** TESTE — SEM VALOR FISCAL ***';
  }
  $('pm-largura').addEventListener('change',testeImpressao);testeImpressao();
  $('pm-imprimir-teste').addEventListener('click',function(){
    testeImpressao();
    var aviso=$('pm-imprimir-aviso');
    if(aviso)aviso.textContent=cfg.impressao_silenciosa
      ?' Imprimindo sem confirmação na impressora padrão…'
      :' Abrindo a impressão na impressora padrão (pode pedir confirmação)…';
    logLocal('impressao','Página de teste enviada (bobina '+$('pm-largura').value+' mm, silenciosa='+(cfg.impressao_silenciosa?'sim':'não')+').');
    window.print();
  });
})();
