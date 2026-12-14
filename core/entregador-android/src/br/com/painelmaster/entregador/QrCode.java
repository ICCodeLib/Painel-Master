package br.com.painelmaster.entregador;

import java.nio.charset.StandardCharsets;
import java.util.ArrayList;
import java.util.List;

/**
 * Gerador de QR Code no aparelho (modo byte, correção de erro M,
 * versões 1–13 = até 331 bytes; cobre o Pix copia-e-cola comum).
 * Sem biblioteca externa e sem rede: o QR é desenhado a partir do texto
 * que o Painel enviou (copia-e-cola / link / código do provedor).
 * Texto maior que a capacidade devolve null — a tela mostra o
 * copia-e-cola e/ou a imagem de QR vinda do servidor, sem inventar nada.
 */
public final class QrCode {
    private QrCode() {}

    // Nível M, versões 1..13 (índice 0 = versão 1)
    private static final int[] EC_POR_BLOCO = {10, 16, 26, 18, 24, 16, 18, 22, 22, 26, 30, 22, 22};
    private static final int[] NUM_BLOCOS =   { 1,  1,  1,  2,  2,  4,  4,  4,  5,  5,  5,  8,  9};
    private static final int[][] CENTROS_ALINHAMENTO = {
        {}, {6, 18}, {6, 22}, {6, 26}, {6, 30}, {6, 34}, {6, 22, 38},
        {6, 24, 42}, {6, 26, 46}, {6, 28, 50}, {6, 30, 54}, {6, 32, 58}, {6, 34, 62}
    };

    /** Matriz de módulos (true = preto), sem a margem branca. Null se não couber. */
    public static boolean[][] encode(String texto) {
        if (texto == null || texto.isEmpty()) return null;
        byte[] dados = texto.getBytes(StandardCharsets.UTF_8);
        for (int versao = 1; versao <= 13; versao++) {
            int capacidadeBits = numDataCodewords(versao) * 8;
            int bitsUsados = 4 + (versao <= 9 ? 8 : 16) + dados.length * 8;
            if (bitsUsados <= capacidadeBits) return encodeVersao(dados, versao);
        }
        return null;
    }

    static int numRawDataModules(int versao) {
        int result = (16 * versao + 128) * versao + 64;
        if (versao >= 2) {
            int numAlign = versao / 7 + 2;
            result -= (25 * numAlign - 10) * numAlign - 55;
            if (versao >= 7) result -= 36;
        }
        return result;
    }

    static int numDataCodewords(int versao) {
        return numRawDataModules(versao) / 8
            - EC_POR_BLOCO[versao - 1] * NUM_BLOCOS[versao - 1];
    }

    private static boolean[][] encodeVersao(byte[] dados, int versao) {
        // ---- bits de dados: modo byte + tamanho + bytes + terminador + padding
        List<Boolean> bits = new ArrayList<>();
        appendBits(bits, 0x4, 4);
        appendBits(bits, dados.length, versao <= 9 ? 8 : 16);
        for (byte b : dados) appendBits(bits, b & 0xFF, 8);
        int capacidade = numDataCodewords(versao) * 8;
        appendBits(bits, 0, Math.min(4, capacidade - bits.size()));
        appendBits(bits, 0, (8 - bits.size() % 8) % 8);
        for (int pad = 0xEC; bits.size() < capacidade; pad ^= 0xEC ^ 0x11)
            appendBits(bits, pad, 8);
        byte[] dataCw = new byte[bits.size() / 8];
        for (int i = 0; i < bits.size(); i++)
            if (bits.get(i)) dataCw[i / 8] |= (byte) (1 << (7 - i % 8));

        // ---- blocos + Reed-Solomon + intercalação
        int numBlocos = NUM_BLOCOS[versao - 1];
        int ecPorBloco = EC_POR_BLOCO[versao - 1];
        int curtoLen = dataCw.length / numBlocos;
        int numLongos = dataCw.length % numBlocos;
        byte[][] blocos = new byte[numBlocos][];
        int k = 0;
        for (int i = 0; i < numBlocos; i++) {
            int len = curtoLen + (i >= numBlocos - numLongos ? 1 : 0);
            byte[] bloco = new byte[len];
            System.arraycopy(dataCw, k, bloco, 0, len);
            k += len;
            byte[] ec = reedSolomon(bloco, ecPorBloco);
            byte[] junto = new byte[len + ecPorBloco];
            System.arraycopy(bloco, 0, junto, 0, len);
            System.arraycopy(ec, 0, junto, len, ecPorBloco);
            blocos[i] = junto;
        }
        List<Boolean> resultado = new ArrayList<>();
        int maxLen = curtoLen + 1;
        for (int i = 0; i < maxLen; i++)
            for (int j = 0; j < numBlocos; j++)
                if (i < blocos[j].length - ecPorBloco)
                    appendBits(resultado, blocos[j][i] & 0xFF, 8);
        for (int i = 0; i < ecPorBloco; i++)
            for (int j = 0; j < numBlocos; j++)
                appendBits(resultado, blocos[j][blocos[j].length - ecPorBloco + i] & 0xFF, 8);

        // ---- matriz, máscara com menor penalidade
        boolean[][] melhor = null;
        int melhorPenalidade = Integer.MAX_VALUE;
        for (int mascara = 0; mascara < 8; mascara++) {
            boolean[][] m = desenhar(versao, resultado, mascara);
            int p = penalidade(m);
            if (p < melhorPenalidade) { melhorPenalidade = p; melhor = m; }
        }
        return melhor;
    }

