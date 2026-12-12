package main

// Senha local das configurações: guardada só como hash
// PBKDF2-HMAC-SHA256 com salt aleatório (implementado aqui, sem
// dependência externa). A senha em si nunca é gravada nem logada.

import (
	"crypto/hmac"
	"crypto/rand"
	"crypto/sha256"
	"crypto/subtle"
	"encoding/base64"
	"encoding/binary"
	"fmt"
	"hash"
)

const iteracoesSenha = 210000

// pbkdf2 é o PBKDF2 clássico (RFC 2898) com HMAC-SHA256.
func pbkdf2(senha, salt []byte, iteracoes, tamanho int, h func() hash.Hash) []byte {
	prf := hmac.New(h, senha)
	hashLen := prf.Size()
	blocos := (tamanho + hashLen - 1) / hashLen
	var dk []byte
	var buf [4]byte
	for bloco := 1; bloco <= blocos; bloco++ {
		prf.Reset()
		prf.Write(salt)
		binary.BigEndian.PutUint32(buf[:], uint32(bloco))
		prf.Write(buf[:4])
		u := prf.Sum(nil)
		t := make([]byte, len(u))
		copy(t, u)
		for i := 1; i < iteracoes; i++ {
			prf.Reset()
			prf.Write(u)
			u = prf.Sum(nil)
			for x := range t {
				t[x] ^= u[x]
			}
		}
		dk = append(dk, t...)
	}
	return dk[:tamanho]
}

// definirSenha gera salt novo e devolve (salt, hash) em base64.
func definirSenha(senha string) (saltB64, hashB64 string, err error) {
	if len([]rune(senha)) < 4 {
		return "", "", fmt.Errorf("a senha precisa ter pelo menos 4 caracteres")
	}
	salt := make([]byte, 16)
	if _, err := rand.Read(salt); err != nil {
		return "", "", err
	}
	hash := pbkdf2([]byte(senha), salt, iteracoesSenha, 32, sha256.New)
	return base64.StdEncoding.EncodeToString(salt),
		base64.StdEncoding.EncodeToString(hash), nil
}

// conferirSenha compara em tempo constante.
func conferirSenha(senha, saltB64, hashB64 string, iteracoes int) bool {
	salt, err1 := base64.StdEncoding.DecodeString(saltB64)
	esperado, err2 := base64.StdEncoding.DecodeString(hashB64)
	if err1 != nil || err2 != nil || len(esperado) == 0 {
		return false
	}
	if iteracoes <= 0 {
		iteracoes = iteracoesSenha
	}
	calculado := pbkdf2([]byte(senha), salt, iteracoes, len(esperado), sha256.New)
	return subtle.ConstantTimeCompare(calculado, esperado) == 1
}

// tokenAleatorio gera segredo hex p/ sessão/chave local.
func tokenAleatorio(bytes int) string {
	b := make([]byte, bytes)
	if _, err := rand.Read(b); err != nil {
		return ""
	}
	return fmt.Sprintf("%x", b)
}
