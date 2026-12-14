package br.com.painelmaster.entregador;

import org.json.JSONArray;
import org.json.JSONObject;
import java.util.ArrayList;
import java.util.List;
import java.util.Locale;

/**
 * Contrato genérico de pagamento vindo do Painel — o APK não conhece
 * empresa nenhuma (PagSeguro, InfinitePay ou outra que a loja conectar
 * no Painel no futuro entra só com o servidor mandando a opção abaixo,
 * sem editar o APK). Nenhum segredo/token de provedor fica no aparelho:
 * o servidor cria a cobrança com a conta da loja e manda só o que o
 * entregador/cliente precisam ver.
 *
 * Opção (em corrida.pagamento.opcoes[], corrida.opcoes_pagamento[],
 * config.provedores_pagamento[] ou objeto único pagamento.provedor):
 * {
 *   "id": "identificador da opção/provedor",
 *   "nome": "Nome p/ mostrar (ex.: Pix da loja, nome da empresa)",
 *   "tipo": "pix" | "link_pagamento" | "cartao" | "boleto" | "dinheiro" | outro,
 *   "status": "aguardando" | "pendente" | "pago" | "confirmado" |
 *             "expirado" | "cancelado" | "indisponivel" | "aguardando_configuracao",
 *   "ativo": true,
 *   "valor_centavos": 12345,
 *   "chave_pix": "...", "pix_tipo": "cpf|celular|email|aleatoria",
 *   "titular": "...", "cidade": "...",
 *   "pix_copia_e_cola": "000201...",        // ou qr_code_texto/payload_pix
 *   "qr_code_imagem": "data:image/png;base64,..." | base64 puro,
 *   "qr_code_url": "https://.../qr.png",
 *   "link_pagamento": "https://...",        // checkout do provedor
 *   "codigo": "código p/ digitar (boleto etc.)",
 *   "instrucoes": "texto curto p/ o cliente/entregador",
 *   "expira_em": "2026-12-13 23:59",
 *   "transacao_id": "id da cobrança no provedor/Painel"
 * }
 * Aliases comuns são aceitos (ver deObjeto). Sem opção vinda do servidor,
 * nada de provedor aparece — o app não promete integração ativa sem a
 * loja ter conta/chave configurada no Painel.
 */
public final class Pagamentos {
    private Pagamentos() {}

    public static class Opcao {
        public String id = "", nome = "", tipo = "", status = "";
        public String chave = "", chaveTipo = "", titular = "", cidade = "";
        public String copiaECola = "", qrImagem = "", qrUrl = "", link = "";
        public String codigo = "", instrucoes = "", expiraEm = "", transacaoId = "";
        public long valorCent = Long.MIN_VALUE;
        public boolean ativo = true;
        /** copia-e-cola montado no aparelho a partir da chave (não veio pronto). */
        public boolean copiaGeradaLocalmente = false;

        public boolean temDados() {
            return !chave.isEmpty() || !copiaECola.isEmpty() || !qrImagem.isEmpty()
                || !qrUrl.isEmpty() || !link.isEmpty() || !codigo.isEmpty();
        }
        public boolean ehPix() { return tipo.contains("pix"); }
        public boolean ehDinheiro() { return tipo.contains("dinheiro") || tipo.contains("especie"); }
        public boolean ehCartao() { return tipo.contains("cart") || tipo.contains("maquin"); }
        /** Forma extra (provedor/link/boleto/outra) além das 3 fixas da tela. */
        public boolean ehExtra() { return !ehPix() && !ehDinheiro() && !ehCartao(); }

