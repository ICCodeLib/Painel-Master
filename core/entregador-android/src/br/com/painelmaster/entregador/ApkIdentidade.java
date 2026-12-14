package br.com.painelmaster.entregador;

import java.io.File;
import java.io.RandomAccessFile;
import java.nio.charset.StandardCharsets;

/**
 * Identidade gravada no próprio APK pelo sistema ao baixar: um par extra no
 * APK Signing Block (ID {@link #ID_PAR}) com JSON UTF-8
 * {"painel_url":"...","base_id":1,"empresa_nome":"...","desenvolvedor":"..."}.
 * Par extra no Signing Block não quebra a assinatura v2/v3 (o Android ignora
 * IDs desconhecidos), então o APK baixado já vem identificado com a loja e o
 * entregador não precisa configurar servidor/loja. APK genérico (sem o par)
 * devolve null e o app mantém a configuração manual como reserva.
 *
 * Só java.* de propósito: dá para compilar/testar fora do Android.
 */
public final class ApkIdentidade {
    /** ID do par no APK Signing Block ("PMLJ" em little-endian). */
    public static final int ID_PAR = 0x504d4c4a;
    private static final byte[] MAGIC = "APK Sig Block 42".getBytes(StandardCharsets.US_ASCII);

    private ApkIdentidade() {}

    /** JSON do par de identidade, ou null se o APK não tiver (genérico). */
    public static String lerJson(File apk) {
        if (apk == null) return null;
        try (RandomAccessFile f = new RandomAccessFile(apk, "r")) {
            long len = f.length();
            if (len < 22 + 32) return null;

            // 1) EOCD do ZIP (últimos 22 bytes + comentário de até 64 KiB)
            long eocd = acharEocd(f, len);
            if (eocd < 0) return null;
            long cdOffset = u32(f, eocd + 16); // início do diretório central
            if (cdOffset < 32 || cdOffset > len) return null;

            // 2) Rodapé do Signing Block logo antes do diretório central:
            //    uint64 tamanho + magic de 16 bytes
            byte[] magic = new byte[16];
            f.seek(cdOffset - 16);
            f.readFully(magic);
            for (int i = 0; i < 16; i++) if (magic[i] != MAGIC[i]) return null;
            long tamanho = u64(f, cdOffset - 24); // tamanho sem os 8 bytes iniciais
            if (tamanho < 24 || tamanho > cdOffset - 8) return null;
            long inicio = cdOffset - (tamanho + 8);
            if (u64(f, inicio) != tamanho) return null; // tamanho repetido no início

            // 3) Pares (uint64 tamanho do par, uint32 ID, valor) até o rodapé
            long pos = inicio + 8;
            long fimPares = cdOffset - 24;
            while (pos + 12 <= fimPares) {
                long parLen = u64(f, pos); // inclui os 4 bytes do ID
                if (parLen < 4 || pos + 8 + parLen > fimPares) return null;
                int id = (int) u32(f, pos + 8);
                if (id == ID_PAR) {
                    int valorLen = (int) (parLen - 4);
                    if (valorLen <= 0 || valorLen > 65536) return null;
                    byte[] valor = new byte[valorLen];
                    f.seek(pos + 12);
                    f.readFully(valor);
                    String json = new String(valor, StandardCharsets.UTF_8).trim();
                    return json.startsWith("{") ? json : null;
                }
                pos += 8 + parLen;
            }
            return null;
        } catch (Exception e) {
            return null; // qualquer problema = APK genérico, configuração manual
        }
    }

    private static long acharEocd(RandomAccessFile f, long len) throws Exception {
        int janela = (int) Math.min(len, 22 + 65536);
        byte[] buf = new byte[janela];
        f.seek(len - janela);
        f.readFully(buf);
        for (int i = janela - 22; i >= 0; i--) {
            if (buf[i] == 0x50 && buf[i + 1] == 0x4b && buf[i + 2] == 0x05 && buf[i + 3] == 0x06) {
                int comentario = (buf[i + 20] & 0xff) | ((buf[i + 21] & 0xff) << 8);
                if (i + 22 + comentario == janela) return len - janela + i;
            }
        }
        return -1;
    }

    private static long u32(RandomAccessFile f, long pos) throws Exception {
        f.seek(pos);
        long v = 0;
        for (int i = 0; i < 4; i++) v |= (long) f.readUnsignedByte() << (8 * i);
        return v;
    }

    private static long u64(RandomAccessFile f, long pos) throws Exception {
        f.seek(pos);
        long v = 0;
        for (int i = 0; i < 8; i++) v |= (long) f.readUnsignedByte() << (8 * i);
        return v;
    }
}
