package br.com.painelmaster.entregador;

import android.content.ContentValues;
import android.content.Context;
import android.database.Cursor;
import android.database.sqlite.SQLiteDatabase;
import android.database.sqlite.SQLiteOpenHelper;
import org.json.JSONArray;
import org.json.JSONObject;
import java.text.SimpleDateFormat;
import java.util.ArrayList;
import java.util.Calendar;
import java.util.Date;
import java.util.List;
import java.util.Locale;

/**
 * "Meu bolso" — gerenciador pessoal do entregador.
 *
 * Banco SQLite SEPARADO (pessoal.db), só neste aparelho: ganhos anotados,
 * entregas particulares, custos e abastecimentos NUNCA são enviados ao
 * Painel/loja (nenhuma rota da Api lê daqui). Sai do aparelho só se o
 * próprio entregador exportar o backup (arquivo/Drive) ou pelo backup
 * automático do Android na conta Google dele (regras em res/xml: só este
 * banco, sem sessão/token).
 */
public class PessoalDb extends SQLiteOpenHelper {
    public static final String TIPO_GANHO = "ganho";          // entrega p/ a empresa
    public static final String TIPO_PARTICULAR = "particular";// entrega fora da empresa
    public static final String TIPO_CUSTO = "custo";

    public static final String[] CATEGORIAS_CUSTO = {
        "Combustível", "Conserto / manutenção", "Documento", "Acessórios",
        "Alimentação", "Desconto do vale", "Outros"};
    public static final String[] CATEGORIAS_GANHO = {
        "Entrega da empresa", "Vale (adiantamento)", "Gorjeta", "Bônus", "Diária", "Outros"};
    public static final String[] CATEGORIAS_PARTICULAR = {
        "Entrega particular", "Frete / carreto", "Outros"};

    public PessoalDb(Context c) { super(c, "pessoal.db", null, 1); }

    @Override public void onCreate(SQLiteDatabase db) {
        db.execSQL("CREATE TABLE lancamentos("
            + "id INTEGER PRIMARY KEY AUTOINCREMENT,"
            + "tipo TEXT NOT NULL, categoria TEXT, descricao TEXT,"
            + "valor_cent INTEGER NOT NULL, data TEXT NOT NULL,"   // yyyy-MM-dd
            + "km REAL DEFAULT 0, recebido INTEGER DEFAULT 1,"    // 1=recebido/pago 0=a receber/a pagar
            + "ref TEXT UNIQUE, criado_em INTEGER)");             // ref: ex. empresa:<corridaId> (não duplica)
        db.execSQL("CREATE TABLE abastecimentos("
            + "id INTEGER PRIMARY KEY AUTOINCREMENT,"
            + "data TEXT NOT NULL, odometro_km REAL NOT NULL, litros REAL NOT NULL,"
            + "valor_cent INTEGER NOT NULL, tanque_cheio INTEGER DEFAULT 1,"
            + "obs TEXT, criado_em INTEGER)");
        db.execSQL("CREATE TABLE config(chave TEXT PRIMARY KEY, valor TEXT)");
    }
    @Override public void onUpgrade(SQLiteDatabase db, int o, int n) {}

    // ---------- datas ----------
    public static String hoje() {
        return new SimpleDateFormat("yyyy-MM-dd", Locale.US).format(new Date());
    }
    /** Início do período: "hoje" | "semana" (segunda) | "mes" | "tudo". */
    public static String inicioPeriodo(String periodo) {
        Calendar cal = Calendar.getInstance();
        cal.set(Calendar.HOUR_OF_DAY, 0); cal.set(Calendar.MINUTE, 0);
        cal.set(Calendar.SECOND, 0); cal.set(Calendar.MILLISECOND, 0);
        if ("semana".equals(periodo)) {
            int dow = cal.get(Calendar.DAY_OF_WEEK); // 1=dom .. 7=sáb
            int recuo = (dow + 5) % 7;               // dias desde a segunda
            cal.add(Calendar.DAY_OF_YEAR, -recuo);
        } else if ("mes".equals(periodo)) {
            cal.set(Calendar.DAY_OF_MONTH, 1);
        } else if (!"hoje".equals(periodo)) {
            return "0000-01-01";
        }
        return new SimpleDateFormat("yyyy-MM-dd", Locale.US).format(cal.getTime());
    }
    public static String dataBr(String iso) {
        if (iso == null || iso.length() < 10) return iso == null ? "" : iso;
        return iso.substring(8, 10) + "/" + iso.substring(5, 7) + "/" + iso.substring(0, 4);
    }
    /** "DD/MM/AAAA" ou "AAAA-MM-DD" -> ISO; null se inválida. */
    public static String parseData(String s) {
        if (s == null) return null;
        s = s.trim();
        try {
            SimpleDateFormat f = new SimpleDateFormat(
                s.contains("/") ? "dd/MM/yyyy" : "yyyy-MM-dd", Locale.US);
            f.setLenient(false);
            Date d = f.parse(s);
            return new SimpleDateFormat("yyyy-MM-dd", Locale.US).format(d);
        } catch (Exception e) { return null; }
    }