        public boolean pago() {
            String s = status;
            return s.contains("pago") || s.contains("confirmado") || s.contains("aprovado")
                || s.contains("recebido") || s.equals("paid") || s.equals("approved");
        }
        public boolean indisponivel() {
            String s = status;
            return !ativo || s.contains("indispon") || s.contains("expirado")
                || s.contains("cancelado") || s.contains("configuracao")
                || s.contains("desativado") || s.contains("inativo");
        }
        public String statusLabel() {
            if (pago()) return "✅ Pagamento confirmado";
            if (status.contains("expirado")) return "⏰ Cobrança expirada — peça uma nova à loja";
            if (status.contains("cancelado")) return "Cobrança cancelada";
            if (status.contains("configuracao") || !ativo)
                return "Aguardando a loja concluir a configuração no Painel";
            if (status.contains("indispon")) return "Indisponível no momento";
            if (!temDados()) return "Aguardando os dados de pagamento do Painel";
            return "⏳ Aguardando pagamento";
        }
        public String tipoLabel() {
            if (ehPix()) return "Pix";
            if (ehCartao()) return "Cartão";
            if (ehDinheiro()) return "Dinheiro";
            if (tipo.contains("link") || tipo.contains("checkout")) return "Link de pagamento";
            if (tipo.contains("boleto")) return "Boleto";
            if (tipo.contains("transfer")) return "Transferência";
            return tipo.isEmpty() ? "Pagamento" : tipo.replace('_', ' ');
        }
        /** Texto p/ o QR: copia-e-cola, senão link, senão código. */
        public String textoQr() {
            if (!copiaECola.isEmpty()) return copiaECola;
            if (!link.isEmpty()) return link;
            return codigo;
        }
    }

    private static String norm(String s) {
        return s == null ? "" : s.trim().toLowerCase(Locale.ROOT).replace(' ', '_');
    }

    /** Lê uma opção de um objeto do servidor (aliases tolerantes). */
    public static Opcao deObjeto(JSONObject o) {
        if (o == null) return null;
        Opcao op = new Opcao();
        op.tipo = norm(Api.first(o, "tipo", "forma", "metodo", "meio", "canal", "kind"));
        op.nome = Api.first(o, "nome", "provedor_nome", "empresa", "titulo", "label",
            "display_name", "provedor");
        op.id = Api.first(o, "id", "provedor_id", "codigo_provedor", "slug", "identificador");
        if (op.id.isEmpty()) op.id = norm(op.nome).isEmpty() ? op.tipo : norm(op.nome);
        if (op.nome.isEmpty()) op.nome = op.tipoLabel();
        op.status = norm(Api.first(o, "status", "situacao", "estado", "pagamento_status"));
        if (o.has("ativo")) op.ativo = o.optBoolean("ativo", true);
        if (o.has("habilitado")) op.ativo = o.optBoolean("habilitado", true);
        if (o.has("enabled")) op.ativo = o.optBoolean("enabled", true);
        if (o.optBoolean("pago", false) || o.optBoolean("confirmado", false)) op.status = "pago";
        op.chave = Api.first(o, "pix_chave", "chave_pix");
        if (op.chave.isEmpty() && op.ehPix()) op.chave = Api.first(o, "chave");
        op.chaveTipo = Api.first(o, "pix_tipo", "tipo_chave", "chave_tipo");
        op.titular = Api.first(o, "pix_titular", "titular", "recebedor", "nome_recebedor");
        op.cidade = Api.first(o, "pix_cidade", "cidade", "cidade_recebedor");
        op.copiaECola = Api.first(o, "pix_copia_e_cola", "copia_e_cola", "copia_cola",
            "qr_code_texto", "qr_texto", "payload_pix", "br_code", "emv");
        op.qrImagem = Api.first(o, "qr_code_imagem", "qr_imagem", "imagem_qr",
            "qr_code_base64", "qr_base64");
        op.qrUrl = Api.first(o, "qr_code_url", "qr_url", "imagem_url");
        op.link = Api.first(o, "link_pagamento", "checkout_url", "url_pagamento", "link");
        if (op.link.isEmpty()) {
            String u = Api.first(o, "url");
            if (u.startsWith("http")) op.link = u;
        }
        op.codigo = Api.first(o, "codigo_pagamento", "linha_digitavel", "codigo_barras", "codigo");
        // "codigo" sozinho pode ser o id da opção; não mostrar como código de pagamento
        if (op.codigo.equals(op.id) && !op.ehPix()) op.codigo = "";
        op.instrucoes = Api.first(o, "instrucoes", "instrucao", "descricao", "mensagem", "observacao");
        op.expiraEm = Api.first(o, "expira_em", "validade", "vencimento", "expiracao");
        op.transacaoId = Api.first(o, "transacao_id", "pagamento_id", "charge_id",
            "id_transacao", "referencia", "txid");
        op.valorCent = Api.centavos(o, "valor_centavos", "valor", "total");
        if (op.valorCent == Long.MIN_VALUE)
            op.valorCent = Api.centavos(o, "total_centavos", "total_cobrar");
        return op;
    }

