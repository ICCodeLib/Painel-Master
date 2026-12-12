package main

// Renderização ESC/POS (etiqueta e documento) dos perfis de
// impressora. Sem biblioteca externa: comandos básicos que Argox
// (modo ESC/POS), genéricas 58/80 mm e Epson TM-T20X aceitam.
//
// Limites honestos:
//   - Argox só-PPLA/EPL (sem emulação ESC/POS no driver) não imprime
//     este fluxo: o botão de teste mostra isso no terminal real.
//   - Em 2/3 colunas (etiquetas lado a lado no rolo 80 mm) o código
//     sai em texto: o comando de barras ESC/POS ocupa a linha toda e
//     não posiciona lado a lado sem rasterizar imagem. Em 1 coluna
//     barras (EAN-13/8, UPC-A, Code 128) e QR saem gráficos.

import (
	"fmt"
	"strings"
)

// Perfil de impressora conhecida.
type Perfil struct {
	Chave        string `json:"chave"`
	Rotulo       string `json:"rotulo"`
	LarguraMM    int    `json:"largura_mm"`
	ColunasChars int    `json:"colunas_chars"` // fonte A
	Cortar       bool   `json:"cortar"`
	AlturaBarras int    `json:"-"` // pontos (GS h)
	ModuloBarras int    `json:"-"` // largura do módulo (GS w)
}

var perfis = map[string]Perfil{
	"argox_80":      {Chave: "argox_80", Rotulo: "Argox 80 mm (ESC/POS)", LarguraMM: 80, ColunasChars: 48, Cortar: false, AlturaBarras: 64, ModuloBarras: 2},
	"generica_58":   {Chave: "generica_58", Rotulo: "Genérica 58 mm", LarguraMM: 58, ColunasChars: 32, Cortar: true, AlturaBarras: 56, ModuloBarras: 2},
	"generica_80":   {Chave: "generica_80", Rotulo: "Genérica 80 mm", LarguraMM: 80, ColunasChars: 48, Cortar: true, AlturaBarras: 64, ModuloBarras: 3},
	"epson_t20x_80": {Chave: "epson_t20x_80", Rotulo: "Epson TM-T20X 80 mm", LarguraMM: 80, ColunasChars: 48, Cortar: true, AlturaBarras: 72, ModuloBarras: 3},
	"etiqueta_rolo": {Chave: "etiqueta_rolo", Rotulo: "Etiqueta em rolo (outra)", LarguraMM: 60, ColunasChars: 36, Cortar: false, AlturaBarras: 56, ModuloBarras: 2},
	// A4: só texto RAW p/ impressora que aceite; documento A4 de
	// verdade continua pela página de impressão do navegador.
	"a4": {Chave: "a4", Rotulo: "Folha A4 (texto)", LarguraMM: 210, ColunasChars: 80, Cortar: false, AlturaBarras: 64, ModuloBarras: 3},
}

func perfilPorChave(chave string) Perfil {
	if p, ok := perfis[chave]; ok {
		return p
	}
	return perfis["generica_80"]
}

// Linha de documento/etiqueta. Aceita string pura no JSON (ver
// UnmarshalJSON em tipos.go) ou objeto com estilo.
type Linha struct {
	Texto   string `json:"texto"`
	Estilo  string `json:"estilo,omitempty"` // normal|titulo|negrito|centro|direita|grande|separador
	Negrito bool   `json:"negrito,omitempty"`
}

type Codigo struct {
	Valor   string `json:"valor"`
	Tipo    string `json:"tipo,omitempty"`    // barras|qr|ambos|nenhum
	Formato string `json:"formato,omitempty"` // ean13|ean8|upca|code128
	Texto   string `json:"texto,omitempty"`   // texto sob o código
	QR      string `json:"qr,omitempty"`      // conteúdo do QR (≠ valor das barras)
}

type ItemImpressao struct {
	Linhas     []Linha `json:"linhas,omitempty"`
	Codigo     *Codigo `json:"codigo,omitempty"`
	Quantidade int     `json:"quantidade,omitempty"`
}

