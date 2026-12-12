package main

import (
	"bytes"
	"encoding/json"
	"net/http"
	"net/http/httptest"
	"os"
	"path/filepath"
	"strings"
	"testing"
)

func TestEtiquetasColunasEPerfil58(t *testing.T) {
	itens := []ItemImpressao{
		{Linhas: []Linha{{Texto: "Produto Açúcar"}}, Codigo: &Codigo{Valor: "123", Texto: "123"}, Quantidade: 3},
	}
	dados, qtd, err := renderizarEtiquetas(perfis["generica_80"],
		SituacaoConfig{Perfil: "generica_80", Colunas: 3}, itens)
	if err != nil || qtd != 3 {
		t.Fatalf("qtd=%d err=%v", qtd, err)
	}
	if !bytes.Contains(dados, []byte("Produto A")) || bytes.Count(dados, []byte("123")) < 3 {
		t.Errorf("colunas sem os itens/código em texto: %q", dados)
	}
	// 58 mm força 1 coluna e imprime barras gráficas.
	dados, _, err = renderizarEtiquetas(perfis["generica_58"],
		SituacaoConfig{Perfil: "generica_58", Colunas: 3}, itens[:1])
	if err != nil || !bytes.Contains(dados, []byte{0x1D, 'k', 73}) {
		t.Errorf("58mm deveria sair 1 coluna com Code 128 gráfico: err=%v", err)
	}
}

func TestDocumentoEanEQR(t *testing.T) {
	dados := renderizarDocumento(perfis["epson_t20x_80"], SituacaoConfig{Perfil: "epson_t20x_80"},
		[]Linha{{Texto: "Loja", Estilo: "titulo"}, {Estilo: "separador"}},
		&Codigo{Valor: "7890000000017", Tipo: "ambos", Formato: "ean13", QR: "PMOS1:os=7", Texto: "7890000000017"})
	if !bytes.Contains(dados, []byte{0x1D, 'k', 67}) || !bytes.Contains(dados, []byte("PMOS1:os=7")) {
		t.Errorf("documento sem EAN-13/QR")
	}
	if !bytes.HasSuffix(dados, []byte{0x1D, 'V', 66, 0}) {
		t.Errorf("Epson deveria cortar ao fim")
	}
}

func TestResolverImpressoraNomeMudou(t *testing.T) {
	lista := []impressoraInfo{{Nome: "Argox OS-214 (cópia 1)"}, {Nome: "EPSON TM-T20X", Padrao: true}}
	nome, ok := resolverImpressora(SituacaoConfig{Impressora: "Argox OS-214", ImpressoraBusca: "Argox"}, lista)
	if !ok || nome != "Argox OS-214 (cópia 1)" {
		t.Errorf("busca por trecho falhou: %q %v", nome, ok)
	}
	if _, ok := resolverImpressora(SituacaoConfig{Impressora: "Sumiu"}, lista); ok {
		t.Errorf("impressora sumida não pode resolver")
	}
	nome, ok = resolverImpressora(SituacaoConfig{}, lista)
	if !ok || nome != "EPSON TM-T20X" {
		t.Errorf("sem configuração deveria cair na padrão: %q", nome)
	}
}

func TestServidorImprimirELogs(t *testing.T) {
	dir := t.TempDir()
	originalImp, originalLista := imprimirRaw, listarImpressorasFn
	defer func() { imprimirRaw, listarImpressorasFn = originalImp, originalLista }()
	var impresso []byte
	imprimirRaw = func(dir, impressora string, dados []byte, titulo string) error {
		if impressora != "Argox 80" {
			t.Errorf("impressora errada: %q", impressora)
		}
		impresso = dados
		return nil
	}
	listarImpressorasFn = func() ([]impressoraInfo, error) {
		return []impressoraInfo{{Nome: "Argox 80", Padrao: true}}, nil
	}
	cfg := configPadrao()
	sit := cfg.Situacoes["produto_preco"]
	sit.Impressora, sit.Perfil, sit.Colunas = "Argox 80", "argox_80", 2
	cfg.Situacoes["produto_preco"] = sit
	if err := salvarConfig(dir, cfg); err != nil {
		t.Fatal(err)
	}
	serv := &servidor{dir: dir, fila: abrirFila(dir)}
	corpo := `{"situacao":"produto_preco","tipo":"etiqueta","origem":"teste","itens":[{"linhas":["Café 500g","R$ 19,90"],"codigo":{"valor":"789","texto":"789"},"quantidade":2}]}`
	rec := httptest.NewRecorder()
	serv.rotas().ServeHTTP(rec, httptest.NewRequest(http.MethodPost, "/api/imprimir", strings.NewReader(corpo)))
	if rec.Code != 200 || len(impresso) == 0 {
		t.Fatalf("imprimir HTTP %d: %s", rec.Code, rec.Body.String())
	}
	pendentes := serv.fila.listar()
	if len(pendentes) != 1 || pendentes[0].Quantidade != 2 || pendentes[0].Status != "ok" {
		t.Fatalf("log pendente incorreto: %+v", pendentes)
	}
	// Confirmar sincronização tira da fila (e persiste).
	if serv.fila.confirmar([]string{pendentes[0].UUID}) != 1 || len(abrirFila(dir).listar()) != 0 {
		t.Errorf("confirmar log não esvaziou a fila persistida")
	}
	// Situação desconhecida e raw desligado são recusados com log de erro.
	rec = httptest.NewRecorder()
	serv.rotas().ServeHTTP(rec, httptest.NewRequest(http.MethodPost, "/api/imprimir",
		strings.NewReader(`{"situacao":"x","tipo":"documento","linhas":["a"]}`)))
	if rec.Code != 422 {
		t.Errorf("situação inválida deveria ser 422, foi %d", rec.Code)
	}
}

func TestLinhaStringEObjeto(t *testing.T) {
	var pedido pedidoImpressao
	err := json.Unmarshal([]byte(`{"linhas":["pura",{"texto":"obj","estilo":"centro"}]}`), &pedido)
	if err != nil || pedido.Linhas[0].Texto != "pura" || pedido.Linhas[1].Estilo != "centro" {
		t.Fatalf("linha string/objeto: %+v err=%v", pedido.Linhas, err)
	}
	if _, err := os.Stat(filepath.Join("dados-exemplo", "exemplo.html")); err != nil {
		t.Errorf("exemplo.html ausente: %v", err)
	}
}