    private static final String[] CHAVES_LISTA = {
        "opcoes_pagamento", "provedores_pagamento", "provedores", "opcoes",
        "formas_pagamento", "meios_pagamento", "pagamentos_externos", "gateways"
    };

    private static void coletar(List<Opcao> out, JSONObject fonte) {
        if (fonte == null) return;
        for (String chave : CHAVES_LISTA) {
            JSONArray arr = fonte.optJSONArray(chave);
            if (arr == null) continue;
            for (int i = 0; i < arr.length(); i++) {
                Opcao op = deObjeto(arr.optJSONObject(i));
                if (op != null) adicionar(out, op);
            }
        }
        JSONObject unico = Api.obj(fonte, "provedor", "gateway", "pagamento_externo");
        if (unico != null) {
            Opcao op = deObjeto(unico);
            if (op != null) adicionar(out, op);
        }
    }

    private static void adicionar(List<Opcao> out, Opcao op) {
        for (int i = 0; i < out.size(); i++) {
            Opcao e = out.get(i);
            if (e.id.equals(op.id) && e.tipo.equals(op.tipo)) {
                // a mais completa ganha (ex.: opção da corrida sobre a da config)
                if (op.temDados() && !e.temDados()) out.set(i, op);
                else if (op.pago() && !e.pago()) out.set(i, op);
                return;
            }
        }
        out.add(op);
    }

    /**
     * Opções p/ cobrar o cliente nesta corrida: lista da corrida/pagamento,
     * provedores da config (só os que trazem dados ou status) e o Pix
     * sintetizado dos campos soltos (chave/copia-e-cola na corrida/config).
     */
    public static List<Opcao> daCorrida(JSONObject corrida, JSONObject config) {
        List<Opcao> out = new ArrayList<>();
        if (corrida != null) {
            coletar(out, Api.obj(corrida, "pagamento", "cobranca"));
            coletar(out, corrida);
        }
        coletar(out, config);
        // Pix dos campos soltos, se nenhuma opção Pix veio na lista
        Opcao pix = null;
        for (Opcao op : out) if (op.ehPix()) { pix = op; break; }
        if (pix == null) {
            pix = pixSolto(corrida, config);
            if (pix != null) out.add(0, pix);
        } else {
            // completa a opção Pix da lista com campos soltos que faltarem
            Opcao solto = pixSolto(corrida, config);
            if (solto != null) completar(pix, solto);
        }
        return out;
    }

    /** Provedores configurados na loja (config), p/ listar no Perfil. */
    public static List<Opcao> daConfig(JSONObject config) {
        List<Opcao> out = new ArrayList<>();
        coletar(out, config);
        return out;
    }

    /** Opções dentro de outro objeto (vale/repasse): pagamento/provedor/lista. */
    public static List<Opcao> deFonte(JSONObject fonte) {
        List<Opcao> out = new ArrayList<>();
        if (fonte == null) return out;
        coletar(out, Api.obj(fonte, "pagamento", "cobranca"));
        coletar(out, fonte);
        return out;
    }

