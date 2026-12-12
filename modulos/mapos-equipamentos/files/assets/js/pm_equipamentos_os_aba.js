// Equipamentos v1.0.1 — aba "Equipamentos" na tela da OS da base.
// O patch do módulo (manifesto, patch_aba_equipamentos_os) injeta em
// application/views/os/visualizar.php, logo após a faixa de abas
// (os/partes/abas.php), um link #pm-equipamentos-aba-os apontando para
// equipamentos/os/{id} (tela do módulo, dados pelo Painel) e este
// arquivo. Aqui o link entra na própria faixa de abas ([data-abas-lista],
// componente tabs da base), depois de Serviços — igual às abas
// Produtos/Serviços. Sem JS ou sem a faixa, o link continua visível e
// clicável logo abaixo das abas (degradação honesta). Desativar/
// desinstalar o módulo remove o patch pelo Painel e a aba some.
(function () {
  function mover() {
    var link = document.getElementById('pm-equipamentos-aba-os');
    if (!link) return;
    var lista = document.querySelector('[data-abas-lista]');
    if (!lista) return;
    var filhos = lista.children;
    // Resumo, Produtos, Serviços, [Equipamentos], Anexos...
    if (filhos.length > 3) {
      lista.insertBefore(link, filhos[3]);
    } else {
      lista.appendChild(link);
    }
    var wrap = document.getElementById('pm-equipamentos-aba-wrap');
    if (wrap && !wrap.children.length) wrap.remove();
  }
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', mover);
  } else {
    mover();
  }
})();
