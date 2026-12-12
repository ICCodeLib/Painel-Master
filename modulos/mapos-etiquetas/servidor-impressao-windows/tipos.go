package main

import "encoding/json"

// Linha aceita string pura ("Produto X") ou objeto
// {"texto":"...","estilo":"titulo"} no payload do navegador.
func (l *Linha) UnmarshalJSON(dados []byte) error {
	var texto string
	if err := json.Unmarshal(dados, &texto); err == nil {
		l.Texto = texto
		return nil
	}
	type linhaAlias Linha
	var alias linhaAlias
	if err := json.Unmarshal(dados, &alias); err != nil {
		return err
	}
	*l = Linha(alias)
	return nil
}

type impressoraInfo struct {
	Nome    string `json:"nome"`
	Padrao  bool   `json:"padrao"`
	Offline bool   `json:"offline,omitempty"`
}