    private static void completar(Opcao destino, Opcao fonte) {
        if (destino.chave.isEmpty()) destino.chave = fonte.chave;
        if (destino.chaveTipo.isEmpty()) destino.chaveTipo = fonte.chaveTipo;
        if (destino.titular.isEmpty()) destino.titular = fonte.titular;
        if (destino.cidade.isEmpty()) destino.cidade = fonte.cidade;
        if (destino.copiaECola.isEmpty()) destino.copiaECola = fonte.copiaECola;
        if (destino.qrImagem.isEmpty()) destino.qrImagem = fonte.qrImagem;
        if (destino.qrUrl.isEmpty()) destino.qrUrl = fonte.qrUrl;
        if (destino.link.isEmpty()) destino.link = fonte.link;
        if (destino.status.isEmpty()) destino.status = fonte.status;
        if (destino.valorCent == Long.MIN_VALUE) destino.valorCent = fonte.valorCent;
    }

    /** Pix montado dos campos soltos da corrida/pagamento/config (loja). */
    private static Opcao pixSolto(JSONObject corrida, JSONObject config) {
        JSONObject[] fontes = new JSONObject[4];
        fontes[0] = corrida != null ? Api.obj(corrida, "pagamento", "cobranca") : null;
        fontes[1] = corrida;
        fontes[2] = config != null ? Api.obj(config, "pix", "pix_loja", "recebimento_pix") : null;
        fontes[3] = config;
        Opcao op = new Opcao();
        op.id = "pix"; op.tipo = "pix"; op.nome = "Pix";
        for (JSONObject f : fontes) {
            if (f == null) continue;
            if (op.chave.isEmpty()) op.chave = Api.first(f, "pix_chave", "chave_pix",
                "pix_chave_loja", "chave_pix_loja");
            if (op.copiaECola.isEmpty()) op.copiaECola = Api.first(f, "pix_copia_e_cola",
                "copia_e_cola", "pix_codigo", "qr_code_texto", "payload_pix");
            if (op.qrImagem.isEmpty()) op.qrImagem = Api.first(f, "pix_qr_imagem",
                "qr_code_imagem", "qr_imagem", "qr_code_base64");
            if (op.qrUrl.isEmpty()) op.qrUrl = Api.first(f, "pix_qr_url", "qr_code_url", "qr_url");
            if (op.titular.isEmpty()) op.titular = Api.first(f, "pix_titular", "titular_pix",
                "recebedor", "nome_recebedor");
            if (op.cidade.isEmpty()) op.cidade = Api.first(f, "pix_cidade", "cidade");
            if (op.chaveTipo.isEmpty()) op.chaveTipo = Api.first(f, "pix_tipo", "tipo_chave");
            if (op.status.isEmpty()) {
                String s = norm(Api.first(f, "pagamento_status", "pix_status"));
                if (!s.isEmpty()) op.status = s;
            }
        }
        return op.temDados() ? op : null;
    }

    /**
     * Se veio a chave mas não o copia-e-cola, monta o BR Code no aparelho
     * (valor da cobrança quando informado). Sem titular/cidade, não monta.
     */
    public static void completarPix(Opcao op, long valorCent, String cidadePadrao) {
        if (op == null || !op.ehPix() || !op.copiaECola.isEmpty() || op.chave.isEmpty()) return;
        String cidade = op.cidade.isEmpty() ? cidadePadrao : op.cidade;
        long valor = op.valorCent != Long.MIN_VALUE ? op.valorCent : valorCent;
        String payload = PixBrCode.payload(op.chave, op.titular, cidade, valor, op.transacaoId);
        if (!payload.isEmpty()) {
            op.copiaECola = payload;
            op.copiaGeradaLocalmente = true;
        }
    }

    /** Alguma opção da corrida já consta paga no servidor? */
    public static boolean algumaPaga(JSONObject corrida, JSONObject config) {
        for (Opcao op : daCorrida(corrida, config)) if (op.pago()) return true;
        return false;
    }

    /** Só abre link https (checkout do provedor); http/outro esquema não abre. */
    public static boolean linkSeguro(String link) {
        return link != null && link.trim().toLowerCase(Locale.ROOT).startsWith("https://");
    }
}