    private static void appendBits(List<Boolean> bits, int valor, int qtd) {
        for (int i = qtd - 1; i >= 0; i--) bits.add(((valor >>> i) & 1) != 0);
    }

    // ---------- Reed-Solomon sobre GF(256), polinômio primitivo 0x11D ----------
    private static byte[] reedSolomon(byte[] dados, int ecLen) {
        byte[] divisor = new byte[ecLen];
        divisor[ecLen - 1] = 1;
        int raiz = 1;
        for (int i = 0; i < ecLen; i++) {
            for (int j = 0; j < divisor.length; j++) {
                divisor[j] = (byte) gfMul(divisor[j] & 0xFF, raiz);
                if (j + 1 < divisor.length) divisor[j] ^= divisor[j + 1];
            }
            raiz = gfMul(raiz, 0x02);
        }
        byte[] resto = new byte[ecLen];
        for (byte b : dados) {
            int fator = (b ^ resto[0]) & 0xFF;
            System.arraycopy(resto, 1, resto, 0, resto.length - 1);
            resto[resto.length - 1] = 0;
            for (int i = 0; i < resto.length; i++)
                resto[i] ^= (byte) gfMul(divisor[i] & 0xFF, fator);
        }
        return resto;
    }

    private static int gfMul(int x, int y) {
        int z = 0;
        for (int i = 7; i >= 0; i--) {
            z = (z << 1) ^ ((z >>> 7) * 0x11D);
            if (((y >>> i) & 1) != 0) z ^= x;
        }
        return z & 0xFF;
    }

    // ---------- desenho da matriz ----------
    private static boolean[][] desenhar(int versao, List<Boolean> dados, int mascara) {
        int size = versao * 4 + 17;
        boolean[][] m = new boolean[size][size];
        boolean[][] funcao = new boolean[size][size];

        for (int i = 0; i < size; i++) {           // timing
            set(m, funcao, i, 6, i % 2 == 0);
            set(m, funcao, 6, i, i % 2 == 0);
        }
        desenharFinder(m, funcao, 3, 3);
        desenharFinder(m, funcao, size - 4, 3);
        desenharFinder(m, funcao, 3, size - 4);

        int[] centros = CENTROS_ALINHAMENTO[versao - 1];
        for (int i = 0; i < centros.length; i++)
            for (int j = 0; j < centros.length; j++) {
                boolean canto = (i == 0 && j == 0) || (i == 0 && j == centros.length - 1)
                    || (i == centros.length - 1 && j == 0);
                if (!canto) desenharAlinhamento(m, funcao, centros[j], centros[i]);
            }

        desenharFormato(m, funcao, 0);              // reserva (valor final depois)
        if (versao >= 7) desenharVersao(m, funcao, versao);

        int i = 0;                                  // dados em zigue-zague
        for (int direita = size - 1; direita >= 1; direita -= 2) {
            if (direita == 6) direita = 5;
            for (int vert = 0; vert < size; vert++) {
                for (int j = 0; j < 2; j++) {
                    int x = direita - j;
                    boolean sobe = ((direita + 1) & 2) == 0;
                    int y = sobe ? size - 1 - vert : vert;
                    if (!funcao[y][x]) {
                        boolean bit = i < dados.size() && dados.get(i);
                        if (mascaraBit(mascara, x, y)) bit = !bit;
                        m[y][x] = bit;
                        i++;
                    }
                }
            }
        }
        desenharFormato(m, funcao, mascara);
        return m;
    }

