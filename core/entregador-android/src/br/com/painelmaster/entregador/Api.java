package br.com.painelmaster.entregador;

import android.content.Context;
import android.content.SharedPreferences;
import org.json.JSONArray;
import org.json.JSONObject;
import java.io.BufferedReader;
import java.io.InputStream;
import java.io.InputStreamReader;
import java.io.OutputStream;
import java.net.HttpURLConnection;
import java.net.URL;
import java.net.URLEncoder;
import java.nio.charset.StandardCharsets;
import java.util.Locale;

/** Cliente da API do Painel: {painel}/index.php?api=entregador&route=<rota>&base=<id>
 *  JSON, token no corpo e na query. Erro do servidor: {"message":"..."} em pt-BR. */
public class Api {
    public static final String PREFS = "entregador";
    /** Olhinho: preferência do aparelho p/ ocultar os valores do entregador. */
    public static final String PREF_OCULTAR_VALORES = "ocultar_valores";
    public static final String MASCARA = "R$ ••••";
    private static volatile boolean ocultarCache = false;
    private final Context ctx;
    public Api(Context c) {
        ctx = c.getApplicationContext();
        ocultarCache = prefs().getBoolean(PREF_OCULTAR_VALORES, false);
    }
    /** Lê a preferência (e sincroniza o cache usado por brl/money sem Context). */
    public static boolean ocultarValores(Context c) {
        if (c != null) ocultarCache = c.getSharedPreferences(PREFS, Context.MODE_PRIVATE)
            .getBoolean(PREF_OCULTAR_VALORES, false);
        return ocultarCache;
    }
    public static boolean ocultarValores() { return ocultarCache; }
    public static void definirOcultarValores(Context c, boolean ocultar) {
        ocultarCache = ocultar;
        if (c != null) c.getSharedPreferences(PREFS, Context.MODE_PRIVATE).edit()
            .putBoolean(PREF_OCULTAR_VALORES, ocultar).apply();
    }
    private static final java.util.regex.Pattern RE_VALOR_RS =
        java.util.regex.Pattern.compile("(?i)R\\$\\s*-?\\s*\\d[\\d.]*\\s*(?:,\\d{1,2})?");
    private static final java.util.regex.Pattern RE_VALOR_SOLTO =
        java.util.regex.Pattern.compile("(?<![\\d.,/])\\d{1,3}(?:\\.\\d{3})*,\\d{2}(?![\\d])");
    /** Mascara valores em texto livre (mensagem da loja, notificação, chat)
     *  quando o olhinho está ocultando. Sem ocultar, devolve como veio. */
    public static String mascararTexto(Context c, String texto) {
        ocultarValores(c);
        return mascararTexto(texto);
    }
    public static String mascararTexto(String texto) {
        if (texto == null || !ocultarCache) return texto == null ? "" : texto;
        String mascara = java.util.regex.Matcher.quoteReplacement(MASCARA);
        String t = RE_VALOR_RS.matcher(texto).replaceAll(mascara);
        return RE_VALOR_SOLTO.matcher(t).replaceAll(mascara);
    }
    public SharedPreferences prefs() { return ctx.getSharedPreferences(PREFS, Context.MODE_PRIVATE); }
    public String painel() { return prefs().getString("painel_url", ""); }
    public String baseId() { return prefs().getString("base_id", ""); }
    public String token() { return prefs().getString("token", ""); }

    public static String normalizePainel(String raw) {
        String s = raw == null ? "" : raw.trim();
        while (s.endsWith("/")) s = s.substring(0, s.length() - 1);
        if (!s.isEmpty() && !s.startsWith("http://") && !s.startsWith("https://")) s = "https://" + s;
        if (s.endsWith("/index.php")) s = s.substring(0, s.length() - 10);
        return s;
    }

    public String url(String route) throws Exception {
        String p = normalizePainel(painel());
        if (p.isEmpty()) throw new Exception("Informe o endereço do Painel.");
        StringBuilder u = new StringBuilder(p).append("/index.php?api=entregador&route=")
            .append(URLEncoder.encode(route, "UTF-8"));
        if (!baseId().isEmpty()) u.append("&base=").append(URLEncoder.encode(baseId(), "UTF-8"));
        if (!token().isEmpty()) u.append("&token=").append(URLEncoder.encode(token(), "UTF-8"));
        return u.toString();
    }

    public static class Result {
        public int code; public JSONObject json; public String raw = "";
        public boolean ok() { return code >= 200 && code < 300 && (json == null || json.optBoolean("ok", true)); }
        public String message() {
            if (json != null) {
                String m = first(json, "message", "mensagem", "erro", "error");
                if (!m.isEmpty()) return m;
            }
            if (code == 401 || code == 403) return "Sessão expirada. Entre de novo.";
            if (code == 0) return "Sem conexão com o Painel. Confira a internet e o endereço.";
            return "O Painel respondeu com erro (" + code + "). Tente de novo.";
        }
    }

