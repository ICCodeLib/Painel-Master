package br.com.painelmaster.entregador;

import android.content.Context;
import android.content.SharedPreferences;
import android.net.Uri;
import android.util.Base64;

import org.json.JSONObject;

import java.io.BufferedReader;
import java.io.InputStream;
import java.io.InputStreamReader;
import java.io.OutputStream;
import java.net.HttpURLConnection;
import java.net.URL;
import java.net.URLEncoder;
import java.nio.charset.StandardCharsets;
import java.security.MessageDigest;
import java.security.SecureRandom;

/**
 * Login Google de verdade no APK + backup do Meu bolso no Drive, sem
 * biblioteca externa: OAuth 2.0 Authorization Code + PKCE aberto na
 * janela do navegador (Custom Tab/browser do aparelho) e retorno pelo
 * redirect próprio do app (intent-filter no AndroidManifest).
 *
 * Escopos: openid/e-mail/perfil (só p/ mostrar qual conta vinculou) +
 * drive.appdata — pasta oculta do app no Drive do entregador; o app não
 * enxerga nenhum outro arquivo dele. Tokens ficam SÓ neste aparelho,
 * criptografados (Seguranca/AndroidKeyStore); nada vai p/ a loja/Painel.
 *
 * O que depende do Edgar (não dá p/ inventar no código): um projeto no
 * Google Cloud com tela de consentimento e um OAuth Client ID do tipo
 * Android vinculado ao pacote br.com.painelmaster.entregador e ao SHA-1
 * da chave que assina o APK distribuído. O Client ID é configurável:
 * constante abaixo, campo na tela de backup ou config do Painel
 * (google_client_id). Sem Client ID, o botão avisa curto e não abre
 * janela nenhuma — o backup por seletor de arquivos (Drive) segue igual.
 */
public final class BackupGoogle {
    private BackupGoogle() {}

    /** Client ID padrão embutido (vazio = usar o configurado no aparelho/Painel). */
    public static final String CLIENT_ID_GOOGLE = "";
    public static final String REDIRECT_URI =
        "br.com.painelmaster.entregador://oauth2redirect";
    public static final String ESCOPOS =
        "openid email profile https://www.googleapis.com/auth/drive.appdata";
    public static final String ARQUIVO_BACKUP = "master-entregas-meu-bolso.json";

    private static final String PREF_CLIENT_ID = "google_client_id";
    private static final String PREF_VERIFIER = "google_pkce_verifier";
    private static final String PREF_STATE = "google_oauth_state";
    private static final String PREF_EMAIL = "google_email";
    private static final String PREF_NOME = "google_nome";
    private static final String PREF_EXPIRA = "google_token_expira_em";
    private static final String SEG_ACCESS = "google_access_token";
    private static final String SEG_REFRESH = "google_refresh_token";

    private static SharedPreferences prefs(Context c) {
        return c.getSharedPreferences(Api.PREFS, Context.MODE_PRIVATE);
    }

    public static String clientId(Context c) {
        String id = prefs(c).getString(PREF_CLIENT_ID, "").trim();
        if (!id.isEmpty()) return id;
        return CLIENT_ID_GOOGLE == null ? "" : CLIENT_ID_GOOGLE.trim();
    }

    public static void definirClientId(Context c, String id) {
        prefs(c).edit().putString(PREF_CLIENT_ID,
            id == null ? "" : id.trim()).apply();
    }

    public static boolean configurado(Context c) {
        return !clientId(c).isEmpty();
    }

    public static boolean vinculado(Context c) {
        return Seguranca.temSegredo(c, SEG_REFRESH)
            || Seguranca.temSegredo(c, SEG_ACCESS);
    }

    public static String email(Context c) {
        return prefs(c).getString(PREF_EMAIL, "");
    }

    public static String nome(Context c) {
        return prefs(c).getString(PREF_NOME, "");
    }

    private static String aleatorio(int bytes) {
        byte[] b = new byte[bytes];
        new SecureRandom().nextBytes(b);
        return Base64.encodeToString(b,
            Base64.URL_SAFE | Base64.NO_WRAP | Base64.NO_PADDING);
    }

    /**
     * Monta a URL de autorização do Google e guarda verifier/state p/
     * conferir no retorno. Quem chama abre no navegador/Custom Tab.
     */
    public static String urlAutorizacao(Context c) throws Exception {
        String verifier = aleatorio(48);
        String state = aleatorio(24);
        byte[] hash = MessageDigest.getInstance("SHA-256")
            .digest(verifier.getBytes(StandardCharsets.US_ASCII));
        String challenge = Base64.encodeToString(hash,
            Base64.URL_SAFE | Base64.NO_WRAP | Base64.NO_PADDING);
        prefs(c).edit().putString(PREF_VERIFIER, verifier)
            .putString(PREF_STATE, state).apply();
        return "https://accounts.google.com/o/oauth2/v2/auth"
            + "?client_id=" + URLEncoder.encode(clientId(c), "UTF-8")
            + "&redirect_uri=" + URLEncoder.encode(REDIRECT_URI, "UTF-8")
            + "&response_type=code"
            + "&scope=" + URLEncoder.encode(ESCOPOS, "UTF-8")
            + "&code_challenge=" + URLEncoder.encode(challenge, "UTF-8")
            + "&code_challenge_method=S256"
            + "&state=" + URLEncoder.encode(state, "UTF-8")
            + "&access_type=offline"
            + "&prompt=" + URLEncoder.encode("select_account consent", "UTF-8");
    }