    private static void set(boolean[][] m, boolean[][] funcao, int x, int y, boolean v) {
        if (x >= 0 && x < m.length && y >= 0 && y < m.length) { m[y][x] = v; funcao[y][x] = true; }
    }

    private static void desenharFinder(boolean[][] m, boolean[][] f, int cx, int cy) {
        for (int dy = -4; dy <= 4; dy++)
            for (int dx = -4; dx <= 4; dx++) {
                int dist = Math.max(Math.abs(dx), Math.abs(dy));
                set(m, f, cx + dx, cy + dy, dist != 2 && dist != 4);
            }
    }

    private static void desenharAlinhamento(boolean[][] m, boolean[][] f, int cx, int cy) {
        for (int dy = -2; dy <= 2; dy++)
            for (int dx = -2; dx <= 2; dx++)
                set(m, f, cx + dx, cy + dy, Math.max(Math.abs(dx), Math.abs(dy)) != 1);
    }

    private static void desenharFormato(boolean[][] m, boolean[][] f, int mascara) {
        int data = mascara; // nível M = 0 nos 2 bits de correção
        int rem = data;
        for (int i = 0; i < 10; i++) rem = (rem << 1) ^ ((rem >>> 9) * 0x537);
        int bits = (data << 10 | rem) ^ 0x5412;
        int size = m.length;
        for (int i = 0; i <= 5; i++) set(m, f, 8, i, bit(bits, i));
        set(m, f, 8, 7, bit(bits, 6));
        set(m, f, 8, 8, bit(bits, 7));
        set(m, f, 7, 8, bit(bits, 8));
        for (int i = 9; i < 15; i++) set(m, f, 14 - i, 8, bit(bits, i));
        for (int i = 0; i < 8; i++) set(m, f, size - 1 - i, 8, bit(bits, i));
        for (int i = 8; i < 15; i++) set(m, f, 8, size - 15 + i, bit(bits, i));
        set(m, f, 8, size - 8, true); // módulo escuro fixo
    }

    private static void desenharVersao(boolean[][] m, boolean[][] f, int versao) {
        int rem = versao;
        for (int i = 0; i < 12; i++) rem = (rem << 1) ^ ((rem >>> 11) * 0x1F25);
        int bits = versao << 12 | rem;
        int size = m.length;
        for (int i = 0; i < 18; i++) {
            boolean v = bit(bits, i);
            set(m, f, size - 11 + i % 3, i / 3, v);
            set(m, f, i / 3, size - 11 + i % 3, v);
        }
    }

    private static boolean bit(int valor, int i) { return ((valor >>> i) & 1) != 0; }

    private static boolean mascaraBit(int mascara, int x, int y) {
        switch (mascara) {
            case 0: return (x + y) % 2 == 0;
            case 1: return y % 2 == 0;
            case 2: return x % 3 == 0;
            case 3: return (x + y) % 3 == 0;
            case 4: return (x / 3 + y / 2) % 2 == 0;
            case 5: return (x * y) % 2 + (x * y) % 3 == 0;
            case 6: return ((x * y) % 2 + (x * y) % 3) % 2 == 0;
            default: return ((x + y) % 2 + (x * y) % 3) % 2 == 0;
        }
    }

    /** Penalidade simplificada (qualquer máscara é válida; escolhe a mais legível). */
    private static int penalidade(boolean[][] m) {
        int size = m.length, p = 0, pretos = 0;
        for (int y = 0; y < size; y++) {
            int corrida = 1;
            for (int x = 0; x < size; x++) {
                if (m[y][x]) pretos++;
                if (x > 0) {
                    if (m[y][x] == m[y][x - 1]) { corrida++; if (corrida == 5) p += 3; else if (corrida > 5) p++; }
                    else corrida = 1;
                }
                if (x > 0 && y > 0 && m[y][x] == m[y][x - 1] && m[y][x] == m[y - 1][x]
                        && m[y][x] == m[y - 1][x - 1]) p += 3;
            }
        }
        for (int x = 0; x < size; x++) {
            int corrida = 1;
            for (int y = 1; y < size; y++) {
                if (m[y][x] == m[y - 1][x]) { corrida++; if (corrida == 5) p += 3; else if (corrida > 5) p++; }
                else corrida = 1;
            }
        }
        int total = size * size;
        int desvio = Math.abs(pretos * 20 - total * 10) / total; // passos de 5%
        p += desvio * 10;
        return p;
    }
}