    // ---------- lançamentos ----------
    public static class Lanc {
        public long id; public String tipo, categoria, descricao, data, ref;
        public long valorCent; public double km; public boolean recebido;
    }
    private Lanc lerLanc(Cursor c) {
        Lanc l = new Lanc();
        l.id = c.getLong(0); l.tipo = c.getString(1); l.categoria = c.getString(2);
        l.descricao = c.getString(3); l.valorCent = c.getLong(4); l.data = c.getString(5);
        l.km = c.getDouble(6); l.recebido = c.getInt(7) != 0; l.ref = c.getString(8);
        return l;
    }
    private static final String COLS = "id,tipo,categoria,descricao,valor_cent,data,km,recebido,ref";

    /** Insere/atualiza (id>0). Com ref repetida, não duplica (retorna -1). */
    public synchronized long salvar(Lanc l) {
        ContentValues v = new ContentValues();
        v.put("tipo", l.tipo); v.put("categoria", l.categoria);
        v.put("descricao", l.descricao); v.put("valor_cent", l.valorCent);
        v.put("data", l.data); v.put("km", l.km);
        v.put("recebido", l.recebido ? 1 : 0);
        if (l.ref != null && !l.ref.isEmpty()) v.put("ref", l.ref);
        SQLiteDatabase db = getWritableDatabase();
        if (l.id > 0) { db.update("lancamentos", v, "id=?", new String[]{String.valueOf(l.id)}); return l.id; }
        v.put("criado_em", System.currentTimeMillis());
        return db.insertWithOnConflict("lancamentos", null, v, SQLiteDatabase.CONFLICT_IGNORE);
    }
    /** Insere ou atualiza pelo ref (ex.: vale:<id> muda de a-receber p/ recebido). */
    public synchronized long upsertPorRef(Lanc l) {
        if (l.ref == null || l.ref.isEmpty()) return salvar(l);
        Cursor c = getReadableDatabase().rawQuery(
            "SELECT id FROM lancamentos WHERE ref=?", new String[]{l.ref});
        if (c.moveToFirst()) l.id = c.getLong(0);
        c.close();
        return salvar(l);
    }
    public synchronized Lanc porRef(String ref) {
        Cursor c = getReadableDatabase().rawQuery(
            "SELECT " + COLS + " FROM lancamentos WHERE ref=?", new String[]{ref});
        Lanc l = c.moveToFirst() ? lerLanc(c) : null; c.close(); return l;
    }
    public synchronized void excluirPorRef(String ref) {
        getWritableDatabase().delete("lancamentos", "ref=?", new String[]{ref});
    }
    public synchronized void excluir(long id) {
        getWritableDatabase().delete("lancamentos", "id=?", new String[]{String.valueOf(id)});
    }
    public synchronized void marcarRecebido(long id, boolean recebido) {
        ContentValues v = new ContentValues(); v.put("recebido", recebido ? 1 : 0);
        getWritableDatabase().update("lancamentos", v, "id=?", new String[]{String.valueOf(id)});
    }
    public synchronized Lanc porId(long id) {
        Cursor c = getReadableDatabase().rawQuery(
            "SELECT " + COLS + " FROM lancamentos WHERE id=?", new String[]{String.valueOf(id)});
        Lanc l = c.moveToFirst() ? lerLanc(c) : null; c.close(); return l;
    }
    /** filtro: "" todos | tipo | "a_receber" */
    public synchronized List<Lanc> listar(String filtro, int limite) {
        String where = "", arg = null;
        if ("a_receber".equals(filtro)) where = " WHERE recebido=0";
        else if (filtro != null && !filtro.isEmpty()) { where = " WHERE tipo=?"; arg = filtro; }
        Cursor c = getReadableDatabase().rawQuery(
            "SELECT " + COLS + " FROM lancamentos" + where
                + " ORDER BY data DESC, id DESC LIMIT " + limite,
            arg == null ? null : new String[]{arg});
        List<Lanc> out = new ArrayList<>();
        while (c.moveToNext()) out.add(lerLanc(c));
        c.close(); return out;
    }
    public synchronized int totalLancamentos() {
        Cursor c = getReadableDatabase().rawQuery("SELECT COUNT(*) FROM lancamentos", null);
        int n = c.moveToFirst() ? c.getInt(0) : 0; c.close(); return n;
    }

