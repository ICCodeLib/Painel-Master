package br.com.painelmaster.entregador;

import android.content.ContentValues;
import android.content.Context;
import android.database.Cursor;
import android.database.sqlite.SQLiteDatabase;
import android.database.sqlite.SQLiteOpenHelper;
import org.json.JSONObject;
import java.util.ArrayList;
import java.util.List;

/** Fila offline em SQLite: posições e eventos aguardando envio, em ordem. */
public class Store extends SQLiteOpenHelper {
    private final Context ctx;
    public Store(Context c) { super(c, "entregador.db", null, 2); ctx = c.getApplicationContext(); }
    /** Apaga a fila (ex.: vínculo com a loja perdido — nada mais vai p/ ela). */
    public synchronized void clear() {
        try { getWritableDatabase().delete("fila", null, null); } catch (Exception ignored) {}
    }
    @Override public void onCreate(SQLiteDatabase db) {
        db.execSQL("CREATE TABLE fila(id INTEGER PRIMARY KEY AUTOINCREMENT, rota TEXT, payload TEXT, criado_em INTEGER, erro TEXT, tentativas INTEGER DEFAULT 0, proxima_tentativa INTEGER DEFAULT 0)");
    }
    @Override public void onUpgrade(SQLiteDatabase db, int o, int n) {
        // v2: erro/tentativas p/ não descartar conclusão com erro
        try { db.execSQL("ALTER TABLE fila ADD COLUMN erro TEXT"); } catch (Exception ignored) {}
        try { db.execSQL("ALTER TABLE fila ADD COLUMN tentativas INTEGER DEFAULT 0"); } catch (Exception ignored) {}
        try { db.execSQL("ALTER TABLE fila ADD COLUMN proxima_tentativa INTEGER DEFAULT 0"); } catch (Exception ignored) {}
    }
    private void garantirColunas(SQLiteDatabase db) {
        try { db.execSQL("ALTER TABLE fila ADD COLUMN erro TEXT"); } catch (Exception ignored) {}
        try { db.execSQL("ALTER TABLE fila ADD COLUMN tentativas INTEGER DEFAULT 0"); } catch (Exception ignored) {}
        try { db.execSQL("ALTER TABLE fila ADD COLUMN proxima_tentativa INTEGER DEFAULT 0"); } catch (Exception ignored) {}
    }

    public synchronized void enqueue(String rota, JSONObject payload) {
        try {
            garantirColunas(getWritableDatabase());
            // Idempotente no aparelho: mesmo event_id (ou concluir da
            // mesma entrega) não entra duas vezes na fila.
            String eventId = payload.optString("event_id", "");
            String entregaId = payload.optString("entrega_id",
                payload.optString("id", ""));
            for (Item existente : peek(2000)) {
                if (!existente.rota.equals(rota)) continue;
                if (!eventId.isEmpty()
                        && eventId.equals(existente.payload.optString("event_id", "")))
                    return;
                if ("concluir".equals(rota) && !entregaId.isEmpty()
                        && entregaId.equals(existente.payload.optString(
                            "entrega_id", existente.payload.optString("id", ""))))
                    return;
            }
            ContentValues v = new ContentValues();
            v.put("rota", rota); v.put("payload", payload.toString());
            v.put("criado_em", System.currentTimeMillis());
            getWritableDatabase().insert("fila", null, v);
            // teto de segurança p/ não encher o aparelho
            getWritableDatabase().execSQL("DELETE FROM fila WHERE id NOT IN (SELECT id FROM fila ORDER BY id DESC LIMIT 2000)");
        } catch (Exception ignored) {}
    }
    public synchronized int pending() {
        try {
            Cursor c = getReadableDatabase().rawQuery("SELECT COUNT(*) FROM fila", null);
            int n = c.moveToFirst() ? c.getInt(0) : 0; c.close(); return n;
        } catch (Exception e) { return 0; }
    }
    public static class Item { public long id; public String rota; public JSONObject payload; }
    public synchronized List<Item> peek(int limit) {
        List<Item> out = new ArrayList<>();
        try {
            Cursor c = getReadableDatabase().rawQuery(
                "SELECT id, rota, payload FROM fila ORDER BY id ASC LIMIT " + limit, null);
            while (c.moveToNext()) {
                Item i = new Item(); i.id = c.getLong(0); i.rota = c.getString(1);
                try { i.payload = new JSONObject(c.getString(2)); } catch (Exception e) { i.payload = new JSONObject(); }
                out.add(i);
            }
            c.close();
        } catch (Exception ignored) {}
        return out;
    }
    public synchronized void remove(long id) {
        try { getWritableDatabase().delete("fila", "id=?", new String[]{String.valueOf(id)}); } catch (Exception ignored) {}
    }

    /** Reenvia em ordem; para no primeiro erro de conexão (code 0).
     *  Erro de negócio NÃO descarta concluir/evento/selecionar:
     *  guarda o erro curto, espera (backoff) e tenta de novo —
     *  conclusão não se perde silenciosa. */
    public int flush(Api api) {
        int sent = 0;
        android.content.SharedPreferences p =
            ctx.getSharedPreferences(Api.PREFS, Context.MODE_PRIVATE);
        boolean online = p.getBoolean("online", false) && !p.getString("token", "").isEmpty()
            && !p.getBoolean("sem_vinculo", false);
        for (Item i : peek(100)) {
            // posição só sai com o entregador online; offline fica na fila
            if ("posicao".equals(i.rota) && !online) continue;
            try {
                Cursor c = getReadableDatabase().rawQuery(
                    "SELECT COALESCE(proxima_tentativa,0) FROM fila WHERE id=?",
                    new String[]{String.valueOf(i.id)});
                long prox = c.moveToFirst() ? c.getLong(0) : 0;
                c.close();
                if (prox > System.currentTimeMillis()) continue;
            } catch (Exception ignored) {}
            Api.Result r = api.call(i.rota, i.payload, true);
            if (r.code == 0) break;
            if (r.ok()) { remove(i.id); sent++; continue; }
            boolean critico = "concluir".equals(i.rota)
                || "evento".equals(i.rota) || "selecionar".equals(i.rota)
                || "rota_aceitar".equals(i.rota);
            // já entregue/registrado no servidor = sucesso idempotente
            String msg = r.message().toLowerCase(java.util.Locale.ROOT);
            if (msg.contains("já estava conclu") || msg.contains("ja estava conclu")
                    || msg.contains("já registrado") || msg.contains("ja registrado")) {
                remove(i.id); sent++; continue;
            }
            if (!critico) { remove(i.id); sent++; continue; }
            try {
                SQLiteDatabase db = getWritableDatabase();
                garantirColunas(db);
                ContentValues v = new ContentValues();
                v.put("erro", r.message());
                Cursor c = db.rawQuery(
                    "SELECT COALESCE(tentativas,0) FROM fila WHERE id=?",
                    new String[]{String.valueOf(i.id)});
                int tent = c.moveToFirst() ? c.getInt(0) + 1 : 1;
                c.close();
                v.put("tentativas", tent);
                long espera = Math.min(300000L, 30000L * tent);
                v.put("proxima_tentativa", System.currentTimeMillis() + espera);
                db.update("fila", v, "id=?", new String[]{String.valueOf(i.id)});
                p.edit().putString("fila_ultimo_erro", r.message()).apply();
            } catch (Exception ignored) {}
        }
        return sent;
    }
}