// CP850: acentos do português p/ o codepage das térmicas (ESC t 2).
var cp850 = map[rune]byte{
	'á': 0xA0, 'à': 0x85, 'â': 0x83, 'ã': 0xC6, 'ä': 0x84,
	'Á': 0xB5, 'À': 0xB7, 'Â': 0xB6, 'Ã': 0xC7, 'Ä': 0x8E,
	'é': 0x82, 'è': 0x8A, 'ê': 0x88, 'ë': 0x89,
	'É': 0x90, 'È': 0xD4, 'Ê': 0xD2, 'Ë': 0xD3,
	'í': 0xA1, 'ì': 0x8D, 'î': 0x8C, 'ï': 0x8B,
	'Í': 0xD6, 'Ì': 0xDE, 'Î': 0xD7, 'Ï': 0xD8,
	'ó': 0xA2, 'ò': 0x95, 'ô': 0x93, 'õ': 0xE4, 'ö': 0x94,
	'Ó': 0xE0, 'Ò': 0xE3, 'Ô': 0xE2, 'Õ': 0xE5, 'Ö': 0x99,
	'ú': 0xA3, 'ù': 0x97, 'û': 0x96, 'ü': 0x81,
	'Ú': 0xE9, 'Ù': 0xEB, 'Û': 0xEA, 'Ü': 0x9A,
	'ç': 0x87, 'Ç': 0x80, 'ñ': 0xA4, 'Ñ': 0xA5,
	'º': 0xA7, 'ª': 0xA6, '°': 0xF8, '·': 0xFA, '×': 0x9E,
}

func textoCP850(s string) []byte {
	var b []byte
	for _, r := range s {
		if r < 0x80 {
			b = append(b, byte(r))
		} else if v, ok := cp850[r]; ok {
			b = append(b, v)
		} else {
			b = append(b, '?')
		}
	}
	return b
}

func truncar(s string, max int) string {
	r := []rune(s)
	if len(r) > max {
		return string(r[:max])
	}
	return s
}

func preencher(s string, largura int) string {
	s = truncar(s, largura)
	return s + strings.Repeat(" ", largura-len([]rune(s)))
}

// quebrar quebra texto longo em linhas de até largura runas (por palavra).
func quebrar(s string, largura int) []string {
	if largura < 4 {
		largura = 4
	}
	var linhas []string
	for _, parte := range strings.Split(s, "\n") {
		atual := ""
		for _, palavra := range strings.Fields(parte) {
			for len([]rune(palavra)) > largura {
				if atual != "" {
					linhas = append(linhas, atual)
					atual = ""
				}
				linhas = append(linhas, truncar(palavra, largura))
				palavra = string([]rune(palavra)[largura:])
			}
			if atual == "" {
				atual = palavra
			} else if len([]rune(atual))+1+len([]rune(palavra)) <= largura {
				atual += " " + palavra
			} else {
				linhas = append(linhas, atual)
				atual = palavra
			}
		}
		linhas = append(linhas, atual)
	}
	return linhas
}

type renderizador struct {
	b      []byte
	perfil Perfil
	cfg    SituacaoConfig
}

func (r *renderizador) cmd(bytes ...byte) { r.b = append(r.b, bytes...) }
func (r *renderizador) texto(s string)    { r.b = append(r.b, textoCP850(s)...) }

func (r *renderizador) inicio() {
	r.cmd(0x1B, '@')    // inicializa
	r.cmd(0x1B, 't', 2) // codepage CP850
	r.cmd(0x1B, 'M', 0) // fonte A
	if r.cfg.MargemTopoMM > 0 {
		r.avancoMM(r.cfg.MargemTopoMM)
	}
}

// avancoMM avança o papel (ESC J, em pontos: ~8 pontos/mm).
func (r *renderizador) avancoMM(mm float64) {
	pontos := int(mm * 8)
	for pontos > 0 {
		n := pontos
		if n > 255 {
			n = 255
		}
		r.cmd(0x1B, 'J', byte(n))
		pontos -= n
	}
}

// margemEsquerda posiciona a próxima linha (ESC $ absoluto, pontos).
func (r *renderizador) margemEsquerda() {
	if r.cfg.MargemEsquerdaMM <= 0 {
		return
	}
	pontos := int(r.cfg.MargemEsquerdaMM * 8)
	r.cmd(0x1B, '$', byte(pontos&0xFF), byte((pontos>>8)&0xFF))
}

