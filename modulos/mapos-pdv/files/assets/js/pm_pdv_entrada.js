// PDV Caixa — entrada/login e escolha pos-login (arquivo EXTERNO).
// A CSP da base e script-src 'self' SEM nonce p/ script (o nonce so
// vale p/ style-src): JS inline nesta tela era BLOQUEADO pelo
// navegador — no app instalado (perfil proprio, sem sessao quente)
// isso matava a renovacao de CSRF, o alerta de senha salva
// (autofill) e o splash; no navegador o form nativo mascarava.
// Por isso todo o JS da entrada vive aqui, servido da mesma origem.
'use strict';
(function(){
  var splash=document.getElementById('pm-splash');if(!splash)return;
  var standalone=false;
  try{standalone=window.matchMedia('(display-mode: standalone)').matches
    ||window.matchMedia('(display-mode: window-controls-overlay)').matches
    ||navigator.standalone===true;}catch(e){}
  var jaViu=false;
  try{jaViu=sessionStorage.getItem('pm_pdv_splash_visto')==='1';}catch(e){}
  if((splash.dataset.app!=='1'&&!standalone)||jaViu)return;
  try{sessionStorage.setItem('pm_pdv_splash_visto','1');}catch(e){}
  var reduzido=false;
  try{reduzido=window.matchMedia('(prefers-reduced-motion: reduce)').matches;}catch(e){}
  splash.hidden=false;
  var saiu=false,timerSaida=null,timerFim=null;
  function focar(){
    // Só foca o ID se o foco estiver "solto" (body/splash): o
    // timer de saída (360ms) NÃO pode arrancar o foco de quem já
    // clicou/tabou p/ a senha e começou a digitar — os caracteres
    // seguintes iam p/ o ID e o login falhava só no app (splash
    // só existe no aplicativo instalado).
    var campo=document.getElementById('pm-identificador');
    var atual=document.activeElement;
    if(campo&&(!atual||atual===document.body||atual===splash))campo.focus();
  }
  function sair(){
    if(saiu)return;saiu=true;
    clearTimeout(timerSaida);clearTimeout(timerFim);
    document.removeEventListener('keydown',aoTeclar,true);
    splash.classList.add('saindo');
    timerFim=setTimeout(function(){splash.hidden=true;focar();},reduzido?0:360);
    focar();
  }
  function aoTeclar(ev){
    // Operador/leitor já digitando: pula o splash sem perder o
    // primeiro caractere do ID/crachá.
    if(ev.key&&ev.key.length===1&&!ev.ctrlKey&&!ev.metaKey&&!ev.altKey){
      var campo=document.getElementById('pm-identificador');
      var atual=document.activeElement;
      var emCampo=atual&&(atual.tagName==='INPUT'||atual.tagName==='TEXTAREA'||atual.isContentEditable);
      if(campo&&!emCampo){
        ev.preventDefault();
        // ID pré-preenchido (volta de erro/autofill) não concatena:
        // a digitação nova substitui o valor que estava lá.
        if(campo.dataset.pmPreenchido==='1'){campo.value='';delete campo.dataset.pmPreenchido;}
        campo.value+=ev.key;
      }
    }
    sair();
  }
  splash.addEventListener('pointerdown',sair);
  document.addEventListener('keydown',aoTeclar,true);
  timerSaida=setTimeout(sair,reduzido?200:1150);
})();
(function(){
  function iniciar(){
  // CSRF da base regenera a cada POST (v1.6.13): o token embutido
  // na página fica velho se outra aba/janela postar ou a tela ficar
  // aberta — o POST caía em 403 HTML antes do controller. Padrão:
  // token sempre lido do cookie no envio; num 403/sem JSON, renova
  // em pdv_caixa/token (público, sem permissão) e repete UMA vez.
  // Nunca 403 cru para o operador.
  function tokenDoCookie(form){
    var nome=form.dataset.csrfCookie;if(!nome)return '';
    var partes=document.cookie.split(';');
    for(var i=0;i<partes.length;i++){var kv=partes[i].trim().split('=');
      if(kv[0]===nome)return decodeURIComponent(kv.slice(1).join('='));}
    return '';
  }
  function aplicarToken(form,valor){
    if(!valor)return;
    var c=form.querySelector('input[name="'+form.dataset.csrfName+'"]');
    if(c)c.value=valor;
  }
  function sincronizar(form){aplicarToken(form,tokenDoCookie(form));}
  function renovarToken(form){
    return fetch(form.dataset.urlToken,{credentials:'same-origin',headers:{'Accept':'application/json'}})
      .then(function(r){return r.text();})
      .then(function(txt){var d={};try{d=JSON.parse(txt);}catch(e){}
        var v=d.MAPOS_TOKEN||d.csrf_hash||tokenDoCookie(form);aplicarToken(form,v);return !!v;})
      .catch(function(){sincronizar(form);return false;});
  }
  // Tela de escolha (pós-login): sincroniza antes de enviar; se o
  // token ainda assim estiver velho, renova e reenvia uma vez.
  var escolha=document.getElementById('pm-escolha-form');
  if(escolha){
    var reenviando=false;
    escolha.addEventListener('submit',function(ev){
      if(reenviando)return;
      sincronizar(escolha);
      // Confere o token no servidor sem gastar o POST da escolha:
      // GET token devolve o token vigente do cookie.
      ev.preventDefault();
      var btn=ev.submitter;
      renovarToken(escolha).then(function(){
        reenviando=true;
        if(btn&&btn.name){var h=document.createElement('input');h.type='hidden';h.name=btn.name;h.value=btn.value;escolha.appendChild(h);}
        escolha.submit();
      });
    });
  }
  var form=document.getElementById('pm-entrada-form');if(!form)return;
  var erro=document.getElementById('pm-entrada-erro'),btn=document.getElementById('pm-entrar');
  var ident=document.getElementById('pm-identificador'),senha=document.getElementById('pm-senha');
  var aviso=document.getElementById('pm-senha-aviso');
  var btnMostrar=document.getElementById('pm-mostrar-senha');
  var campoCliente=document.getElementById('pm-cliente-app');
  var campoAutomatica=document.getElementById('pm-senha-automatica');
  var enviando=false; // serializa: Enter repetido não disputa token
  // Origem: aplicativo instalado (janela app/PWA standalone) x
  // terminal do instalador x navegador comum — vai no envio só p/
  // diagnóstico no log (sem senha), p/ separar os casos.
  var appInstalado=form.dataset.appInstalado==='1';
  try{appInstalado=appInstalado||window.matchMedia('(display-mode: standalone)').matches
    ||window.matchMedia('(display-mode: window-controls-overlay)').matches
    ||navigator.standalone===true;}catch(e){}
  var temTerminal=!!form.querySelector('input[name="terminal"]');
  var clienteApp=appInstalado?'app_instalado':(temTerminal?'terminal':'navegador');
  if(campoCliente)campoCliente.value=clienteApp;
  var origemApp=document.getElementById('pm-origem-app');
  if(origemApp&&appInstalado)origemApp.textContent=' · aplicativo instalado';
  // Configurações locais só no PDV instalado: o servidor já mostra
  // o link com pm_app/terminal; PWA standalone aberto sem pm_app
  // (atalho antigo) revela aqui e marca pm_app=1 no destino.
  var diagLink=document.getElementById('pm-diag-link');
  if(diagLink&&appInstalado){
    diagLink.hidden=false;
    if(diagLink.href.indexOf('pm_app=')<0)
      diagLink.href+=(diagLink.href.indexOf('?')>=0?'&':'?')+'pm_app=1';
  }
  // Senha salva do navegador (autofill) é a causa do
  // senha_nao_confere SÓ no aplicativo instalado (v1.6.24): o
  // instalador abre Edge/Chrome com PERFIL PRÓPRIO do terminal;
  // a senha salva nesse perfil (antiga, de antes da troca) era
  // preenchida sem o operador perceber — inclusive DE NOVO após
  // o erro limpar o campo e focar — e a digitação por cima
  // concatenava salva+digitada. Na web (outro perfil, sem senha
  // salva) a mesma senha entrava. Correção: senha do caixa é
  // SEMPRE digitada/colada pelo operador neste terminal
  // compartilhado — valor que aparece sem digitação é REMOVIDO
  // com aviso, e o envio com senha automática é bloqueado.
  // "Manual" só conta edição de verdade: Tab/Shift/CapsLock no
  // campo NÃO marcam manual (antes marcavam e o autofill que
  // chegava depois passava como digitado, sem aviso).
  var senhaManual=false,senhaSalvaRemovida=false;
  senha.addEventListener('keydown',function(ev){
    if((ev.key&&ev.key.length===1&&!ev.ctrlKey&&!ev.metaKey)||ev.key==='Backspace'||ev.key==='Delete'){
      senhaManual=true;atualizarAviso();
    }
  });
  ['paste','beforeinput'].forEach(function(t){
    senha.addEventListener(t,function(){senhaManual=true;atualizarAviso();});
  });
  function senhaAutomatica(){return !!senha.value&&!senhaManual;}
  function neutralizarSenhaSalva(){
    // v1.6.27: NÃO remove nem bloqueia senha preenchida. Remover/
    // bloquear (v1.6.24) quebrou o login no navegador (senha certa
    // sumia e o envio não saía). Login é pela senha do OPERADOR,
    // digitada ou preenchida — quem confere é o servidor.
    return false;
  }
  function atualizarAviso(){
    if(!aviso)return;
    var msgs=[];
    if(senhaAutomatica())msgs.push('Senha preenchida automaticamente: confira se é a senha de acesso do PDV deste operador (não a senha do sistema).');
    if(capsLigado)msgs.push('Caps Lock está LIGADO — a senha diferencia maiúsculas de minúsculas.');
    aviso.textContent=msgs.join(' ');
    aviso.hidden=!msgs.length;
    if(campoAutomatica&&!senhaSalvaRemovida)campoAutomatica.value=senhaAutomatica()?'1':'0';
  }
  // ID pré-preenchido (volta de erro): selecionar ao focar p/ a
  // digitação/leitor substituir, nunca concatenar (ID colado em
  // outro usuário = senha_nao_confere com registros=1).
  if(ident.value)ident.dataset.pmPreenchido='1';
  ident.addEventListener('focus',function(){if(ident.value)ident.select();});
  ident.addEventListener('keydown',function(){delete ident.dataset.pmPreenchido;});
  // Autofill também chega ao focar a senha (e após o erro limpar
  // + focar): confere logo depois do foco e remove se automática.
  senha.addEventListener('focus',function(){setTimeout(neutralizarSenhaSalva,60);});
  var capsLigado=false;
  [ident,senha].forEach(function(campo){
    ['keydown','keyup'].forEach(function(t){
      campo.addEventListener(t,function(ev){
        if(ev.getModifierState){var c=ev.getModifierState('CapsLock');
          if(c!==capsLigado){capsLigado=c;atualizarAviso();}}
      });
    });
  });
  if(btnMostrar)btnMostrar.addEventListener('click',function(){
    var mostrar=senha.type==='password';
    senha.type=mostrar?'text':'password';
    btnMostrar.textContent=mostrar?'Ocultar':'Mostrar';
    btnMostrar.setAttribute('aria-pressed',mostrar?'true':'false');
    senha.focus();
  });
  // Autofill costuma chegar depois do carregamento: confere (e
  // remove) em alguns instantes, no foco e no envio.
  neutralizarSenhaSalva();
  [100,500,1200,2500].forEach(function(ms){setTimeout(neutralizarSenhaSalva,ms);});
  ident.addEventListener('keydown',function(ev){
    if(ev.key==='Enter'){ev.preventDefault();senha.focus();}
  });
  function tentar(repetiu){
    sincronizar(form);
    // Mesmo formato do login web nativo: urlencoded UTF-8
    // (URLSearchParams percent-encoda acentos/especiais). O
    // FormData anterior mandava multipart — provado no ambiente
    // que o servidor aceita os dois com senha especial, mas
    // igualar ao web elimina a variável app x web de vez.
    var dados=new URLSearchParams(new FormData(form));
    return fetch(form.dataset.urlEntrarId,{method:'POST',body:dados,credentials:'same-origin',
        headers:{'X-Requested-With':'XMLHttpRequest','Accept':'application/json',
          'Content-Type':'application/x-www-form-urlencoded; charset=UTF-8'}})
      .then(function(r){return r.text().then(function(txt){return{status:r.status,txt:txt};});})
      .then(function(res){
        var d=null;try{d=JSON.parse(res.txt);}catch(e){}
        if((res.status===403||!d)&&!repetiu){
          // Token velho/disputado: renova e repete uma vez, sem
          // mostrar 403 cru nem culpar a senha.
          return renovarToken(form).then(function(){return tentar(true);});
        }
        if(d&&d.MAPOS_TOKEN)aplicarToken(form,d.MAPOS_TOKEN);else sincronizar(form);
        if(d&&d.result===true){
          window.location.assign(typeof d.destino==='string'&&d.destino?d.destino:form.dataset.destino);
          return;
        }
        var msg=d&&d.message?String(d.message)
          :'Não foi possível autenticar agora (o servidor recusou o envio, HTTP '+res.status+'). Recarregue a página e tente de novo; se continuar, avise o administrador.';
        erro.textContent=msg.replace(/<[^>]*>/g,' ').replace(/\s+/g,' ').trim();erro.hidden=false;
        enviando=false;
        // Pausa curta do PDV (429): conta os segundos na tela e
        // reabilita sozinho — operador nao fica tentando no escuro
        // nem a pausa vira bloqueio misterioso.
        var retry=d&&d.retry_after_segundos?parseInt(d.retry_after_segundos,10):0;
        if(retry>0){
          btn.disabled=true;
          var restante=retry;
          var baseMsg=erro.textContent;
          var tick=function(){
            if(restante<=0){btn.disabled=false;btn.textContent='Entrar no caixa';
              erro.textContent='Já pode tentar de novo.';senha.focus();return;}
            btn.textContent='Aguarde '+restante+' s';
            erro.textContent=baseMsg;
            restante--;setTimeout(tick,1000);
          };
          tick();
        }else{btn.disabled=false;btn.textContent='Entrar no caixa';}
        // Senha limpa após o erro (nunca reaproveita a recusada,
        // inclusive a que veio do preenchimento automático) e o
        // campo volta oculto p/ a nova digitação.
        senha.value='';senhaManual=false;senhaSalvaRemovida=false;senha.type='password';
        if(btnMostrar){btnMostrar.textContent='Mostrar';btnMostrar.setAttribute('aria-pressed','false');}
        atualizarAviso();senha.focus();
        // Edge/Chrome pode RE-preencher a senha salva ao focar:
        // remove de novo p/ a nova digitação não concatenar.
        setTimeout(neutralizarSenhaSalva,60);
        setTimeout(neutralizarSenhaSalva,400);
      });
  }
  form.addEventListener('submit',function(ev){
    ev.preventDefault();if(enviando)return;
    // Nunca envia senha automática (salva): remove, avisa e pede
    // a digitação — enviar era o senha_nao_confere só no app.
    if(neutralizarSenhaSalva()){erro.hidden=true;senha.focus();return;}
    if(!ident.value.trim()){ident.focus();return;}
    if(!senha.value){senha.focus();return;}
    enviando=true;
    atualizarAviso(); // registra no envio se a senha veio automática
    erro.hidden=true;btn.disabled=true;btn.textContent='Entrando…';
    tentar(false).catch(function(){
      erro.textContent='Não foi possível falar com o servidor. Confira a conexão e tente de novo.';
      erro.hidden=false;enviando=false;btn.disabled=false;btn.textContent='Entrar no caixa';});
  });
  }
  if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',iniciar);else iniciar();
})();