    /** Resumo do período (centavos). Chaves: ganho, particular, custo,
     *  recebido, a_receber, a_pagar, entregas, km. */
    public synchronized JSONObject resumo(String periodo) {
        JSONObject r = new JSONObject();
        String desde = inicioPeriodo(periodo);
        try {
            r.put("ganho", soma(TIPO_GANHO, desde, null));
            r.put("particular", soma(TIPO_PARTICULAR, desde, null));
            r.put("custo", soma(TIPO_CUSTO, desde, null));
            r.put("a_receber", soma(null, "0000-01-01", 0, true));
            r.put("a_pagar", soma(TIPO_CUSTO, "0000-01-01", 0));
            Cursor c = getReadableDatabase().rawQuery(
                "SELECT COUNT(*), COALESCE(SUM(km),0) FROM lancamentos"
                    + " WHERE tipo IN ('ganho','particular') AND data>=?", new String[]{desde});
            if (c.moveToFirst()) { r.put("entregas", c.getInt(0)); r.put("km", c.getDouble(1)); }
            c.close();
        } catch (Exception ignored) {}
        return r;
    }
    private long soma(String tipo, String desde, Integer recebido) {
        return soma(tipo, desde, recebido, false);
    }
    private long soma(String tipo, String desde, Integer recebido, boolean soReceitas) {
        StringBuilder q = new StringBuilder(
            "SELECT COALESCE(SUM(valor_cent),0) FROM lancamentos WHERE data>=?");
        List<String> args = new ArrayList<>(); args.add(desde);
        if (tipo != null) { q.append(" AND tipo=?"); args.add(tipo); }
        if (soReceitas) q.append(" AND tipo IN ('ganho','particular')");
        if (recebido != null) { q.append(" AND recebido=?"); args.add(String.valueOf(recebido)); }
        Cursor c = getReadableDatabase().rawQuery(q.toString(), args.toArray(new String[0]));
        long v = c.moveToFirst() ? c.getLong(0) : 0; c.close(); return v;
    }
    /** Série dos últimos N dias: [receitasCent, custosCent] por dia (antigo->hoje) + rótulos. */
    public synchronized long[][] serieDias(int dias, String[] rotulos) {
        long[][] out = new long[dias][2];
        Calendar cal = Calendar.getInstance();
        SimpleDateFormat iso = new SimpleDateFormat("yyyy-MM-dd", Locale.US);
        SimpleDateFormat rot = new SimpleDateFormat("EEE", Locale.forLanguageTag("pt-BR"));
        String[] datas = new String[dias];
        cal.add(Calendar.DAY_OF_YEAR, -(dias - 1));
        for (int i = 0; i < dias; i++) {
            datas[i] = iso.format(cal.getTime());
            if (rotulos != null && i < rotulos.length)
                rotulos[i] = rot.format(cal.getTime()).replace(".", "");
            cal.add(Calendar.DAY_OF_YEAR, 1);
        }
        Cursor c = getReadableDatabase().rawQuery(
            "SELECT data, tipo, SUM(valor_cent) FROM lancamentos WHERE data>=? GROUP BY data, tipo",
            new String[]{datas[0]});
        while (c.moveToNext()) {
            String d = c.getString(0), t = c.getString(1); long v = c.getLong(2);
            for (int i = 0; i < dias; i++) if (datas[i].equals(d)) {
                if (TIPO_CUSTO.equals(t)) out[i][1] += v; else out[i][0] += v;
            }
        }
        c.close(); return out;
    }
    /** Custos do período por categoria: lista [categoria, centavos] maior->menor. */
    public synchronized List<Object[]> custosPorCategoria(String periodo) {
        List<Object[]> out = new ArrayList<>();
        Cursor c = getReadableDatabase().rawQuery(
            "SELECT COALESCE(categoria,'Outros'), SUM(valor_cent) FROM lancamentos"
                + " WHERE tipo='custo' AND data>=? GROUP BY categoria ORDER BY 2 DESC",
            new String[]{inicioPeriodo(periodo)});
        while (c.moveToNext()) out.add(new Object[]{c.getString(0), c.getLong(1)});
        c.close(); return out;
    }
    /** Saldo acumulado (receitas-custos) ao fim de cada um dos últimos N dias. */
    public synchronized long[] saldoAcumulado(int dias) {
        long[][] s = serieDias(dias, null);
        // saldo anterior ao período entra na base p/ a linha ser o bolso real
        Calendar cal = Calendar.getInstance();
        cal.add(Calendar.DAY_OF_YEAR, -(dias - 1));
        String desde = new SimpleDateFormat("yyyy-MM-dd", Locale.US).format(cal.getTime());
        long base = 0;
        Cursor c = getReadableDatabase().rawQuery(
            "SELECT COALESCE(SUM(CASE WHEN tipo='custo' THEN -valor_cent ELSE valor_cent END),0)"
                + " FROM lancamentos WHERE data<?", new String[]{desde});
        if (c.moveToFirst()) base = c.getLong(0);
        c.close();
        long[] out = new long[dias]; long acc = base;
        for (int i = 0; i < dias; i++) { acc += s[i][0] - s[i][1]; out[i] = acc; }
        return out;
    }