func (r *renderizador) linha(l Linha, largura int) {
	estilo := l.Estilo
	if estilo == "separador" {
		r.margemEsquerda()
		r.texto(strings.Repeat("-", largura) + "\n")
		return
	}
	negrito := l.Negrito || estilo == "negrito" || estilo == "titulo"
	grande := estilo == "grande" || estilo == "titulo"
	alinhamento := byte(0)
	if estilo == "centro" || estilo == "titulo" {
		alinhamento = 1
	} else if estilo == "direita" {
		alinhamento = 2
	}
	r.cmd(0x1B, 'a', alinhamento)
	if negrito {
		r.cmd(0x1B, 'E', 1)
	}
	if grande {
		r.cmd(0x1D, '!', 0x11) // largura+altura dobradas
	}
	larguraEfetiva := largura
	if grande {
		larguraEfetiva = largura / 2
	}
	for _, parte := range quebrar(l.Texto, larguraEfetiva) {
		r.margemEsquerda()
		r.texto(parte + "\n")
	}
	if grande {
		r.cmd(0x1D, '!', 0)
	}
	if negrito {
		r.cmd(0x1B, 'E', 0)
	}
	r.cmd(0x1B, 'a', 0)
}

// barras imprime o código gráfico (1 coluna). Formatos GS k (função B).
func (r *renderizador) barras(c *Codigo) {
	valor := strings.TrimSpace(c.Valor)
	if valor == "" {
		return
	}
	formato := c.Formato
	tipoGS := byte(73) // Code 128
	switch formato {
	case "ean13":
		tipoGS = 67
	case "ean8":
		tipoGS = 68
	case "upca":
		tipoGS = 65
	}
	// Code 128 precisa do seletor de conjunto {B.
	dados := valor
	if tipoGS == 73 && !strings.HasPrefix(dados, "{") {
		dados = "{B" + dados
	}
	r.cmd(0x1B, 'a', 1)
	r.cmd(0x1D, 'H', 0) // HRI desligado: texto vai como linha própria
	r.cmd(0x1D, 'h', byte(r.perfil.AlturaBarras))
	r.cmd(0x1D, 'w', byte(r.perfil.ModuloBarras))
	r.cmd(0x1D, 'k', tipoGS, byte(len(dados)))
	r.texto(dados)
	r.texto("\n")
	if c.Texto != "" {
		r.texto(truncar(c.Texto, r.perfil.ColunasChars) + "\n")
	}
	r.cmd(0x1B, 'a', 0)
}

// qr imprime QR gráfico (GS ( k, modelo 2, correção M).
func (r *renderizador) qr(conteudo string) {
	if conteudo == "" {
		return
	}
	r.cmd(0x1B, 'a', 1)
	r.cmd(0x1D, '(', 'k', 4, 0, 49, 65, 50, 0) // modelo 2
	r.cmd(0x1D, '(', 'k', 3, 0, 49, 67, 6)     // tamanho do módulo
	r.cmd(0x1D, '(', 'k', 3, 0, 49, 69, 49)    // correção M
	dados := []byte(conteudo)
	n := len(dados) + 3
	r.cmd(0x1D, '(', 'k', byte(n&0xFF), byte((n>>8)&0xFF), 49, 80, 48)
	r.b = append(r.b, dados...)
	r.cmd(0x1D, '(', 'k', 3, 0, 49, 81, 48) // imprime
	r.texto("\n")
	r.cmd(0x1B, 'a', 0)
}

func (r *renderizador) codigo(c *Codigo) {
	if c == nil {
		return
	}
	tipo := c.Tipo
	if tipo == "" {
		tipo = "barras"
	}
	if tipo == "barras" || tipo == "ambos" {
		r.barras(c)
	}
	if tipo == "qr" || tipo == "ambos" {
		conteudo := c.QR
		if conteudo == "" {
			conteudo = c.Valor
		}
		r.qr(conteudo)
		if tipo == "qr" && c.Texto != "" {
			r.cmd(0x1B, 'a', 1)
			r.texto(truncar(c.Texto, r.perfil.ColunasChars) + "\n")
			r.cmd(0x1B, 'a', 0)
		}
	}
}

func (r *renderizador) fim() {
	if r.cfg.AvancoMM > 0 {
		r.avancoMM(r.cfg.AvancoMM)
	} else {
		r.texto("\n\n")
	}
	cortar := r.perfil.Cortar
	if r.cfg.Cortar != nil {
		cortar = *r.cfg.Cortar
	}
	if cortar {
		r.cmd(0x1D, 'V', 66, 0) // corte parcial com avanço
	}
}