    public Result call(String route, JSONObject body, boolean post) {
        Result r = new Result();
        HttpURLConnection con = null;
        try {
            JSONObject b = body == null ? new JSONObject() : body;
            if (!token().isEmpty() && !b.has("token")) b.put("token", token());
            if (!baseId().isEmpty() && !b.has("base")) {
                try { b.put("base", Long.parseLong(baseId())); }
                catch (Exception e) { b.put("base", baseId()); }
            }
            String u = url(route);
            if (!post) {
                // GET: parâmetros simples também na query
                StringBuilder q = new StringBuilder();
                java.util.Iterator<String> it = b.keys();
                while (it.hasNext()) {
                    String k = it.next(); Object v = b.opt(k);
                    if (v instanceof JSONObject || v instanceof JSONArray) continue;
                    if (k.equals("token") || k.equals("base")) continue;
                    q.append("&").append(URLEncoder.encode(k, "UTF-8")).append("=")
                     .append(URLEncoder.encode(String.valueOf(v), "UTF-8"));
                }
                u += q.toString();
            }
            con = (HttpURLConnection) new URL(u).openConnection();
            con.setConnectTimeout(15000); con.setReadTimeout(30000);
            con.setRequestProperty("Accept", "application/json");
            con.setRequestProperty("User-Agent", "MasterEntregas/1.3.3 Android");
            if (post) {
                con.setRequestMethod("POST"); con.setDoOutput(true);
                con.setRequestProperty("Content-Type", "application/json; charset=utf-8");
                byte[] bytes = b.toString().getBytes(StandardCharsets.UTF_8);
                con.setFixedLengthStreamingMode(bytes.length);
                OutputStream os = con.getOutputStream(); os.write(bytes); os.close();
            } else con.setRequestMethod("GET");
            r.code = con.getResponseCode();
            InputStream in = r.code >= 400 ? con.getErrorStream() : con.getInputStream();
            if (in != null) {
                BufferedReader br = new BufferedReader(new InputStreamReader(in, StandardCharsets.UTF_8));
                StringBuilder sb = new StringBuilder(); String line;
                while ((line = br.readLine()) != null) sb.append(line);
                r.raw = sb.toString(); br.close();
            }
            String raw = r.raw.trim();
            int i = raw.indexOf('{');
            if (i > 0) raw = raw.substring(i);
            if (raw.startsWith("{")) r.json = new JSONObject(raw);
            else if (raw.startsWith("[")) { r.json = new JSONObject(); r.json.put("items", new JSONArray(raw)); }
            else r.json = new JSONObject();
            if (r.code >= 200 && r.code < 300 && r.json.has("ok") && !r.json.optBoolean("ok", true)) {
                // ok:false com HTTP 200 continua sendo erro de negócio
            }
        } catch (Exception e) {
            r.code = 0; r.json = new JSONObject();
            try { r.json.put("message", "Sem conexão com o Painel. Confira a internet e o endereço."); } catch (Exception ignored) {}
        } finally { if (con != null) con.disconnect(); }
        return r;
    }

    // ---------- leitura tolerante de campos (backend em paralelo) ----------
    public static String first(JSONObject o, String... keys) {
        if (o == null) return "";
        for (String k : keys) {
            if (o.has(k) && !o.isNull(k)) {
                String v = String.valueOf(o.opt(k)).trim();
                if (!v.isEmpty() && !"null".equals(v)) return v;
            }
        }
        return "";
    }
    public static JSONObject obj(JSONObject o, String... keys) {
        if (o == null) return null;
        for (String k : keys) { JSONObject v = o.optJSONObject(k); if (v != null) return v; }
        return null;
    }
    public static JSONArray arr(JSONObject o, String... keys) {
        if (o == null) return null;
        for (String k : keys) { JSONArray v = o.optJSONArray(k); if (v != null) return v; }
        JSONObject d = obj(o, "data", "resultado");
        if (d != null) for (String k : keys) { JSONArray v = d.optJSONArray(k); if (v != null) return v; }
        return null;
    }
    /** Desembrulha {data:{...}} quando presente. */
    public static JSONObject data(JSONObject o) {
        if (o == null) return new JSONObject();
        JSONObject d = obj(o, "data", "resultado");
        return d != null ? d : o;
    }
    /** Dinheiro: prefere *_centavos (inteiro); senão valor decimal só p/ exibição. Nunca calcula ganho. */
    public static long centavos(JSONObject o, String centKey, String... decKeys) {
        if (o == null) return Long.MIN_VALUE;
        if (o.has(centKey) && !o.isNull(centKey)) {
            try { return Math.round(o.optDouble(centKey)); } catch (Exception ignored) {}
        }
        for (String k : decKeys) {
            if (o.has(k) && !o.isNull(k)) {
                String s = String.valueOf(o.opt(k)).trim().replace("R$", "").trim();
                try {
                    if (s.contains(",") && s.contains(".")) s = s.replace(".", "").replace(",", ".");
                    else if (s.contains(",")) s = s.replace(",", ".");
                    return Math.round(Double.parseDouble(s) * 100.0);
                } catch (Exception ignored) {}
            }
        }
        return Long.MIN_VALUE;
    }
    /** Valor do entregador: respeita o olhinho (oculto = "R$ ••••", sem
     *  vazar nem o sinal). É o caminho padrão de TODA exibição. */
    public static String brl(long cent) {
        if (cent == Long.MIN_VALUE) return "—";
        return ocultarCache ? MASCARA : brlVisivel(cent);
    }
    /** Valor SEM máscara. Só p/ o que será cobrado do cliente ainda não
     *  pago (total a cobrar, troco, recebido, Pix de cobrança) e p/ texto
     *  enviado à loja/comprovante compartilhado pelo próprio entregador
     *  (não é exibição na tela; no chat a exibição mascara de novo). */
    public static String brlVisivel(long cent) {
        if (cent == Long.MIN_VALUE) return "—";
        boolean neg = cent < 0; long a = Math.abs(cent);
        String reais = String.format(Locale.forLanguageTag("pt-BR"), "%,d", a / 100).replace(",", ".");
        return (neg ? "-R$ " : "R$ ") + reais + String.format(Locale.US, ",%02d", a % 100);
    }
    public static String money(JSONObject o, String centKey, String... decKeys) {
        return brl(centavos(o, centKey, decKeys));
    }
    public static String moneyVisivel(JSONObject o, String centKey, String... decKeys) {
        return brlVisivel(centavos(o, centKey, decKeys));
    }
}
