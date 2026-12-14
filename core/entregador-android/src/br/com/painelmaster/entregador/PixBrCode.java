package br.com.painelmaster.entregador;

import java.text.Normalizer;
import java.util.Locale;

/**
 * Monta o Pix copia-e-cola (BR Code / EMV) a partir da chave, quando o
 * Painel manda a chave mas ainda não manda o código pronto. Só gera com
 * chave + titular + cidade informados — sem esses dados devolve "" e a
 * tela mostra só a chave p/ copiar (não inventa recebedor).
 * Nenhuma chave secreta aqui: é o código público de recebimento.
 */
public final class PixBrCode {
    private PixBrCode() {}

    /**
     * @param valorCentavos valor em centavos, ou <= 0 p/ código sem valor
     *                      (quem paga digita o valor no banco)
     * @return payload copia-e-cola com CRC16, ou "" se faltar dado
     */
    public static String payload(String chave, String titular, String cidade,
                                 long valorCentavos, String txid) {
        String k = chave == null ? "" : chave.trim();
        String nome = normalizar(titular, 25);
        String cid = normalizar(cidade, 15);
        if (k.isEmpty() || k.length() > 77 || nome.isEmpty() || cid.isEmpty()) return "";

        String conta = campo("00", "BR.GOV.BCB.PIX") + campo("01", k);
        StringBuilder sb = new StringBuilder();
        sb.append(campo("00", "01"));
        sb.append(campo("26", conta));
        sb.append(campo("52", "0000"));
        sb.append(campo("53", "986"));
        if (valorCentavos > 0)
            sb.append(campo("54", String.format(Locale.US, "%d.%02d",
                valorCentavos / 100, valorCentavos % 100)));
        sb.append(campo("58", "BR"));
        sb.append(campo("59", nome));
        sb.append(campo("60", cid));
        sb.append(campo("62", campo("05", txidLimpo(txid))));
        sb.append("6304");
        sb.append(String.format(Locale.US, "%04X", crc16(sb.toString())));
        return sb.toString();
    }

    private static String campo(String id, String valor) {
        return id + String.format(Locale.US, "%02d", valor.length()) + valor;
    }

    private static String txidLimpo(String txid) {
        if (txid == null) return "***";
        String t = txid.replaceAll("[^A-Za-z0-9]", "");
        if (t.isEmpty()) return "***";
        return t.length() > 25 ? t.substring(0, 25) : t;
    }

    /** Maiúsculas sem acento, só letras/números/espaço (padrão do BR Code). */
    static String normalizar(String s, int max) {
        if (s == null) return "";
        String n = Normalizer.normalize(s, Normalizer.Form.NFD)
            .replaceAll("\\p{M}+", "")
            .toUpperCase(Locale.ROOT)
            .replaceAll("[^A-Z0-9 ]", " ")
            .replaceAll(" +", " ").trim();
        return n.length() > max ? n.substring(0, max).trim() : n;
    }

    /** CRC16-CCITT (0xFFFF), o do BR Code. */
    static int crc16(String s) {
        int crc = 0xFFFF;
        for (int i = 0; i < s.length(); i++) {
            crc ^= (s.charAt(i) & 0xFF) << 8;
            for (int j = 0; j < 8; j++)
                crc = (crc & 0x8000) != 0 ? ((crc << 1) ^ 0x1021) & 0xFFFF : (crc << 1) & 0xFFFF;
        }
        return crc;
    }
}