    // ---------- abastecimentos / consumo ----------
    public static class Abast {
        public long id; public String data, obs;
        public double odometroKm, litros; public long valorCent; public boolean tanqueCheio;
        public double kmPorLitro = 0; // calculado no intervalo que termina aqui (0 = sem base)
    }
    public synchronized long salvarAbast(Abast a) {
        ContentValues v = new ContentValues();
        v.put("data", a.data); v.put("odometro_km", a.odometroKm); v.put("litros", a.litros);
        v.put("valor_cent", a.valorCent); v.put("tanque_cheio", a.tanqueCheio ? 1 : 0);
        v.put("obs", a.obs);
        SQLiteDatabase db = getWritableDatabase();
        if (a.id > 0) { db.update("abastecimentos", v, "id=?", new String[]{String.valueOf(a.id)}); return a.id; }
        v.put("criado_em", System.currentTimeMillis());
        return db.insert("abastecimentos", null, v);
    }
    public synchronized void excluirAbast(long id) {
        getWritableDatabase().delete("abastecimentos", "id=?", new String[]{String.valueOf(id)});
    }
    /**
     * Abastecimentos em ordem de odômetro, com km/litro calculado pelo
     * método tanque-cheio: entre dois tanques cheios, km rodados dividido
     * pelos litros colocados no caminho (inclui o abastecimento que
     * completou). Abastecimento parcial não fecha conta sozinho.
     */
    public synchronized List<Abast> abastecimentos() {
        Cursor c = getReadableDatabase().rawQuery(
            "SELECT id,data,odometro_km,litros,valor_cent,tanque_cheio,obs"
                + " FROM abastecimentos ORDER BY odometro_km ASC, id ASC", null);
        List<Abast> out = new ArrayList<>();
        while (c.moveToNext()) {
            Abast a = new Abast();
            a.id = c.getLong(0); a.data = c.getString(1); a.odometroKm = c.getDouble(2);
            a.litros = c.getDouble(3); a.valorCent = c.getLong(4);
            a.tanqueCheio = c.getInt(5) != 0; a.obs = c.getString(6);
            out.add(a);
        }
        c.close();
        double baseOdo = -1, litrosAcum = 0;
        for (Abast a : out) {
            if (baseOdo < 0) {
                if (a.tanqueCheio) { baseOdo = a.odometroKm; litrosAcum = 0; }
                continue;
            }
            litrosAcum += a.litros;
            if (a.tanqueCheio && a.odometroKm > baseOdo && litrosAcum > 0) {
                a.kmPorLitro = (a.odometroKm - baseOdo) / litrosAcum;
                baseOdo = a.odometroKm; litrosAcum = 0;
            }
        }
        return out;
    }
    /** {kmPorLitroMedio, ultimoKmPorLitro, custoPorKmCent, gastoMesCent, precoLitroCent} */
    public synchronized double[] consumoResumo() {
        List<Abast> lista = abastecimentos();
        double somaKmL = 0; int n = 0; double ultimo = 0;
        for (Abast a : lista) if (a.kmPorLitro > 0) { somaKmL += a.kmPorLitro; n++; ultimo = a.kmPorLitro; }
        double medio = n > 0 ? somaKmL / n : 0;
        long gastoMes = 0; double precoLitro = 0;
        String mes = inicioPeriodo("mes");
        for (Abast a : lista) {
            if (a.data.compareTo(mes) >= 0) gastoMes += a.valorCent;
            if (a.litros > 0) precoLitro = a.valorCent / a.litros; // mais recente (ordem de odômetro)
        }
        double custoKm = (medio > 0 && precoLitro > 0) ? precoLitro / medio : 0;
        return new double[]{medio, ultimo, custoKm, gastoMes, precoLitro};
    }