    /** O retorno do navegador é o redirect do login Google? */
    public static boolean ehRedirect(Uri uri) {
        return uri != null
            && "br.com.painelmaster.entregador".equals(uri.getScheme())
            && "oauth2redirect".equals(uri.getHost());
    }

    /**
     * Troca o código do redirect por tokens (PKCE, sem client_secret:
     * cliente público de app instalado). Roda em thread de fundo.
     * Erro = Exception com mensagem curta em pt-BR.
     */
    public static void concluirLogin(Context c, Uri uri) throws Exception {
        String erro = uri.getQueryParameter("error");
        if (erro != null && !erro.isEmpty())
            throw new Exception("Login Google cancelado ou recusado.");
        String state = uri.getQueryParameter("state");
        String esperado = prefs(c).getString(PREF_STATE, "");
        if (esperado.isEmpty() || !esperado.equals(state))
            throw new Exception("Retorno do Google não confere. Tente vincular de novo.");
        String code = uri.getQueryParameter("code");
        if (code == null || code.isEmpty())
            throw new Exception("O Google não devolveu o código. Tente de novo.");
        String verifier = prefs(c).getString(PREF_VERIFIER, "");
        JSONObject tok = postForm("https://oauth2.googleapis.com/token",
            "client_id=" + enc(clientId(c))
                + "&code=" + enc(code)
                + "&code_verifier=" + enc(verifier)
                + "&grant_type=authorization_code"
                + "&redirect_uri=" + enc(REDIRECT_URI));
        guardarTokens(c, tok);
        prefs(c).edit().remove(PREF_VERIFIER).remove(PREF_STATE).apply();
        try {
            JSONObject eu = getJson(
                "https://openidconnect.googleapis.com/v1/userinfo",
                accessTokenValido(c));
            prefs(c).edit()
                .putString(PREF_EMAIL, eu.optString("email", ""))
                .putString(PREF_NOME, eu.optString("name", ""))
                .apply();
        } catch (Exception ignored) {}
    }

    private static void guardarTokens(Context c, JSONObject tok) throws Exception {
        String access = tok.optString("access_token", "");
        if (access.isEmpty())
            throw new Exception("O Google não liberou o acesso. Tente de novo.");
        Seguranca.guardarSegredo(c, SEG_ACCESS, access);
        String refresh = tok.optString("refresh_token", "");
        if (!refresh.isEmpty()) Seguranca.guardarSegredo(c, SEG_REFRESH, refresh);
        long expira = System.currentTimeMillis()
            + Math.max(60, tok.optLong("expires_in", 3600)) * 1000L;
        prefs(c).edit().putLong(PREF_EXPIRA, expira).apply();
    }

    /** Access token válido, renovando pelo refresh quando vencido. */
    public static String accessTokenValido(Context c) throws Exception {
        String access = Seguranca.lerSegredo(c, SEG_ACCESS);
        long expira = prefs(c).getLong(PREF_EXPIRA, 0);
        if (!access.isEmpty()
                && System.currentTimeMillis() < expira - 60000) return access;
        String refresh = Seguranca.lerSegredo(c, SEG_REFRESH);
        if (refresh.isEmpty()) {
            if (!access.isEmpty()) return access;
            throw new Exception("Vincule sua conta Google primeiro.");
        }
        JSONObject tok = postForm("https://oauth2.googleapis.com/token",
            "client_id=" + enc(clientId(c))
                + "&refresh_token=" + enc(refresh)
                + "&grant_type=refresh_token");
        guardarTokens(c, tok);
        return Seguranca.lerSegredo(c, SEG_ACCESS);
    }

    /** Desvincula: revoga no Google (melhor esforço) e apaga do aparelho. */
    public static void desvincular(Context c) {
        String token = Seguranca.lerSegredo(c, SEG_REFRESH);
        if (token.isEmpty()) token = Seguranca.lerSegredo(c, SEG_ACCESS);
        if (!token.isEmpty()) {
            try {
                postForm("https://oauth2.googleapis.com/revoke",
                    "token=" + enc(token));
            } catch (Exception ignored) {}
        }
        Seguranca.apagarSegredo(c, SEG_ACCESS);
        Seguranca.apagarSegredo(c, SEG_REFRESH);
        prefs(c).edit().remove(PREF_EMAIL).remove(PREF_NOME)
            .remove(PREF_EXPIRA).remove(PREF_VERIFIER).remove(PREF_STATE)
            .apply();
    }