// renderizarDocumento: linhas + código opcional, 1 coluna.
func renderizarDocumento(perfil Perfil, cfg SituacaoConfig, linhas []Linha, codigo *Codigo) []byte {
	r := &renderizador{perfil: perfil, cfg: cfg}
	r.inicio()
	for _, l := range linhas {
		r.linha(l, perfil.ColunasChars)
	}
	r.codigo(codigo)
	r.fim()
	return r.b
}

// renderizarEtiquetas: itens expandidos por quantidade, agrupados em
// cfg.Colunas (1, 2 ou 3; 2/3 só faz sentido no rolo 80 mm) lado a
// lado, com espaçamento e margens de posicionamento da situação.
func renderizarEtiquetas(perfil Perfil, cfg SituacaoConfig, itens []ItemImpressao) ([]byte, int, error) {
	var expandidos []ItemImpressao
	for _, item := range itens {
		qtd := item.Quantidade
		if qtd < 1 {
			qtd = 1
		}
		if qtd > 500 {
			return nil, 0, fmt.Errorf("quantidade por item acima de 500")
		}
		for i := 0; i < qtd; i++ {
			expandidos = append(expandidos, item)
		}
	}
	if len(expandidos) == 0 {
		return nil, 0, fmt.Errorf("nenhuma etiqueta no trabalho")
	}
	if len(expandidos) > 500 {
		return nil, 0, fmt.Errorf("lote acima de 500 etiquetas")
	}
	colunas := cfg.Colunas
	if colunas < 1 {
		colunas = 1
	}
	if colunas > 3 {
		colunas = 3
	}
	if perfil.LarguraMM < 80 {
		colunas = 1 // 58 mm: uma por linha
	}
	r := &renderizador{perfil: perfil, cfg: cfg}
	r.inicio()
	if colunas == 1 {
		for _, item := range expandidos {
			for _, l := range item.Linhas {
				r.linha(l, perfil.ColunasChars)
			}
			r.codigo(item.Codigo)
			if cfg.AlturaEtiquetaMM > 0 {
				r.avancoMM(cfg.AlturaEtiquetaMM / 4)
			} else {
				r.texto("\n")
			}
		}
	} else {
		espaco := cfg.EspacamentoColunas
		if espaco < 1 {
			espaco = 2
		}
		larguraColuna := (perfil.ColunasChars - espaco*(colunas-1)) / colunas
		if larguraColuna < 8 {
			return nil, 0, fmt.Errorf("colunas estreitas demais para o perfil %s", perfil.Rotulo)
		}
		for inicio := 0; inicio < len(expandidos); inicio += colunas {
			grupo := expandidos[inicio:min(inicio+colunas, len(expandidos))]
			// Linhas de texto de cada etiqueta da fileira, já quebradas.
			fileiras := make([][]string, len(grupo))
			maxLinhas := 0
			for i, item := range grupo {
				for _, l := range item.Linhas {
					fileiras[i] = append(fileiras[i], quebrar(l.Texto, larguraColuna)...)
				}
				if item.Codigo != nil && item.Codigo.Tipo != "nenhum" {
					textoCodigo := item.Codigo.Texto
					if textoCodigo == "" {
						textoCodigo = item.Codigo.Valor
					}
					if textoCodigo != "" {
						fileiras[i] = append(fileiras[i], quebrar(textoCodigo, larguraColuna)...)
					}
				}
				if len(fileiras[i]) > maxLinhas {
					maxLinhas = len(fileiras[i])
				}
			}
			for n := 0; n < maxLinhas; n++ {
				r.margemEsquerda()
				partes := make([]string, colunas)
				for i := 0; i < colunas; i++ {
					texto := ""
					if i < len(fileiras) && n < len(fileiras[i]) {
						texto = fileiras[i][n]
					}
					partes[i] = preencher(texto, larguraColuna)
				}
				r.texto(strings.TrimRight(strings.Join(partes, strings.Repeat(" ", espaco)), " ") + "\n")
			}
			r.texto("\n")
		}
	}
	r.fim()
	return r.b, len(expandidos), nil
}