    // ---------- config pessoal (meta, ganho padrão) ----------
    public synchronized String config(String chave, String padrao) {
        Cursor c = getReadableDatabase().rawQuery(
            "SELECT valor FROM config WHERE chave=?", new String[]{chave});
        String v = c.moveToFirst() && c.getString(0) != null ? c.getString(0) : padrao;
        c.close(); return v;
    }
    public synchronized void salvarConfig(String chave, String valor) {
        ContentValues v = new ContentValues(); v.put("chave", chave); v.put("valor", valor);
        getWritableDatabase().insertWithOnConflict("config", null, v, SQLiteDatabase.CONFLICT_REPLACE);
    }

    // ---------- backup (JSON) ----------
    public synchronized JSONObject exportarJson() throws Exception {
        JSONObject root = new JSONObject();
        root.put("app", "Master Entregas — Meu bolso");
        root.put("schema", 1);
        root.put("exportado_em", new SimpleDateFormat("yyyy-MM-dd'T'HH:mm:ss", Locale.US).format(new Date()));
        JSONArray lancs = new JSONArray();
        for (Lanc l : listar("", 100000)) {
            JSONObject o = new JSONObject();
            o.put("tipo", l.tipo); o.put("categoria", l.categoria == null ? "" : l.categoria);
            o.put("descricao", l.descricao == null ? "" : l.descricao);
            o.put("valor_cent", l.valorCent); o.put("data", l.data); o.put("km", l.km);
            o.put("recebido", l.recebido);
            if (l.ref != null && !l.ref.isEmpty()) o.put("ref", l.ref);
            lancs.put(o);
        }
        root.put("lancamentos", lancs);
        JSONArray abasts = new JSONArray();
        for (Abast a : abastecimentos()) {
            JSONObject o = new JSONObject();
            o.put("data", a.data); o.put("odometro_km", a.odometroKm); o.put("litros", a.litros);
            o.put("valor_cent", a.valorCent); o.put("tanque_cheio", a.tanqueCheio);
            o.put("obs", a.obs == null ? "" : a.obs);
            abasts.put(o);
        }
        root.put("abastecimentos", abasts);
        JSONObject cfg = new JSONObject();
        Cursor c = getReadableDatabase().rawQuery("SELECT chave, valor FROM config", null);
        while (c.moveToNext()) cfg.put(c.getString(0), c.getString(1));
        c.close();
        root.put("config", cfg);
        return root;
    }
    public synchronized String exportarCsv() {
        StringBuilder sb = new StringBuilder("data;tipo;categoria;descricao;valor;km;situacao\n");
        for (Lanc l : listar("", 100000)) {
            sb.append(dataBr(l.data)).append(';')
              .append(l.tipo).append(';')
              .append(csv(l.categoria)).append(';')
              .append(csv(l.descricao)).append(';')
              .append(String.format(Locale.US, "%.2f", l.valorCent / 100.0).replace('.', ',')).append(';')
              .append(l.km > 0 ? String.format(Locale.US, "%.1f", l.km).replace('.', ',') : "").append(';')
              .append(l.recebido ? (TIPO_CUSTO.equals(l.tipo) ? "pago" : "recebido")
                                 : (TIPO_CUSTO.equals(l.tipo) ? "a pagar" : "a receber"))
              .append('\n');
        }
        return sb.toString();
    }
    private static String csv(String s) {
        return s == null ? "" : s.replace(";", ",").replace("\n", " ");
    }
    /**
     * Importa backup. substituir=true apaga o atual antes; senão junta sem
     * duplicar (ref igual ou mesmo tipo+data+valor+descrição é pulado;
     * abastecimento mesmo odômetro+litros é pulado).
     * Retorna {lancamentosImportados, abastecimentosImportados}.
     */
    public synchronized int[] importarJson(JSONObject root, boolean substituir) throws Exception {
        if (root == null || !root.has("lancamentos"))
            throw new Exception("Arquivo não parece um backup do Meu bolso.");
        SQLiteDatabase db = getWritableDatabase();
        int impL = 0, impA = 0;
        db.beginTransaction();
        try {
            if (substituir) {
                db.delete("lancamentos", null, null);
                db.delete("abastecimentos", null, null);
                db.delete("config", null, null);
            }
            JSONArray lancs = root.optJSONArray("lancamentos");
            if (lancs != null) for (int i = 0; i < lancs.length(); i++) {
                JSONObject o = lancs.optJSONObject(i);
                if (o == null) continue;
                String tipo = o.optString("tipo", "");
                if (!tipo.equals(TIPO_GANHO) && !tipo.equals(TIPO_PARTICULAR) && !tipo.equals(TIPO_CUSTO)) continue;
                String data = parseData(o.optString("data", ""));
                long valor = o.optLong("valor_cent", 0);
                if (data == null || valor <= 0) continue;
                String ref = o.optString("ref", "");
                String desc = o.optString("descricao", "");
                if (!substituir && existeLanc(tipo, data, valor, desc, ref)) continue;
                Lanc l = new Lanc();
                l.tipo = tipo; l.categoria = o.optString("categoria", "");
                l.descricao = desc; l.valorCent = valor; l.data = data;
                l.km = o.optDouble("km", 0); l.recebido = o.optBoolean("recebido", true);
                l.ref = ref.isEmpty() ? null : ref;
                if (salvar(l) > 0) impL++;
            }
            JSONArray abasts = root.optJSONArray("abastecimentos");
            if (abasts != null) for (int i = 0; i < abasts.length(); i++) {
                JSONObject o = abasts.optJSONObject(i);
                if (o == null) continue;
                String data = parseData(o.optString("data", ""));
                double odo = o.optDouble("odometro_km", 0), litros = o.optDouble("litros", 0);
                if (data == null || odo <= 0 || litros <= 0) continue;
                if (!substituir && existeAbast(odo, litros)) continue;
                Abast a = new Abast();
                a.data = data; a.odometroKm = odo; a.litros = litros;
                a.valorCent = o.optLong("valor_cent", 0);
                a.tanqueCheio = o.optBoolean("tanque_cheio", true);
                a.obs = o.optString("obs", "");
                if (salvarAbast(a) > 0) impA++;
            }
            JSONObject cfg = root.optJSONObject("config");
            if (cfg != null) {
                java.util.Iterator<String> it = cfg.keys();
                while (it.hasNext()) { String k = it.next(); salvarConfig(k, cfg.optString(k, "")); }
            }
            db.setTransactionSuccessful();
        } finally { db.endTransaction(); }
        return new int[]{impL, impA};
    }
    private boolean existeLanc(String tipo, String data, long valor, String desc, String ref) {
        Cursor c;
        if (ref != null && !ref.isEmpty()) {
            c = getReadableDatabase().rawQuery(
                "SELECT 1 FROM lancamentos WHERE ref=? LIMIT 1", new String[]{ref});
        } else {
            c = getReadableDatabase().rawQuery(
                "SELECT 1 FROM lancamentos WHERE tipo=? AND data=? AND valor_cent=?"
                    + " AND COALESCE(descricao,'')=? LIMIT 1",
                new String[]{tipo, data, String.valueOf(valor), desc == null ? "" : desc});
        }
        boolean existe = c.moveToFirst(); c.close(); return existe;
    }
    private boolean existeAbast(double odo, double litros) {
        Cursor c = getReadableDatabase().rawQuery(
            "SELECT 1 FROM abastecimentos WHERE ABS(odometro_km-?)<0.01 AND ABS(litros-?)<0.01 LIMIT 1",
            new String[]{String.valueOf(odo), String.valueOf(litros)});
        boolean existe = c.moveToFirst(); c.close(); return existe;
    }
}