    // ---------- Drive appDataFolder (pasta oculta do app) ----------
    private static String buscarArquivoId(Context c) throws Exception {
        String q = URLEncoder.encode(
            "name='" + ARQUIVO_BACKUP + "' and trashed=false", "UTF-8");
        JSONObject r = getJson("https://www.googleapis.com/drive/v3/files"
            + "?spaces=appDataFolder&fields=files(id,name,modifiedTime)"
            + "&q=" + q, accessTokenValido(c));
        org.json.JSONArray files = r.optJSONArray("files");
        if (files != null && files.length() > 0)
            return files.optJSONObject(0).optString("id", "");
        return "";
    }

    /** Salva o JSON do Meu bolso no Drive do entregador (cria ou atualiza). */
    public static void salvarBackup(Context c, String json) throws Exception {
        String token = accessTokenValido(c);
        String id = buscarArquivoId(c);
        byte[] corpo = json.getBytes(StandardCharsets.UTF_8);
        if (!id.isEmpty()) {
            http("PATCH",
                "https://www.googleapis.com/upload/drive/v3/files/" + id
                    + "?uploadType=media",
                token, "application/json; charset=utf-8", corpo);
            return;
        }
        String boundary = "master-entregas-" + aleatorio(12);
        String meta = "{\"name\":\"" + ARQUIVO_BACKUP
            + "\",\"parents\":[\"appDataFolder\"]}";
        StringBuilder sb = new StringBuilder();
        sb.append("--").append(boundary).append("\r\n")
            .append("Content-Type: application/json; charset=UTF-8\r\n\r\n")
            .append(meta).append("\r\n")
            .append("--").append(boundary).append("\r\n")
            .append("Content-Type: application/json; charset=UTF-8\r\n\r\n")
            .append(json).append("\r\n")
            .append("--").append(boundary).append("--");
        http("POST",
            "https://www.googleapis.com/upload/drive/v3/files"
                + "?uploadType=multipart",
            token, "multipart/related; boundary=" + boundary,
            sb.toString().getBytes(StandardCharsets.UTF_8));
    }

    /** Lê o JSON do Meu bolso do Drive ("" se ainda não houver backup). */
    public static String lerBackup(Context c) throws Exception {
        String id = buscarArquivoId(c);
        if (id.isEmpty()) return "";
        return http("GET",
            "https://www.googleapis.com/drive/v3/files/" + id + "?alt=media",
            accessTokenValido(c), null, null);
    }

    // ---------- HTTP mínimo ----------
    private static String enc(String v) throws Exception {
        return URLEncoder.encode(v == null ? "" : v, "UTF-8");
    }

    private static JSONObject postForm(String url, String form) throws Exception {
        String raw = http("POST", url, null,
            "application/x-www-form-urlencoded",
            form.getBytes(StandardCharsets.UTF_8));
        return new JSONObject(raw);
    }

    private static JSONObject getJson(String url, String token) throws Exception {
        return new JSONObject(http("GET", url, token, null, null));
    }

    private static String http(String metodo, String url, String token,
                               String contentType, byte[] corpo) throws Exception {
        HttpURLConnection con = null;
        try {
            con = (HttpURLConnection) new URL(url).openConnection();
            con.setRequestMethod(metodo);
            con.setConnectTimeout(20000);
            con.setReadTimeout(60000);
            con.setRequestProperty("Accept", "application/json");
            if (token != null && !token.isEmpty())
                con.setRequestProperty("Authorization", "Bearer " + token);
            if (corpo != null) {
                con.setDoOutput(true);
                if (contentType != null)
                    con.setRequestProperty("Content-Type", contentType);
                con.setFixedLengthStreamingMode(corpo.length);
                OutputStream out = con.getOutputStream();
                out.write(corpo);
                out.close();
            }
            int code = con.getResponseCode();
            InputStream in = code >= 400 ? con.getErrorStream()
                : con.getInputStream();
            StringBuilder sb = new StringBuilder();
            if (in != null) {
                BufferedReader br = new BufferedReader(
                    new InputStreamReader(in, StandardCharsets.UTF_8));
                String linha;
                while ((linha = br.readLine()) != null) sb.append(linha);
                br.close();
            }
            if (code < 200 || code >= 300) {
                String detalhe = "";
                try {
                    JSONObject e = new JSONObject(sb.toString());
                    JSONObject err = e.optJSONObject("error");
                    detalhe = err != null
                        ? err.optString("message", err.optString("status", ""))
                        : e.optString("error_description",
                            e.optString("error", ""));
                } catch (Exception ignored) {}
                if (code == 401 || code == 403)
                    throw new Exception("Acesso ao Google vencido ou recusado. "
                        + "Vincule a conta de novo.");
                throw new Exception("Google respondeu com erro (" + code + ")"
                    + (detalhe.isEmpty() ? "." : ": " + detalhe));
            }
            return sb.toString();
        } catch (java.io.IOException e) {
            throw new Exception("Sem conexão com o Google. Confira a internet.");
        } finally {
            if (con != null) con.disconnect();
        }
    }
}
