package br.com.painelmaster.entregador;

import android.Manifest;
import android.app.Activity;
import android.app.AlertDialog;
import android.app.NotificationChannel;
import android.app.NotificationManager;
import android.app.PendingIntent;
import android.content.ClipData;
import android.content.ClipboardManager;
import android.content.Context;
import android.content.Intent;
import android.content.SharedPreferences;
import android.content.pm.PackageManager;
import android.content.res.Configuration;
import android.graphics.Bitmap;
import android.graphics.BitmapFactory;
import android.graphics.Canvas;
import android.graphics.Color;
import android.graphics.Paint;
import android.graphics.Outline;
import android.graphics.RectF;
import android.graphics.ColorMatrix;
import android.graphics.ColorMatrixColorFilter;
import android.graphics.LinearGradient;
import android.graphics.Shader;
import android.graphics.Path;
import android.graphics.Typeface;
import android.graphics.drawable.GradientDrawable;
import android.media.AudioAttributes;
import android.media.MediaPlayer;
import android.media.RingtoneManager;
import android.net.ConnectivityManager;
import android.net.NetworkInfo;
import android.net.Uri;
import android.os.Build;
import android.os.Bundle;
import android.os.Handler;
import android.os.Looper;
import android.os.VibrationEffect;
import android.os.Vibrator;
import android.provider.MediaStore;
import android.provider.Settings;
import android.text.InputType;
import android.text.method.PasswordTransformationMethod;
import android.util.Base64;
import android.view.Gravity;
import android.view.MotionEvent;
import android.view.ViewOutlineProvider;
import android.view.animation.OvershootInterpolator;
import android.content.res.ColorStateList;
import java.io.File;
import android.view.View;
import android.view.ViewGroup;
import android.widget.Button;
import android.widget.CheckBox;
import android.widget.EditText;
import android.widget.FrameLayout;
import android.widget.ImageView;
import android.widget.LinearLayout;
import android.widget.ProgressBar;
import android.widget.ScrollView;
import android.widget.Switch;
import android.widget.TextView;
import android.widget.Toast;
import org.json.JSONArray;
import org.json.JSONObject;
import java.io.ByteArrayOutputStream;
import java.io.OutputStream;
import java.io.InputStream;
import java.text.SimpleDateFormat;
import java.util.ArrayList;
import java.util.Date;
import java.util.HashMap;
import java.util.List;
import java.util.Locale;
import java.util.Map;
import java.util.UUID;
import java.util.concurrent.Executors;

/**
 * Master Entregas — app do entregador (nativo Java — ambiente sem Flutter).
 * APK baixado pelo sistema vem identificado (par no APK Signing Block, ver
 * ApkIdentidade): pula a configuração de servidor/loja e o login é pelo
 * código de acesso. APK genérico mantém a configuração manual como reserva.
 * 18 telas T01–T18 numa Activity, telas programáticas, botões 56dp, pt-BR.
 * Servidor é a fonte da verdade: app não calcula ganho nem marca Pix como pago.
 */
public class MainActivity extends Activity {
    // telas
    static final String S_SPLASH="splash", S_SERVIDOR="servidor", S_LOGIN="login", S_RECUPERAR="recuperar",
        S_CADASTRO="cadastro", S_DOCS="documentos", S_ANALISE="analise", S_PERMISSOES="permissoes",
        S_INICIO="inicio", S_OFERTA="oferta", S_COLETA="coleta", S_ENTREGA="entrega", S_COBRANCA="cobranca",
        S_COMPROVACAO="comprovacao", S_RESUMO="resumo", S_HISTORICO="historico", S_GANHOS="ganhos",
        S_CHAT="chat", S_OCORRENCIA="ocorrencia", S_PERFIL="perfil",
        S_ROTA="rota_sugerida", S_TROCO="troco", S_FINALIZAR="finalizar",
        S_PESSOAL="pessoal", S_PESSOAL_FORM="pessoal_form", S_PESSOAL_LISTA="pessoal_lista",
        S_COMBUSTIVEL="combustivel", S_BACKUP="backup_pessoal",
        S_VALE="vale", S_VALE_PEDIR="vale_pedir", S_PRIVACIDADE="privacidade";

    Api api; Store store; SharedPreferences prefs; PessoalDb pessoal;
    final Handler ui = new Handler(Looper.getMainLooper());
    final java.util.concurrent.ExecutorService exec = Executors.newFixedThreadPool(3);

    String screen = S_SPLASH;
    JSONObject config = new JSONObject(), perfil = new JSONObject();
    JSONObject corrida = null;      // corrida ativa
    JSONObject oferta = null;       // corrida ofertada (T08)
    JSONObject resumo = null;
    JSONArray historico = null, mensagens = null;
    JSONObject valores = null;
    boolean online = false, carregando = false;
    String erroTela = "", aviso = "";
    String seenOfferId = "";
    int countdown = 0;
    // cobrança/comprovação em andamento
    String payForma = "", payTrocoPara = "", payCartaoTipo = "credito", payCartaoCodigo = "";
    String proofCodigo = "", proofFotoB64 = "", proofAssinaturaB64 = "";
    final Map<String,String> docFotos = new HashMap<>(); // tipo -> base64
    String fotoAlvo = ""; // selfie | doc:<tipo> | comprovacao | ocorrencia
    String ocorrenciaFotoB64 = "";
    String motivoDevolucaoPendente = "";
    SignatureView assinaturaView;
    JSONObject identidade = null; // JSON gravado no APK pelo sistema (null = APK genérico)
    boolean loginAlt = false;     // login alternativo celular/e-mail + senha
    String privacidadeVolta = S_PERFIL; // de onde abriu a política (voltar)
    // rota sugerida / troco / finalização rápida
    JSONArray rotaParadas = null; String rotaId = "", rotaFonte = "", rotaErro = "";
    boolean rotaAceita = false, rotaCarregando = false;
    String pendenteAposTroco = ""; // coletado | iniciar
    boolean pixConfirmado = false, mostrarAssinatura = false;
    // pagamento genérico (Pix/provedor vindo do Painel, ver Pagamentos.java)
    String payOpcaoId = "";
    boolean verificandoPagamento = false;
    JSONObject pagamentoAtualizado = null; String pagamentoAtualizadoCorridaId = "";
    final Map<String, Bitmap> qrUrlCache = new HashMap<>();
    final Map<String, Boolean> qrUrlBuscando = new HashMap<>();
    String ultimoResumoInfo = "";
    // "Meu bolso" (pessoal, só neste aparelho)
    String pessoalPeriodo = "mes", pessoalFiltroLista = "";
    long pessoalEditId = 0, abastEditId = 0;
    String formTipo = PessoalDb.TIPO_GANHO, formCategoria = "", formValor = "", formData = "",
        formDescricao = "", formKm = ""; boolean formRecebido = true;
    String abData = "", abOdometro = "", abLitros = "", abValor = "", abObs = "";
    boolean abTanqueCheio = true; String calcResultado = "";
    String exportTipoPendente = "json"; JSONObject importPendente = null;
    boolean ultimoGanhoAnotado = false; long ultimoGanhoCent = 0;
    JSONObject valeAtual = null; JSONArray valesLista = null;
    String valePedidoValor = "", valePedidoMotivo = "", valePedidoForma = "dinheiro";
    String chatRascunho = ""; boolean chatAtualizando = false;
    // clima da inicial (rota clima = entregas/app/clima no Painel; cache local)
    JSONObject clima = null; boolean climaBuscando = false;
    JSONArray disponiveis = null; // fila.disponiveis: aguardando sem entregador
    JSONArray filaEntregas = null; // fila.fila: entregas da rota (paradas)
    String entregaAtualId = "";   // atual/próxima selecionada na rota
    String aceitarVolta = ""; // tela p/ voltar se o aceite falhar
    long configBuscadaEm = 0; boolean configBuscando = false;

    LinearLayout root, content, bottomNav;
    TextView offlineBar, statusBar;

    // ---------- tema ----------
    boolean dark() {
        String t = prefs.getString("tema", "sistema");
        if ("escuro".equals(t)) return true;
        if ("claro".equals(t)) return false;
        return (getResources().getConfiguration().uiMode & Configuration.UI_MODE_NIGHT_MASK)
            == Configuration.UI_MODE_NIGHT_YES;
    }
    /** Cor crua da marca (config da loja). Não usar direto em texto/botão:
     *  laranja puro tem contraste ruim e dominava as telas. Use accent()
     *  (texto/ícone, tom suavizado) e primary() (fundo de botão principal). */
    int brandRaw() {
        String c = Api.first(config, "cor_primaria", "cor", "cor_principal", "marca_cor", "brand_color");
        JSONObject m = Api.obj(config, "marca", "brand", "loja");
        if (c.isEmpty() && m != null) c = Api.first(m, "cor", "cor_principal", "color");
        try { if (!c.isEmpty()) return Color.parseColor(c.startsWith("#") ? c : "#" + c); } catch (Exception ignored) {}
        return Color.parseColor("#FF6A00");
    }
    /** Empresa para quem o entregador entrega: a do APK identificado manda;
     *  senão a que a config do Painel informar; senão o nome do app. */
    String brandName() {
        String n = identidade != null ? Api.first(identidade, "empresa_nome", "empresa", "loja_nome") : "";
        if (n.isEmpty()) n = Api.first(config, "nome", "marca_nome", "app_nome", "loja_nome", "empresa_nome");
        JSONObject m = Api.obj(config, "marca", "brand", "loja");
        if (n.isEmpty() && m != null) n = Api.first(m, "nome", "name");
        return n.isEmpty() ? "Master Entregas" : n;
    }
    boolean apkIdentificado() { return identidade != null; }
    String desenvolvedor() {
        String d = identidade != null ? Api.first(identidade, "desenvolvedor", "developer") : "";
        return d.isEmpty() ? "Edgar Meireles" : d;
    }
    /** Lê a identidade gravada no próprio APK e aplica painel/base sem pedir
     *  nada ao entregador. Se a loja mudou, a sessão antiga não serve. */
    void aplicarIdentidadeApk() {
        try {
            String json = ApkIdentidade.lerJson(new File(getApplicationInfo().sourceDir));
            if (json == null) return;
            JSONObject id = new JSONObject(json);
            String painel = Api.normalizePainel(Api.first(id, "painel_url", "painel", "url"));
            if (painel.isEmpty()) return;
            String base = Api.first(id, "base_id", "base", "loja_id");
            boolean mudouLoja = !painel.equals(Api.normalizePainel(api.painel()))
                || !base.equals(api.baseId());
            identidade = id;
            SharedPreferences.Editor e = prefs.edit()
                .putString("painel_url", painel).putString("base_id", base)
                .putString("empresa_nome", Api.first(id, "empresa_nome", "empresa", "loja_nome"))
                .putString("desenvolvedor", Api.first(id, "desenvolvedor", "developer"));
            if (mudouLoja) {
                e.remove("token").remove("corrida_ativa").remove("corrida_id")
                 .remove("vale_json").remove("sem_vinculo")
                 .putBoolean("online", false);
                online = false; corrida = null; oferta = null;
            }
            e.apply();
        } catch (Exception ignored) { identidade = null; }
    }
    // Claro limpo: fundo cinza bem claro, cartões brancos, texto quase preto.
    // Escuro neutro: cinzas fechados, sem banho de laranja; a marca entra só
    // como acento discreto (accent/primary) e no ícone.
    /** Offline (logado, com vínculo): app inteiro mais escuro/apagado.
     *  Online: cores cheias e botões relevantes coloridos. */
    boolean apagadoOffline() {
        return loggedIn() && !semVinculo() && !online
            && !screen.equals(S_LOGIN) && !screen.equals(S_SPLASH)
            && !screen.equals(S_SERVIDOR) && !screen.equals(S_CADASTRO);
    }
    int apagar(int cor, float f) {
        return apagadoOffline() ? misturar(cor, Color.parseColor("#0B0C0E"), f) : cor;
    }
    int bg() { return apagar(dark() ? Color.parseColor("#101214") : Color.parseColor("#F6F7F9"), 0.45f); }
    int surface() { return apagar(dark() ? Color.parseColor("#1A1D21") : Color.WHITE, 0.38f); }
    int surfaceMuted() { return apagar(dark() ? Color.parseColor("#22262C") : Color.parseColor("#ECEEF2"), 0.38f); }
    int inputBg() { return apagar(dark() ? Color.parseColor("#22262C") : Color.WHITE, 0.30f); }
    int textColor() { return apagar(dark() ? Color.parseColor("#F2F4F7") : Color.parseColor("#171A21"), 0.25f); }
    int muted() { return apagar(dark() ? Color.parseColor("#A8B0BC") : Color.parseColor("#5B6472"), 0.20f); }
    int border() { return apagar(dark() ? Color.parseColor("#2E333B") : Color.parseColor("#D9DEE6"), 0.35f); }
    // cores de significado p/ TEXTO (contraste >= 4,5:1 nos dois temas)
    int verde() { return dark() ? Color.parseColor("#4ADE80") : Color.parseColor("#15803D"); }
    int vermelho() { return dark() ? Color.parseColor("#F87171") : Color.parseColor("#B91C1C"); }
    int amarelo() { return dark() ? Color.parseColor("#FBBF24") : Color.parseColor("#92400E"); }
    int azul() { return dark() ? Color.parseColor("#60A5FA") : Color.parseColor("#1D4ED8"); }
    // fundos de botão de significado (texto branco legível nos dois temas)
    int verdeBtn() { return apagar(Color.parseColor("#15803D"), 0.45f); }
    int vermelhoBtn() { return apagar(Color.parseColor("#B91C1C"), 0.45f); }
    /** Acento discreto: marca suavizada (escuro: mistura c/ cinza claro) e
     *  ajustada até contraste 4,5:1 sobre o cartão. */
    int accent() {
        if (apagadoOffline()) return misturar(brandRaw(), Color.parseColor("#6B7280"), 0.75f);
        if (dark()) {
            int suave = misturar(brandRaw(), Color.parseColor("#CBD5E1"), 0.38f);
            return clarearAte(suave, surface(), 4.5);
        }
        return escurecerAte(brandRaw(), bg(), 4.5); // fundo é o caso mais apertado no claro
    }
    /** Fundo do botão principal: marca escurecida até o branco ler bem. */
    int primary() { return apagadoOffline() ? Color.parseColor("#3A3F47")
        : escurecerAte(brandRaw(), Color.WHITE, 4.5); }
    int accentSoft() { return misturar(surface(), accent(), dark() ? 0.28f : 0.16f); }
    static int misturar(int a, int b, float t) {
        return Color.rgb(
            Math.round(Color.red(a) + (Color.red(b) - Color.red(a)) * t),
            Math.round(Color.green(a) + (Color.green(b) - Color.green(a)) * t),
            Math.round(Color.blue(a) + (Color.blue(b) - Color.blue(a)) * t));
    }
    static double luminancia(int c) {
        double[] canais = {Color.red(c), Color.green(c), Color.blue(c)};
        double[] pesos = {0.2126, 0.7152, 0.0722};
        double l = 0;
        for (int i = 0; i < 3; i++) {
            double v = canais[i] / 255.0;
            l += pesos[i] * (v <= 0.03928 ? v / 12.92 : Math.pow((v + 0.055) / 1.055, 2.4));
        }
        return l;
    }
    static double contraste(int a, int b) {
        double la = luminancia(a), lb = luminancia(b);
        return (Math.max(la, lb) + 0.05) / (Math.min(la, lb) + 0.05);
    }
    static int escurecerAte(int cor, int fundo, double alvo) {
        int c = cor;
        for (int i = 0; i < 40 && contraste(c, fundo) < alvo; i++)
            c = Color.rgb((int) (Color.red(c) * 0.92), (int) (Color.green(c) * 0.92),
                (int) (Color.blue(c) * 0.92));
        return c;
    }
    static int clarearAte(int cor, int fundo, double alvo) {
        int c = cor;
        for (int i = 0; i < 40 && contraste(c, fundo) < alvo; i++)
            c = misturar(c, Color.WHITE, 0.12f);
        return c;
    }
    /** Texto legível sobre um fundo colorido (branco ou quase preto). */
    int onColor(int fundo) {
        return contraste(Color.WHITE, fundo) >= contraste(Color.parseColor("#171A21"), fundo)
            ? Color.WHITE : Color.parseColor("#171A21");
    }
    /** Aplica o tema do sistema (diálogos/campos) + barras do Android. */
    void aplicarTemaSistema() {
        try {
            int id = getResources().getIdentifier(dark() ? "AppThemeDark" : "AppTheme",
                "style", getPackageName());
            if (id != 0) setTheme(id);
            getWindow().setStatusBarColor(bg());
            getWindow().setNavigationBarColor(surface());
            int flags = getWindow().getDecorView().getSystemUiVisibility();
            int claros = View.SYSTEM_UI_FLAG_LIGHT_STATUS_BAR
                | View.SYSTEM_UI_FLAG_LIGHT_NAVIGATION_BAR;
            if (!dark()) flags |= claros; else flags &= ~claros;
            getWindow().getDecorView().setSystemUiVisibility(flags);
        } catch (Exception ignored) {}
    }
    int dp(int v) { return Math.round(v * getResources().getDisplayMetrics().density); }

    @Override protected void onCreate(Bundle b) {
        super.onCreate(b);
        api = new Api(this); store = new Store(this); prefs = api.prefs();
        pessoal = new PessoalDb(this);
        online = prefs.getBoolean("online", false);
        try { config = normalizarConfig(new JSONObject(prefs.getString("config_json", "{}"))); } catch (Exception ignored) {}
        try { perfil = normalizarPerfil(new JSONObject(prefs.getString("perfil_json", "{}"))); } catch (Exception ignored) {}
        try {
            String cj = prefs.getString("clima_json", "");
            if (!cj.isEmpty()) clima = new JSONObject(cj);
        } catch (Exception ignored) {}
        String ativa = prefs.getString("corrida_ativa", "");
        if (!ativa.isEmpty()) try { corrida = new JSONObject(ativa); } catch (Exception ignored) {}
        try {
            String fj = prefs.getString("fila_json", "");
            if (!fj.isEmpty()) filaEntregas = new JSONArray(fj);
            entregaAtualId = corrida != null ? corridaId(corrida) : "";
        } catch (Exception ignored) {}
        try { String vj = prefs.getString("vale_json", "");
            if (!vj.isEmpty()) valeAtual = new JSONObject(vj); } catch (Exception ignored) {}
        aplicarIdentidadeApk(); // APK identificado: servidor/loja automáticos
        garantirCanaisNotificacao(); // sons distintos: corrida x mensagem da loja
        aplicarTemaSistema();
        buildShell();
        render(S_SPLASH);
        ui.postDelayed(this::boot, 1800); // T01 abertura animada, depois segue o fluxo
        startLoops();
    }
    @Override protected void onResume() {
        super.onResume(); updateOfflineBar();
        if (online && loggedIn() && !semVinculo()) {
            LocationService.start(this);
            AvisosService.start(this); // avisa com app fechado enquanto online
        } else if (!online) {
            LocationService.stop(this); // offline: sem rastreio
            AvisosService.stop(this);
        }
        flushQueue();
        if (prefs != null && !api.painel().isEmpty()) atualizarConfigSePreciso(false);
        tratarAbertura(getIntent());
    }
    @Override protected void onNewIntent(Intent i) {
        super.onNewIntent(i);
        setIntent(i);
        tratarAbertura(i);
    }
    /** Toque na notificação abre direto na tela do aviso. */
    void tratarAbertura(Intent i) {
        if (i == null || prefs == null) return;
        // retorno do login Google (redirect OAuth) — vale mesmo sem
        // vínculo com a loja: Meu bolso/backup são do entregador.
        if (BackupGoogle.ehRedirect(i.getData())) {
            Uri retorno = i.getData();
            i.setData(null);
            concluirVinculoGoogle(retorno);
            return;
        }
        String abrir = i.getStringExtra("abrir");
        if (abrir == null || abrir.isEmpty()) return;
        i.removeExtra("abrir");
        if (!loggedIn() || semVinculo()) return;
        if (abrir.equals("chat")) {
            Notificacoes.cancelar(this, Notificacoes.CH_MENSAGEM);
            render(S_CHAT);
        } else if (abrir.equals("alertas")) {
            Notificacoes.cancelar(this, Notificacoes.CH_MENSAGEM);
            String aj = prefs.getString("alerta_pendente_json", "");
            prefs.edit().remove("alerta_pendente_json").apply();
            if (!aj.isEmpty() && !alertaAberto) {
                try { mostrarAlerta(new JSONObject(aj)); return; }
                catch (Exception ignored) {}
            }
            pollAlertas();
        } else if (abrir.equals("vale")) {
            Notificacoes.cancelar(this, Notificacoes.CH_VALE);
            render(S_GANHOS);
        } else if (abrir.equals("oferta")) {
            Notificacoes.cancelar(this, Notificacoes.CH_CORRIDA);
            pollFila();
        }
    }
    @Override protected void onDestroy() { ui.removeCallbacksAndMessages(null); super.onDestroy(); }

    void boot() {
        // Sem vínculo com empresa: app continua só no pessoal (Meu bolso +
        // corridas particulares), sem telas da loja e sem localização.
        if (semVinculo() && api.token().isEmpty()) {
            online = false; LocationService.stop(this); AvisosService.stop(this);
            fetchConfig(() -> render(S_PESSOAL)); return;
        }
        if (api.painel().isEmpty()) { render(S_SERVIDOR); return; }
        fetchConfig(() -> {
            if (api.token().isEmpty()) { render(S_LOGIN); return; }
            // verifica sessão / bloqueio / situação
            call("perfil", new JSONObject(), false, r -> {
                if (r.ok()) {
                    perfil = normalizarPerfil(r.json); savePerfil();
                    String sit = situacao();
                    if (semVinculoSituacao(sit)) {
                        entrarModoPessoal("Seu vínculo com a empresa foi encerrado. Fale com a central se foi engano.");
                        return;
                    }
                    if (sit.contains("pend") || sit.contains("analise") || sit.contains("análise") || sit.contains("recus")) { render(S_ANALISE); return; }
                    if (corrida != null) { render(stageScreen()); pollFila(); return; }
                    render(S_INICIO); pollFila();
                } else {
                    // sem internet: volta à corrida ativa salva, senão início
                    aviso = r.message();
                    render(corrida != null ? stageScreen() : S_INICIO);
                }
            });
        });
    }
    String situacao() {
        String s = Api.first(perfil, "situacao", "status", "aprovacao", "estado");
        JSONObject e = Api.obj(perfil, "entregador", "driver", "usuario");
        if (s.isEmpty() && e != null) s = Api.first(e, "situacao", "status", "aprovacao");
        return s.toLowerCase(Locale.ROOT);
    }
    void clearSession() {
        prefs.edit().remove("token").remove("corrida_ativa").remove("corrida_id")
            .putBoolean("online", false).apply();
        online = false; corrida = null; oferta = null;
        LocationService.stop(this);
        AvisosService.stop(this);
    }
    /** Sem vínculo com a empresa (revogado/desvinculado/bloqueado): só
     *  Meu bolso e corridas particulares. Persiste entre aberturas. */
    boolean semVinculo() { return prefs.getBoolean("sem_vinculo", false); }
    boolean semVinculoSituacao(String sit) {
        return sit.contains("bloque") || sit.contains("inativ") || sit.contains("revog")
            || sit.contains("desvincul") || sit.contains("desativ") || sit.contains("exclu");
    }
    /** 401 = sessão/vínculo caiu. 403 só quando a mensagem diz isso —
     *  403 de negócio (ex.: senha do Pix incorreta) NÃO derruba o vínculo. */
    boolean perdeuVinculo(String rota, Api.Result r) {
        if (!loggedIn() || semVinculo()) return false;
        if (rota.equals("login") || rota.equals("cadastro") || rota.equals("recuperar")
                || rota.equals("config") || rota.equals("logout")) return false;
        if (r.code == 401) return true;
        if (r.code != 403) return false;
        String m = r.message().toLowerCase(Locale.ROOT);
        return m.contains("sessão expirada") || m.contains("sessao expirada")
            || m.contains("revog") || m.contains("desvincul") || m.contains("desativad")
            || m.contains("inativ") || m.contains("bloquead") || m.contains("sem vínculo")
            || m.contains("sem vinculo") || m.contains("não está ativo")
            || m.contains("nao esta ativo");
    }
    /** Perdeu o vínculo: apaga sessão/corrida/vale/fila da loja, para a
     *  localização e cai no Meu bolso. Dados pessoais NÃO são tocados. */
    void entrarModoPessoal(String msg) {
        prefs.edit().putBoolean("sem_vinculo", true).putBoolean("online", false)
            .remove("token").remove("corrida_ativa").remove("corrida_id")
            .remove("vale_json").remove("notified_offer_id").apply();
        online = false; corrida = null; oferta = null; valores = null;
        historico = null; mensagens = null; valeAtual = null; valesLista = null;
        carregando = false; seenOfferId = "";
        LocationService.stop(this);
        AvisosService.stop(this);
        try { store.clear(); } catch (Exception ignored) {}
        try { NotificationManager nm = (NotificationManager) getSystemService(NOTIFICATION_SERVICE);
            if (nm != null) { nm.cancel(7001); nm.cancel(7002); nm.cancel(7003); nm.cancel(7004); } } catch (Exception ignored) {}
        aviso = (msg == null || msg.isEmpty() ? "Vínculo com a empresa encerrado." : msg)
            + " Seu Meu bolso e suas corridas particulares continuam aqui.";
        render(S_PESSOAL);
    }
    void savePerfil() { prefs.edit().putString("perfil_json", perfil.toString()).apply(); }
    void saveCorrida() {
        SharedPreferences.Editor e = prefs.edit();
        if (corrida == null) { e.remove("corrida_ativa").remove("corrida_id").putString("estado_corrida", ""); }
        else {
            e.putString("corrida_ativa", corrida.toString());
            e.putString("corrida_id", corridaId(corrida));
            e.putString("estado_corrida", statusOf(corrida));
        }
        e.apply();
    }
    String stageScreen() {
        String st = statusOf(corrida);
        if (st.equals("COLETADA") || st.equals("EM_ROTA") || st.equals("NO_DESTINO") || st.equals("DEVOLVENDO")) return S_ENTREGA;
        // Rota com várias paradas: coleta em lote já feita, vai
        // direto p/ iniciar esta entrega (sem repetir a coleta).
        if (filaEntregas != null && filaEntregas.length() > 1
                && (st.equals("ACEITA") || st.equals("NA_COLETA"))) return S_ENTREGA;
        return S_COLETA;
    }
    boolean iniciada(JSONObject c) {
        String st = statusOf(c);
        return st.equals("EM_ROTA") || st.equals("NO_DESTINO")
            || (c != null && c.optBoolean("iniciada", false));
    }
    /** Entregas abertas da rota (sem a concluída informada). */
    java.util.List<JSONObject> paradasAbertas(String excluirId) {
        java.util.List<JSONObject> out = new ArrayList<>();
        if (filaEntregas == null) return out;
        for (int i = 0; i < filaEntregas.length(); i++) {
            JSONObject it = filaEntregas.optJSONObject(i);
            if (it == null) continue;
            String id = corridaId(it);
            if (id.isEmpty() || id.equals(excluirId)) continue;
            String st = statusOf(it);
            if (st.equals("ENTREGUE") || st.equals("CANCELADA")
                    || st.equals("DEVOLVIDA")) continue;
            out.add(it);
        }
        return out;
    }
    void guardarFila(JSONArray fila, String atualId) {
        if (fila != null) {
            filaEntregas = fila;
            try { prefs.edit().putString("fila_json", fila.toString()).apply(); }
            catch (Exception ignored) {}
        }
        if (atualId != null && !atualId.isEmpty()) entregaAtualId = atualId;
    }
    /** Trocar manualmente a atual/próxima entre as da rota. */
    void selecionarEntrega(JSONObject alvo) {
        if (alvo == null) return;
        String id = corridaId(alvo);
        if (id.isEmpty()) return;
        // troca local na hora; servidor confirma (offline = fila)
        corrida = alvo; entregaAtualId = id; saveCorrida();
        payForma = ""; payTrocoPara = ""; payCartaoCodigo = ""; payOpcaoId = "";
        proofCodigo = ""; proofFotoB64 = ""; proofAssinaturaB64 = "";
        pixConfirmado = false; mostrarAssinatura = false; erroTela = "";
        JSONObject b = idBody(id);
        try {
            b.put("event_id", UUID.randomUUID().toString());
            b.put("occurred_at", nowIso());
        } catch (Exception ignored) {}
        putLocation(b);
        render(stageScreen());
        call("selecionar", b, true, r -> {
            if (r.ok()) {
                JSONObject d = Api.data(r.json);
                JSONObject ent = Api.obj(d, "entrega", "corrida");
                if (ent != null && corridaId(ent).equals(id)) {
                    corrida = ent; saveCorrida();
                }
                toast("Atual: " + clienteNome(corrida)
                    + (iniciada(corrida) ? " · iniciada" : " · toque INICIAR quando sair"));
                if (screen.equals(S_ENTREGA) || screen.equals(S_COLETA)
                        || screen.equals(S_ROTA) || screen.equals(S_INICIO)) rerender();
            } else if (r.code == 0) {
                store.enqueue("selecionar", b); updateOfflineBar();
                toast("Sem conexão: seleção guardada e será enviada em ordem.");
            } else {
                erroTela = r.message(); toast(r.message()); rerender();
            }
        });
    }
    static String corridaId(JSONObject c) { return c == null ? "" : Api.first(c, "id", "entrega_id", "corrida_id", "numero"); }
    /** Estado da corrida no vocabulário do app. O servidor manda
     *  status (atribuida/a_caminho/nao_entregue/entregue) + etapa_app
     *  (na_coleta/coletada/em_rota/no_destino/devolvendo); sem traduzir,
     *  a tela de entrega não reconhecia a etapa e o botão ENTREGUEI
     *  sumia. Valores já no padrão do app passam direto. */
    static String statusOf(JSONObject c) {
        if (c == null) return "";
        String etapa = Api.first(c, "etapa_app", "etapa").toUpperCase(Locale.ROOT).replace(" ", "_");
        switch (etapa) {
            case "NA_COLETA": return "NA_COLETA";
            case "COLETADA": return "COLETADA";
            case "EM_ROTA": return "EM_ROTA";
            case "NO_DESTINO": return "NO_DESTINO";
            case "DEVOLVENDO": return "DEVOLVENDO";
            case "DEVOLVIDA": return "DEVOLVIDA";
            case "ENTREGUE": return "ENTREGUE";
            default: break;
        }
        String st = Api.first(c, "status", "situacao", "estado").toUpperCase(Locale.ROOT).replace(" ", "_");
        switch (st) {
            case "A_CAMINHO": return "EM_ROTA";
            case "NAO_ENTREGUE": return "DEVOLVENDO";
            case "ATRIBUIDA":
                return Api.first(c, "aceita_em").isEmpty() ? "OFERTADA" : "ACEITA";
            case "AGUARDANDO": return "OFERTADA";
            default: return st;
        }
    }

    // ---------- shell / navegação ----------
    void buildShell() {
        aplicarTemaSistema();
        root = new LinearLayout(this); root.setOrientation(LinearLayout.VERTICAL);
        root.setBackgroundColor(bg());
        offlineBar = new TextView(this);
        offlineBar.setTextColor(Color.WHITE); offlineBar.setBackgroundColor(vermelhoBtn());
        offlineBar.setPadding(dp(16), dp(8), dp(16), dp(8)); offlineBar.setTextSize(15);
        offlineBar.setGravity(Gravity.CENTER); offlineBar.setVisibility(View.GONE);
        root.addView(offlineBar);
        ScrollView sv = new ScrollView(this); sv.setFillViewport(true);
        content = new LinearLayout(this); content.setOrientation(LinearLayout.VERTICAL);
        content.setPadding(dp(16), dp(14), dp(16), dp(28));
        sv.addView(content);
        root.addView(sv, new LinearLayout.LayoutParams(-1, 0, 1));
        statusBar = new TextView(this);
        statusBar.setTextSize(12.5f); statusBar.setGravity(Gravity.CENTER);
        statusBar.setPadding(dp(12), dp(5), dp(12), dp(5));
        statusBar.setVisibility(View.GONE);
        root.addView(statusBar);
        bottomNav = new LinearLayout(this); bottomNav.setOrientation(LinearLayout.HORIZONTAL);
        root.addView(bottomNav);
        setContentView(root);
    }
    boolean loggedIn() { return !api.token().isEmpty(); }
    boolean ehTelaPessoal() {
        return screen.equals(S_PESSOAL) || screen.equals(S_PESSOAL_FORM)
            || screen.equals(S_PESSOAL_LISTA) || screen.equals(S_COMBUSTIVEL)
            || screen.equals(S_BACKUP);
    }
    boolean showNav() {
        if (semVinculo()) return ehTelaPessoal();
        return loggedIn() && (screen.equals(S_INICIO) || screen.equals(S_OFERTA) || screen.equals(S_COLETA) || screen.equals(S_ENTREGA)
            || screen.equals(S_HISTORICO) || screen.equals(S_GANHOS) || screen.equals(S_PERFIL)
            || screen.equals(S_CHAT) || screen.equals(S_OCORRENCIA) || screen.equals(S_ROTA)
            || screen.equals(S_FINALIZAR) || screen.equals(S_PESSOAL)
            || screen.equals(S_PESSOAL_FORM) || screen.equals(S_PESSOAL_LISTA)
            || screen.equals(S_COMBUSTIVEL) || screen.equals(S_BACKUP) || screen.equals(S_VALE) || screen.equals(S_VALE_PEDIR));
    }
    void buildNav() {
        bottomNav.removeAllViews();
        if (!showNav()) { bottomNav.setVisibility(View.GONE); return; }
        bottomNav.setVisibility(View.VISIBLE);
        bottomNav.setBackgroundColor(surface());
        String[][] items = semVinculo()
            ? new String[][]{{"👛\nMeu bolso", S_PESSOAL}, {"＋\nParticular", "particular"},
                {"🏪\nVincular", S_LOGIN}}
            : new String[][]{{"🏠\nInício", S_INICIO}, {"🛵\nEntregas", "entregas"},
                {"⏻", "power"}, {"💰\nGanhos", S_GANHOS}, {"👤\nPerfil", S_PERFIL}};
        for (String[] it : items) {
            Button b = new Button(this); b.setText(it[0]); b.setTextSize(12.5f);
            b.setPadding(dp(2), dp(4), dp(2), dp(4));
            b.setAllCaps(false); b.setGravity(Gravity.CENTER);
            boolean sel = it[1].equals(screen)
                || (it[1].equals("entregas") && (screen.equals(S_COLETA) || screen.equals(S_ENTREGA) || screen.equals(S_HISTORICO)));
            if (it[1].equals("power")) {
                // Botão central estilo Uber: sempre visível, um toque p/ sair.
                b.setText(online ? "⏻\nOnline" : "⏻\nOffline");
                b.setTextSize(13); b.setTypeface(null, Typeface.BOLD);
                b.setTextColor(Color.WHITE);
                b.setBackground(degrade(online ? Color.parseColor("#16A34A")
                    : Color.parseColor("#475569"), 28));
                b.setElevation(dp(3)); b.setStateListAnimator(null);
                LinearLayout.LayoutParams plp = new LinearLayout.LayoutParams(0, dp(56), 1.15f);
                plp.setMargins(dp(6), dp(4), dp(6), dp(4)); b.setLayoutParams(plp);
                b.setOnClickListener(v -> alternarOnline());
                bottomNav.addView(b); continue;
            }
            // aba no padrão novo: selecionada ganha pílula em degradê suave
            // da cor dela; as outras ficam discretas, sem fundo antigo.
            int corAba = it[1].equals(S_INICIO) ? Color.parseColor("#EA580C")
                : it[1].equals("entregas") ? Color.parseColor("#2563EB")
                : it[1].equals(S_GANHOS) ? Color.parseColor("#16A34A")
                : it[1].equals(S_PESSOAL) || it[1].equals("particular")
                    ? Color.parseColor("#9333EA")
                : Color.parseColor("#0891B2");
            b.setTypeface(null, sel ? Typeface.BOLD : Typeface.NORMAL);
            b.setStateListAnimator(null);
            if (sel) {
                b.setBackground(degradeSuave(corAba, 18));
                b.setTextColor(dark() ? clarearAte(corAba, surface(), 4.5)
                    : escurecerAte(corAba, surface(), 4.5));
            } else {
                b.setBackgroundColor(Color.TRANSPARENT);
                b.setTextColor(muted());
            }
            b.setMinHeight(dp(56));
            final String dest = it[1];
            b.setOnClickListener(v -> {
                if (dest.equals("entregas")) render(corrida != null ? stageScreen() : S_HISTORICO);
                else if (dest.equals("particular")) abrirForm(PessoalDb.TIPO_PARTICULAR, 0);
                else render(dest);
            });
            LinearLayout.LayoutParams nlp = new LinearLayout.LayoutParams(0, dp(58), 1);
            nlp.setMargins(dp(3), dp(4), dp(3), dp(6));
            bottomNav.addView(b, nlp);
        }
    }
    void render(String s) {
        // não perde assinatura desenhada ao redesenhar a tela (ex.: trocar forma)
        if (assinaturaView != null && assinaturaView.hasDrawing())
            proofAssinaturaB64 = assinaturaView.toBase64();
        // sem vínculo: nenhuma tela da loja — só pessoal + vincular (login)
        if (semVinculo() && !s.equals(S_PESSOAL) && !s.equals(S_PESSOAL_FORM)
                && !s.equals(S_PESSOAL_LISTA) && !s.equals(S_COMBUSTIVEL)
                && !s.equals(S_BACKUP) && !s.equals(S_LOGIN) && !s.equals(S_RECUPERAR)
                && !s.equals(S_CADASTRO) && !s.equals(S_SERVIDOR) && !s.equals(S_SPLASH))
            s = S_PESSOAL;
        if (!s.equals(screen)) erroTela = "";
        screen = s;
        root.setBackgroundColor(bg());
        content.removeAllViews();
        updateOfflineBar(); buildNav();
        switch (s) {
            case S_SPLASH: telaSplash(); break;
            case S_SERVIDOR: telaServidor(); break;
            case S_LOGIN: telaLogin(); break;
            case S_RECUPERAR: telaRecuperar(); break;
            case S_CADASTRO: telaCadastro(); break;
            case S_DOCS: telaDocumentos(); break;
            case S_ANALISE: telaAnalise(); break;
            case S_PERMISSOES: telaPermissoes(); break;
            case S_INICIO: telaInicio(); break;
            case S_OFERTA: telaOferta(); break;
            case S_COLETA: telaColeta(); break;
            case S_ENTREGA: telaEntrega(); break;
            case S_COBRANCA: telaCobranca(); break;
            case S_COMPROVACAO: telaComprovacao(); break;
            case S_RESUMO: telaResumo(); break;
            case S_HISTORICO: telaHistorico(); break;
            case S_GANHOS: telaGanhos(); break;
            case S_CHAT: telaChat(); break;
            case S_OCORRENCIA: telaOcorrencia(); break;
            case S_PERFIL: telaPerfil(); break;
            case S_ROTA: telaRotaSugerida(); break;
            case S_TROCO: telaTroco(); break;
            case S_FINALIZAR: telaFinalizar(); break;
            case S_PESSOAL: telaPessoal(); break;
            case S_PESSOAL_FORM: telaPessoalForm(); break;
            case S_PESSOAL_LISTA: telaPessoalLista(); break;
            case S_COMBUSTIVEL: telaCombustivel(); break;
            case S_BACKUP: telaBackupPessoal(); break;
            case S_VALE: telaVale(); break;
            case S_VALE_PEDIR: telaValePedir(); break;
            case S_PRIVACIDADE: telaPrivacidade(); break;
            default: telaInicio();
        }
        if (!aviso.isEmpty()) { toast(aviso); aviso = ""; }
    }
    void rerender() { String e = erroTela; render(screen); erroTela = e; }
    void updateOfflineBar() {
        if (offlineBar != null) offlineBar.setVisibility(View.GONE);
        if (statusBar == null) return;
        if (!loggedIn() || semVinculo()) { statusBar.setVisibility(View.GONE); return; }
        boolean semNet = !hasNet();
        int pend = store == null ? 0 : store.pending();
        statusBar.setVisibility(View.VISIBLE);
        statusBar.setBackgroundColor(surface());
        statusBar.setTextColor(online ? verde() : muted());
        String txt = online
            ? "● Online · " + brandName() + " · localização ativa"
            : "○ Offline · " + brandName() + " · localização desligada";
        if (semNet) txt += " · sem conexão";
        if (pend > 0) txt += " · " + pend + " aguardando envio";
        String filaErro = prefs.getString("fila_ultimo_erro", "");
        if (pend > 0 && !filaErro.isEmpty()) txt += " · ⚠ " + filaErro;
        statusBar.setText(txt);
    }
    boolean hasNet() {
        try {
            ConnectivityManager cm = (ConnectivityManager) getSystemService(CONNECTIVITY_SERVICE);
            NetworkInfo n = cm == null ? null : cm.getActiveNetworkInfo();
            return n != null && n.isConnected();
        } catch (Exception e) { return true; }
    }

    // ---------- helpers de UI ----------
    TextView txt(String s, float sp, boolean bold, int color) {
        TextView t = new TextView(this); t.setText(s); t.setTextSize(sp);
        t.setTextColor(color); if (bold) t.setTypeface(null, Typeface.BOLD);
        t.setLineSpacing(0, 1.15f);
        LinearLayout.LayoutParams lp = new LinearLayout.LayoutParams(-1, -2);
        lp.bottomMargin = dp(8); t.setLayoutParams(lp);
        content.addView(t); return t;
    }
    TextView title(String s) { return txt(s, 26, true, textColor()); }
    TextView sub(String s) { return txt(s, 17, false, muted()); }
    TextView body(String s) { return txt(s, 17, false, textColor()); }
    TextView moneyBig(String s) { TextView t = txt(s, 28, true, textColor()); return t; }
    void spacer(int h) { View v = new View(this); v.setLayoutParams(new LinearLayout.LayoutParams(-1, dp(h))); content.addView(v); }
    LinearLayout card() {
        LinearLayout c = new LinearLayout(this); c.setOrientation(LinearLayout.VERTICAL);
        GradientDrawable g = new GradientDrawable(); g.setColor(surface());
        g.setCornerRadius(dp(20)); g.setStroke(dp(1), border());
        c.setBackground(g); c.setPadding(dp(18), dp(16), dp(18), dp(16));
        c.setElevation(dp(2));
        LinearLayout.LayoutParams lp = new LinearLayout.LayoutParams(-1, -2);
        lp.bottomMargin = dp(16); c.setLayoutParams(lp);
        content.addView(c); return c;
    }
    TextView cardTxt(LinearLayout c, String s, float sp, boolean bold, int color) {
        TextView t = new TextView(this); t.setText(s); t.setTextSize(sp); t.setTextColor(color);
        if (bold) t.setTypeface(null, Typeface.BOLD); t.setLineSpacing(0, 1.15f);
        LinearLayout.LayoutParams lp = new LinearLayout.LayoutParams(-1, -2); lp.bottomMargin = dp(6);
        t.setLayoutParams(lp); c.addView(t); return t;
    }
    // ---------- padrão visual de TODOS os botões (o mesmo da inicial) ----------
    // Degradê + ícone colorido: preenchido p/ ação principal, degradê suave
    // tingido da cor da ação p/ secundário. Cor/ícone saem do rótulo, então
    // botão novo já nasce no padrão sem cada tela inventar o seu.
    GradientDrawable degrade(int cor, int raioDp) {
        GradientDrawable g = new GradientDrawable(GradientDrawable.Orientation.LEFT_RIGHT,
            new int[]{misturar(cor, Color.WHITE, 0.10f), cor,
                misturar(cor, Color.BLACK, 0.24f)});
        g.setCornerRadius(dp(raioDp));
        g.setStroke(dp(1), misturar(cor, Color.BLACK, 0.30f));
        return g;
    }
    GradientDrawable degradeSuave(int cor, int raioDp) {
        int base = apagadoOffline() ? Color.parseColor("#6B7280") : cor;
        GradientDrawable g = new GradientDrawable(GradientDrawable.Orientation.LEFT_RIGHT,
            new int[]{misturar(surface(), base, dark() ? 0.48f : 0.20f),
                misturar(surface(), base, dark() ? 0.24f : 0.08f)});
        g.setCornerRadius(dp(raioDp));
        g.setStroke(dp(2), base);
        return g;
    }
    /** Cor da ação pelo rótulo (mesma família de cores dos atalhos da inicial). */
    int corBotao(String label) {
        String l = label == null ? "" : label.toLowerCase(Locale.ROOT);
        if (l.contains("excluir") || l.contains("apagar") || l.contains("recusar")
                || l.contains("cancelar") || l.contains("190") || l.contains("192")
                || l.contains("emergência") || l.contains("ocorrência"))
            return Color.parseColor("#DC2626");
        if (l.contains("pix")) return Color.parseColor("#0D9488");
        if (l.contains("vale") || l.contains("ganho") || l.contains("dinheiro")
                || l.contains("receb") || l.contains("pagar") || l.contains("cobran"))
            return Color.parseColor("#16A34A");
        if (l.contains("salvar") || l.contains("confirmar") || l.contains("aceitar")
                || l.contains("concluir") || l.contains("entreguei") || l.contains("coletei")
                || l.contains("ligar todas") || l.contains("entrar") || l.contains("continuar"))
            return Color.parseColor("#16A34A");
        if (l.contains("foto") || l.contains("selfie") || l.contains("assinatura")
                || l.contains("documento")) return Color.parseColor("#9333EA");
        if (l.contains("whatsapp")) return Color.parseColor("#128C4B");
        if (l.contains("chat") || l.contains("mensagem") || l.contains("conversa")
                || l.contains("enviar")) return Color.parseColor("#0891B2");
        if (l.contains("naveg") || l.contains("maps") || l.contains("waze")
                || l.contains("rota")) return Color.parseColor("#2563EB");
        if (l.contains("ligar") || l.contains("telefone")) return Color.parseColor("#059669");
        if (l.contains("copiar") || l.contains("atualizar") || l.contains("buscar")
                || l.contains("verificar") || l.contains("abrir"))
            return Color.parseColor("#2563EB");
        if (l.contains("senha") || l.contains("privacidade") || l.contains("biometria")
                || l.contains("digital") || l.contains("rosto"))
            return Color.parseColor("#7C3AED");
        if (l.contains("voltar") || l.contains("depois") || l.contains("sair")
                || l.contains("offline") || l.contains("desligar"))
            return Color.parseColor("#475569");
        if (l.contains("tema") || l.contains("aparência"))
            return Color.parseColor("#D97706");
        if (l.contains("histórico") || l.contains("historico"))
            return Color.parseColor("#EA580C");
        return primary();
    }
    /** Ícone pelo rótulo; rótulo que já tem ícone/marcador fica como está. */
    String rotuloBotao(String label) {
        if (label == null || label.isEmpty()) return label;
        String l = label.toLowerCase(Locale.ROOT);
        String icone = null;
        if (l.contains("copiar")) icone = "📋";
        else if (l.contains("pix")) icone = "◆";
        else if (l.contains("foto") || l.contains("selfie")) icone = "📷";
        else if (l.contains("assinatura")) icone = "✍";
        else if (l.contains("naveg") || l.contains("maps") || l.contains("waze")) icone = "🗺️";
        else if (l.contains("rota")) icone = "🗺️";
        else if (l.contains("chat") || l.contains("mensagem") || l.contains("conversa")) icone = "💬";
        else if (l.contains("atualizar") || l.contains("buscar")) icone = "🔄";
        else if (l.contains("salvar")) icone = "💾";
        else if (l.contains("voltar")) icone = "‹";
        else if (l.contains("excluir") || l.contains("apagar")) icone = "🗑️";
        else if (l.contains("senha")) icone = "🔑";
        else if (l.contains("biometria") || l.contains("digital") || l.contains("rosto")) icone = "🫆";
        else if (l.contains("ligar 1") || l.contains("ligar para") || l.contains("telefone")) icone = "📞";
        else if (l.contains("vale")) icone = "💸";
        else if (l.contains("enviar")) icone = "➤";
        else if (l.contains("abrir")) icone = "↗";
        else if (l.contains("verificar")) icone = "🔎";
        else if (l.contains("sair")) icone = "⏻";
        else if (l.contains("entrar")) icone = "▶";
        if (icone == null) return label;
        // marcador de seleção (●/○/★) continua na frente; ícone entra depois
        if (label.startsWith("● ") || label.startsWith("○ ") || label.startsWith("★ "))
            return label.substring(0, 2) + icone + " " + label.substring(2);
        char c0 = label.charAt(0);
        if (c0 > 127) return label; // já começa com emoji/símbolo
        return icone + "  " + label;
    }
    /** Aplica o padrão num botão qualquer (inclusive os criados na mão). */
    void estilizarBotao(Button b, String label, boolean preenchido) {
        int cor = corBotao(label);
        b.setText(rotuloBotao(label));
        b.setAllCaps(false);
        b.setTypeface(null, Typeface.BOLD);
        b.setElevation(dp(2));
        b.setStateListAnimator(null);
        if (preenchido) {
            b.setBackground(degrade(cor, 16));
            b.setTextColor(onColor(cor));
        } else {
            b.setBackground(degradeSuave(cor, 16));
            int base = apagadoOffline() ? Color.parseColor("#6B7280") : cor;
            b.setTextColor(dark() ? clarearAte(base, surface(), 4.5)
                : escurecerAte(base, surface(), 4.5));
        }
    }
    /** Opção marcada (●): botão preenchido no degradê, não só texto colorido. */
    void marcarSelecionado(Button b, String label) { estilizarBotao(b, label, true); }
    Button btn(String label, int bgColor, View.OnClickListener click) {
        Button b = new Button(this); b.setTextSize(18);
        // cor passada pela tela manda no fundo; ícone sai do rótulo
        b.setText(rotuloBotao(label)); b.setAllCaps(false);
        b.setTypeface(null, Typeface.BOLD); b.setTextColor(onColor(bgColor));
        b.setBackground(degrade(bgColor, 16)); b.setElevation(dp(2));
        b.setStateListAnimator(null); b.setMinHeight(dp(56));
        LinearLayout.LayoutParams lp = new LinearLayout.LayoutParams(-1, dp(56));
        lp.topMargin = dp(8); lp.bottomMargin = dp(8); b.setLayoutParams(lp);
        b.setOnClickListener(click); content.addView(b); return b;
    }
    Button btnPrimary(String label, View.OnClickListener c) { return btn(label, primary(), c); }
    /** Botão bem grande (72dp, texto 22) p/ concluir/confirmar com luva, na rua. */
    Button btnGrande(String label, int cor, View.OnClickListener click) {
        Button b = btn(label, cor, click);
        b.setTextSize(22);
        LinearLayout.LayoutParams lp = new LinearLayout.LayoutParams(-1, dp(72));
        lp.topMargin = dp(12); lp.bottomMargin = dp(12); b.setLayoutParams(lp);
        return b;
    }
    Button btnGreen(String label, View.OnClickListener c) { return btn(label, verdeBtn(), c); }
    Button btnOutline(String label, View.OnClickListener c) {
        Button b = new Button(this); b.setTextSize(17);
        estilizarBotao(b, label, false);
        b.setMinHeight(dp(56));
        LinearLayout.LayoutParams lp = new LinearLayout.LayoutParams(-1, dp(56));
        lp.topMargin = dp(8); lp.bottomMargin = dp(8); b.setLayoutParams(lp);
        b.setOnClickListener(c); content.addView(b); return b;
    }
    void rowBtns(String a, View.OnClickListener ca, String bLabel, View.OnClickListener cb) {
        LinearLayout row = new LinearLayout(this); row.setOrientation(LinearLayout.HORIZONTAL);
        LinearLayout.LayoutParams lp = new LinearLayout.LayoutParams(-1, -2);
        lp.topMargin = dp(4); lp.bottomMargin = dp(8); row.setLayoutParams(lp);
        content.addView(row);
        for (int i = 0; i < 2; i++) {
            Button btn = new Button(this);
            btn.setTextSize(17);
            estilizarBotao(btn, i == 0 ? a : bLabel, false);
            btn.setMinHeight(dp(56));
            LinearLayout.LayoutParams blp = new LinearLayout.LayoutParams(0, dp(56), 1);
            if (i == 0) blp.rightMargin = dp(8); else blp.leftMargin = dp(8);
            btn.setLayoutParams(blp);
            btn.setOnClickListener(i == 0 ? ca : cb);
            row.addView(btn);
        }
    }
    EditText input(String hint, String value, int type) {
        EditText e = new EditText(this); e.setHint(hint); e.setText(value == null ? "" : value);
        e.setTextSize(18); e.setTextColor(textColor()); e.setHintTextColor(muted());
        e.setInputType(type); e.setPadding(dp(16), dp(14), dp(16), dp(14));
        GradientDrawable g = new GradientDrawable(); g.setColor(inputBg());
        g.setCornerRadius(dp(14)); g.setStroke(dp(1), border());
        e.setBackground(g); e.setMinHeight(dp(56));
        LinearLayout.LayoutParams lp = new LinearLayout.LayoutParams(-1, -2);
        lp.bottomMargin = dp(12); e.setLayoutParams(lp);
        content.addView(e); return e;
    }
    EditText inputText(String hint, String v) { return input(hint, v, InputType.TYPE_CLASS_TEXT); }
    void label(String s) { TextView t = txt(s.toUpperCase(Locale.ROOT), 12.5f, true, muted()); t.setLetterSpacing(0.06f); t.setLayoutParams(marginBottom(5)); }

    /** Fluxo óbvio da corrida, sempre visível: Coletei → Saí → Entreguei. */
    void fluxoCorrida(int atual) {
        String[] nomes = {"1 · Coletei", "2 · Saí p/ entrega", "3 · Entreguei"};
        LinearLayout row = new LinearLayout(this); row.setOrientation(LinearLayout.HORIZONTAL);
        LinearLayout.LayoutParams lp = new LinearLayout.LayoutParams(-1, -2);
        lp.bottomMargin = dp(14); row.setLayoutParams(lp); content.addView(row);
        for (int i = 0; i < 3; i++) {
            TextView t = new TextView(this);
            t.setText(i < atual ? "✓ " + nomes[i] : nomes[i]);
            t.setTextSize(14.5f); t.setTypeface(null, Typeface.BOLD);
            t.setGravity(Gravity.CENTER); t.setPadding(dp(4), dp(12), dp(4), dp(12));
            GradientDrawable g = new GradientDrawable();
            g.setColor(i < atual ? Color.parseColor("#16A34A")
                : i == atual ? primary() : surfaceMuted());
            g.setCornerRadius(dp(14)); t.setBackground(g);
            t.setTextColor(i <= atual ? Color.WHITE : muted());
            LinearLayout.LayoutParams tlp = new LinearLayout.LayoutParams(0, -2, 1);
            if (i > 0) tlp.leftMargin = dp(8);
            t.setLayoutParams(tlp); row.addView(t);
        }
    }
    // ---------- padrão visual (mesmo da tela inicial, em todas) ----------
    String versaoApp() {
        try { return getPackageManager().getPackageInfo(getPackageName(), 0).versionName; }
        catch (Exception e) { return ""; }
    }
    /** Cabeçalho colorido da tela: ícone em círculo, título e explicação curta. */
    void cabecalho(String emoji, String titulo, String subtitulo, String corHex) {
        int cor = Color.parseColor(corHex);
        LinearLayout h = new LinearLayout(this); h.setOrientation(LinearLayout.HORIZONTAL);
        h.setGravity(Gravity.CENTER_VERTICAL); h.setPadding(dp(18), dp(16), dp(18), dp(16));
        GradientDrawable g = new GradientDrawable(GradientDrawable.Orientation.TL_BR,
            new int[]{cor, misturar(cor, Color.BLACK, 0.38f)});
        g.setCornerRadius(dp(22)); h.setBackground(g); h.setElevation(dp(3));
        LinearLayout.LayoutParams lp = new LinearLayout.LayoutParams(-1, -2);
        lp.bottomMargin = dp(16); h.setLayoutParams(lp); content.addView(h);
        TextView ic = new TextView(this); ic.setText(emoji); ic.setTextSize(28);
        ic.setGravity(Gravity.CENTER);
        GradientDrawable cg = new GradientDrawable(); cg.setShape(GradientDrawable.OVAL);
        cg.setColor(Color.argb(56, 255, 255, 255)); ic.setBackground(cg);
        ic.setLayoutParams(new LinearLayout.LayoutParams(dp(58), dp(58))); h.addView(ic);
        LinearLayout col = new LinearLayout(this); col.setOrientation(LinearLayout.VERTICAL);
        LinearLayout.LayoutParams clp = new LinearLayout.LayoutParams(0, -2, 1);
        clp.leftMargin = dp(14); col.setLayoutParams(clp); h.addView(col);
        tvEm(col, titulo, 24, true, Color.WHITE);
        if (subtitulo != null && !subtitulo.isEmpty())
            tvEm(col, subtitulo, 15, false, Color.argb(225, 255, 255, 255));
    }
    /** Título de seção com ícone colorido. */
    void secao(String emoji, String titulo) {
        LinearLayout row = new LinearLayout(this); row.setOrientation(LinearLayout.HORIZONTAL);
        row.setGravity(Gravity.CENTER_VERTICAL);
        LinearLayout.LayoutParams lp = new LinearLayout.LayoutParams(-1, -2);
        lp.topMargin = dp(10); lp.bottomMargin = dp(10); row.setLayoutParams(lp);
        content.addView(row);
        TextView ic = new TextView(this); ic.setText(emoji); ic.setTextSize(19);
        ic.setGravity(Gravity.CENTER);
        GradientDrawable cg = new GradientDrawable(); cg.setShape(GradientDrawable.OVAL);
        cg.setColor(accentSoft()); ic.setBackground(cg);
        LinearLayout.LayoutParams ilp = new LinearLayout.LayoutParams(dp(38), dp(38));
        ilp.rightMargin = dp(10); ic.setLayoutParams(ilp); row.addView(ic);
        tvEm(row, titulo, 20, true, textColor());
    }
    /** Linha de informação dentro de card: ícone colorido + rótulo + valor. */
    void linhaInfo(LinearLayout pai, String emoji, String rotulo, String valor, String corHex) {
        LinearLayout row = new LinearLayout(this); row.setOrientation(LinearLayout.HORIZONTAL);
        row.setGravity(Gravity.CENTER_VERTICAL);
        LinearLayout.LayoutParams lp = new LinearLayout.LayoutParams(-1, -2);
        lp.topMargin = dp(5); lp.bottomMargin = dp(5); row.setLayoutParams(lp); pai.addView(row);
        TextView ic = new TextView(this); ic.setText(emoji); ic.setTextSize(20);
        ic.setGravity(Gravity.CENTER);
        GradientDrawable cg = new GradientDrawable(); cg.setShape(GradientDrawable.OVAL);
        cg.setColor(misturar(surface(), Color.parseColor(corHex), dark() ? 0.45f : 0.20f));
        ic.setBackground(cg);
        LinearLayout.LayoutParams ilp = new LinearLayout.LayoutParams(dp(46), dp(46));
        ilp.rightMargin = dp(12); ic.setLayoutParams(ilp); row.addView(ic);
        LinearLayout col = new LinearLayout(this); col.setOrientation(LinearLayout.VERTICAL);
        col.setLayoutParams(new LinearLayout.LayoutParams(0, -2, 1)); row.addView(col);
        if (rotulo != null && !rotulo.isEmpty()) tvEm(col, rotulo.toUpperCase(Locale.ROOT), 11.5f, true, muted());
        tvEm(col, valor, 17.5f, true, textColor());
    }
    /** Item de menu em card: ícone colorido, título, explicação e setinha. */
    void menuItem(String emoji, String titulo, String subtitulo, String corHex, View.OnClickListener click) {
        LinearLayout row = new LinearLayout(this); row.setOrientation(LinearLayout.HORIZONTAL);
        row.setGravity(Gravity.CENTER_VERTICAL); row.setPadding(dp(16), dp(14), dp(14), dp(14));
        GradientDrawable g = new GradientDrawable(); g.setColor(surface());
        g.setCornerRadius(dp(18)); g.setStroke(dp(1), border()); row.setBackground(g);
        row.setElevation(dp(1)); row.setClickable(true); row.setOnClickListener(click);
        LinearLayout.LayoutParams lp = new LinearLayout.LayoutParams(-1, -2);
        lp.bottomMargin = dp(10); row.setLayoutParams(lp); content.addView(row);
        TextView ic = new TextView(this); ic.setText(emoji); ic.setTextSize(24);
        ic.setGravity(Gravity.CENTER);
        GradientDrawable cg = new GradientDrawable(); cg.setShape(GradientDrawable.OVAL);
        cg.setColor(misturar(surface(), Color.parseColor(corHex), dark() ? 0.45f : 0.20f));
        ic.setBackground(cg);
        LinearLayout.LayoutParams ilp = new LinearLayout.LayoutParams(dp(52), dp(52));
        ilp.rightMargin = dp(13); ic.setLayoutParams(ilp); row.addView(ic);
        LinearLayout col = new LinearLayout(this); col.setOrientation(LinearLayout.VERTICAL);
        col.setLayoutParams(new LinearLayout.LayoutParams(0, -2, 1)); row.addView(col);
        tvEm(col, titulo, 17.5f, true, textColor());
        if (subtitulo != null && !subtitulo.isEmpty()) tvEm(col, subtitulo, 14.5f, false, muted());
        tvEm(row, "›", 28, false, muted());
    }
    /** Etapas da corrida: Coleta → Entrega → Cobrança → Comprovação. */
    void etapasCorrida(int atual) {
        String[] nomes = {"Coleta", "Entrega", "Cobrança", "Comprovar"};
        String[] icones = {"🏪", "📍", "💵", "✅"};
        LinearLayout row = new LinearLayout(this); row.setOrientation(LinearLayout.HORIZONTAL);
        LinearLayout.LayoutParams lp = new LinearLayout.LayoutParams(-1, -2);
        lp.bottomMargin = dp(14); row.setLayoutParams(lp); content.addView(row);
        for (int i = 0; i < nomes.length; i++) {
            LinearLayout col = new LinearLayout(this); col.setOrientation(LinearLayout.VERTICAL);
            col.setGravity(Gravity.CENTER);
            col.setLayoutParams(new LinearLayout.LayoutParams(0, -2, 1)); row.addView(col);
            TextView ic = new TextView(this); ic.setText(i < atual ? "✓" : icones[i]);
            ic.setTextSize(18); ic.setGravity(Gravity.CENTER);
            ic.setTextColor(i <= atual ? Color.WHITE : muted());
            GradientDrawable cg = new GradientDrawable(); cg.setShape(GradientDrawable.OVAL);
            cg.setColor(i < atual ? Color.parseColor("#16A34A")
                : i == atual ? primary() : surfaceMuted());
            ic.setBackground(cg);
            LinearLayout.LayoutParams ilp = new LinearLayout.LayoutParams(dp(44), dp(44));
            ilp.bottomMargin = dp(4); ic.setLayoutParams(ilp); col.addView(ic);
            TextView lb = tvEm(col, nomes[i], 12.5f, i == atual, i == atual ? textColor() : muted());
            lb.setGravity(Gravity.CENTER);
        }
    }
    LinearLayout.LayoutParams marginBottom(int d) {
        LinearLayout.LayoutParams lp = new LinearLayout.LayoutParams(-1, -2); lp.bottomMargin = dp(d); return lp;
    }
    void loadingState(String msg) {
        ProgressBar p = new ProgressBar(this);
        p.setIndeterminateTintList(ColorStateList.valueOf(accent()));
        LinearLayout.LayoutParams lp = new LinearLayout.LayoutParams(dp(56), dp(56));
        lp.gravity = Gravity.CENTER_HORIZONTAL; lp.topMargin = dp(32); lp.bottomMargin = dp(16);
        p.setLayoutParams(lp); content.addView(p);
        TextView t = txt(msg, 18, false, muted()); t.setGravity(Gravity.CENTER);
    }
    void errorState(String msg, Runnable retry) {
        LinearLayout c = card();
        cardTxt(c, "Algo deu errado", 20, true, vermelho());
        cardTxt(c, Api.mascararTexto(this, msg), 17, false, textColor());
        btnPrimary("Tentar de novo", v -> retry.run());
    }
    void emptyState(String msg) {
        LinearLayout c = card(); c.setGravity(Gravity.CENTER);
        TextView ic = cardTxt(c, "🛵", 40, false, textColor()); ic.setGravity(Gravity.CENTER);
        TextView m = cardTxt(c, msg, 17, false, muted()); m.setGravity(Gravity.CENTER);
    }
    /** Olhinho: ocultar/mostrar os valores do entregador (pref. do aparelho).
     *  Api.brl/money mascaram; só a cobrança do cliente usa o caminho visível. */
    boolean valoresOcultos() { return Api.ocultarValores(this); }
    void botaoOlhinho() {
        btnOutline(valoresOcultos() ? "🙈 Mostrar valores" : "👁 Ocultar valores",
            v -> { Api.definirOcultarValores(this, !valoresOcultos()); rerender(); });
    }
    /** Campo de dinheiro do entregador: oculto vira pontinhos (o valor
     *  continua lá p/ salvar; só não aparece na tela). */
    void olhinhoCampo(EditText e) {
        if (e != null && valoresOcultos())
            e.setTransformationMethod(PasswordTransformationMethod.getInstance());
    }
    String erroTxt() { return Api.mascararTexto(this, erroTela); }
    int corSaldo(long cent) {
        return valoresOcultos() ? textColor() : cent >= 0 ? verde() : vermelho();
    }
    void toast(String s) {
        Toast.makeText(this, Api.mascararTexto(this, s), Toast.LENGTH_LONG).show();
    }
    /** Toast da cobrança do cliente (troco): exceção do olhinho, fica visível. */
    void toastVisivel(String s) { Toast.makeText(this, s, Toast.LENGTH_LONG).show(); }
    /** Botões do diálogo no padrão novo (degradê/ícone), não o cinza do sistema. */
    AlertDialog mostrarDialogo(AlertDialog.Builder b) {
        AlertDialog d = b.create();
        d.show();
        for (int qual : new int[]{AlertDialog.BUTTON_POSITIVE,
                AlertDialog.BUTTON_NEGATIVE, AlertDialog.BUTTON_NEUTRAL}) {
            Button bt = d.getButton(qual);
            if (bt == null || bt.getText() == null || bt.getText().length() == 0) continue;
            String rotulo = bt.getText().toString();
            estilizarBotao(bt, rotulo, qual == AlertDialog.BUTTON_POSITIVE);
            bt.setTextSize(16);
            bt.setPadding(dp(14), dp(8), dp(14), dp(8));
        }
        return d;
    }
    void confirm(String titulo, String msg, String okLabel, Runnable ok) {
        mostrarDialogo(new AlertDialog.Builder(this).setTitle(titulo).setMessage(msg)
            .setPositiveButton(okLabel, (d, w) -> ok.run())
            .setNegativeButton("Voltar", null));
    }
    void estilizarCampoDialog(EditText e) {
        e.setTextColor(textColor()); e.setHintTextColor(muted()); e.setTextSize(17);
        e.setPadding(dp(14), dp(12), dp(14), dp(12));
        GradientDrawable g = new GradientDrawable(); g.setColor(inputBg());
        g.setCornerRadius(dp(12)); g.setStroke(dp(1), border());
        e.setBackground(g);
    }
    void info(String titulo, String msg) {
        mostrarDialogo(new AlertDialog.Builder(this).setTitle(titulo).setMessage(msg)
            .setPositiveButton("Entendi", null));
    }

    /** Deslizar para confirmar (ação crítica). */
    void slideConfirm(String label, Runnable action) {
        SlideView sv = new SlideView(this, label, accentSoft(), primary(), surfaceMuted(), textColor());
        LinearLayout.LayoutParams lp = new LinearLayout.LayoutParams(-1, dp(64));
        lp.topMargin = dp(12); lp.bottomMargin = dp(12); sv.setLayoutParams(lp);
        sv.onConfirm = action;
        content.addView(sv);
    }
    static class SlideView extends View {
        String label; int fill, thumb, track, fg; Runnable onConfirm;
        float thumbX = -1; boolean done = false;
        final Paint p = new Paint(Paint.ANTI_ALIAS_FLAG);
        SlideView(Context c, String label, int fill, int thumb, int track, int fg) {
            super(c); this.label = label; this.fill = fill; this.thumb = thumb;
            this.track = track; this.fg = fg;
        }
        @Override protected void onDraw(Canvas cv) {
            float h = getHeight(), w = getWidth(), r = h / 2f;
            p.setColor(track); cv.drawRoundRect(0, 0, w, h, r, r, p);
            p.setColor(fill);
            float tx = thumbX < 0 ? r : thumbX;
            cv.drawRoundRect(0, 0, Math.max(h, tx + r), h, r, r, p);
            p.setColor(thumb); cv.drawCircle(tx, r, r - 6, p);
            p.setColor(Color.WHITE); p.setTextSize(h * 0.42f); p.setTextAlign(Paint.Align.CENTER);
            p.setTypeface(Typeface.DEFAULT_BOLD);
            cv.drawText("››", tx, r + h * 0.15f, p);
            p.setColor(fg); p.setTextSize(h * 0.30f);
            cv.drawText(label, w / 2f + r / 2f, r + h * 0.11f, p);
        }
        @Override public boolean onTouchEvent(MotionEvent e) {
            if (getParent() != null) getParent().requestDisallowInterceptTouchEvent(true);
            float r = getHeight() / 2f;
            switch (e.getAction()) {
                case MotionEvent.ACTION_DOWN:
                case MotionEvent.ACTION_MOVE:
                    thumbX = Math.max(r, Math.min(getWidth() - r, e.getX())); invalidate(); return true;
                case MotionEvent.ACTION_UP:
                case MotionEvent.ACTION_CANCEL:
                    if (!done && thumbX > getWidth() - r * 1.6f) {
                        done = true; thumbX = getWidth() - r; invalidate();
                        if (onConfirm != null) onConfirm.run();
                    } else { thumbX = -1; invalidate(); }
                    return true;
            }
            return super.onTouchEvent(e);
        }
    }
    /** Assinatura desenhada com o dedo. */
    static class SignatureView extends View {
        final List<Path> paths = new ArrayList<>();
        Path cur; final Paint p = new Paint(Paint.ANTI_ALIAS_FLAG);
        SignatureView(Context c) {
            super(c); setBackgroundColor(Color.WHITE);
            p.setColor(Color.BLACK); p.setStyle(Paint.Style.STROKE);
            p.setStrokeWidth(6); p.setStrokeCap(Paint.Cap.ROUND); p.setStrokeJoin(Paint.Join.ROUND);
        }
        @Override protected void onDraw(Canvas cv) { for (Path path : paths) cv.drawPath(path, p); if (cur != null) cv.drawPath(cur, p); }
        @Override public boolean onTouchEvent(MotionEvent e) {
            if (getParent() != null) getParent().requestDisallowInterceptTouchEvent(true);
            switch (e.getAction()) {
                case MotionEvent.ACTION_DOWN: cur = new Path(); cur.moveTo(e.getX(), e.getY()); break;
                case MotionEvent.ACTION_MOVE: if (cur != null) cur.lineTo(e.getX(), e.getY()); break;
                case MotionEvent.ACTION_UP: if (cur != null) { paths.add(cur); cur = null; } break;
            }
            invalidate(); return true;
        }
        boolean hasDrawing() { return !paths.isEmpty(); }
        void clear() { paths.clear(); cur = null; invalidate(); }
        String toBase64() {
            if (!hasDrawing() || getWidth() == 0) return "";
            Bitmap bmp = Bitmap.createBitmap(getWidth(), getHeight(), Bitmap.Config.ARGB_8888);
            Canvas cv = new Canvas(bmp); cv.drawColor(Color.WHITE);
            for (Path path : paths) cv.drawPath(path, p);
            ByteArrayOutputStream out = new ByteArrayOutputStream();
            bmp.compress(Bitmap.CompressFormat.PNG, 100, out);
            return Base64.encodeToString(out.toByteArray(), Base64.NO_WRAP);
        }
    }

    // ---------- API ----------
    interface Cb { void done(Api.Result r); }
    void call(String rota, JSONObject body, boolean post, Cb cb) {
        exec.execute(() -> {
            Api.Result r = api.call(rota, body, post);
            ui.post(() -> {
                updateOfflineBar();
                if (perdeuVinculo(rota, r)) { entrarModoPessoal(r.message()); return; }
                cb.done(r);
            });
        });
    }
    /** O Painel responde {ok:true, config:{...}}: a config de verdade vem
     *  aninhada. Sem desembrulhar, atualizacao_app/marca/documentos ficavam
     *  invisíveis p/ o app (versão nova do APK nunca aparecia). */
    JSONObject normalizarConfig(JSONObject json) {
        JSONObject d = Api.data(json);
        JSONObject interna = Api.obj(d, "config", "configuracao");
        if (interna == null) return d;
        // campos soltos na raiz (ex.: atualizacao_app) completam a interna
        java.util.Iterator<String> it = d.keys();
        while (it.hasNext()) {
            String k = it.next();
            if (!k.equals("config") && !interna.has(k)) {
                try { interna.put(k, d.opt(k)); } catch (Exception ignored) {}
            }
        }
        return interna;
    }
    /** Idem p/ {perfil:{...}}: Pix/nome/situação vêm dentro de "perfil". */
    JSONObject normalizarPerfil(JSONObject json) {
        JSONObject d = Api.data(json);
        JSONObject interno = Api.obj(d, "perfil", "entregador", "usuario", "driver");
        return interno != null ? interno : d;
    }
    void aplicarConfig(JSONObject json) {
        config = normalizarConfig(json);
        configBuscadaEm = System.currentTimeMillis();
        prefs.edit().putString("config_json", config.toString()).apply();
        JSONObject climaCfg = Api.obj(config, "clima", "tempo", "previsao_tempo");
        if (climaCfg != null && climaValido(climaCfg)) guardarClima(climaCfg);
        // Client ID do Google pode vir do Painel (Integrações Externas)
        String gid = Api.first(config, "google_client_id", "oauth_client_id",
            "client_id_google");
        JSONObject integ = Api.obj(config, "integracoes", "google", "oauth");
        if (gid.isEmpty() && integ != null)
            gid = Api.first(integ, "google_client_id", "client_id", "oauth_client_id");
        if (!gid.isEmpty()) BackupGoogle.definirClientId(this, gid);
    }
    void fetchConfig(Runnable after) {
        configBuscando = true;
        call("config", new JSONObject(), false, r -> {
            configBuscando = false;
            if (r.ok()) aplicarConfig(r.json);
            if (after != null) after.run();
        });
    }
    /** Config não é só na abertura: módulo atualizado com o app aberto
     *  (versão nova do APK) precisa aparecer sem fechar/entrar de novo. */
    void atualizarConfigSePreciso(boolean forcar) {
        if (configBuscando || api.painel().isEmpty()) return;
        if (!forcar && System.currentTimeMillis() - configBuscadaEm < 10L * 60 * 1000)
            return;
        int antes = codigoAtualizacaoDisponivel();
        fetchConfig(() -> {
            int depois = codigoAtualizacaoDisponivel();
            if (depois != antes && depois > apkVersionCodeAtual()
                    && (screen.equals(S_INICIO) || screen.equals(S_PERFIL)))
                rerender();
        });
    }
    /** atualizacao_app também vem na fila/avisos (polling): aproveita. */
    void aplicarAtualizacaoApp(JSONObject fonte) {
        if (fonte == null) return;
        JSONObject a = Api.obj(fonte, "atualizacao_app", "atualizacao", "app_update");
        if (a == null) return;
        int antes = codigoAtualizacaoDisponivel();
        try {
            if (config == null) config = new JSONObject();
            config.put("atualizacao_app", a);
            prefs.edit().putString("config_json", config.toString()).apply();
        } catch (Exception ignored) {}
        int depois = codigoAtualizacaoDisponivel();
        if (depois != antes && depois > apkVersionCodeAtual()
                && (screen.equals(S_INICIO) || screen.equals(S_PERFIL)))
            rerender();
    }
    void flushQueue() {
        if (semVinculo()) return; // nada mais vai p/ a loja
        exec.execute(() -> { try { store.flush(api); } catch (Exception ignored) {}
            ui.post(this::updateOfflineBar); });
    }
    JSONObject body(Object... kv) {
        JSONObject o = new JSONObject();
        for (int i = 0; i + 1 < kv.length; i += 2) {
            try { o.put(String.valueOf(kv[i]), kv[i + 1]); } catch (Exception ignored) {}
        }
        return o;
    }
    JSONObject idBody(String id) {
        JSONObject o = new JSONObject();
        try { o.put("entrega_id", Long.parseLong(id)); } catch (Exception e) {
            try { o.put("entrega_id", id); } catch (Exception ignored) {}
        }
        try { o.put("corrida_id", o.opt("entrega_id")); } catch (Exception ignored) {}
        return o;
    }
    String nowIso() {
        SimpleDateFormat f = new SimpleDateFormat("yyyy-MM-dd'T'HH:mm:ssXXX", Locale.US);
        return f.format(new Date());
    }
    void putLocation(JSONObject o) {
        try {
            String lat = prefs.getString("ultima_lat", ""), lng = prefs.getString("ultima_lng", "");
            if (!lat.isEmpty()) { o.put("lat", Double.parseDouble(lat)); o.put("lng", Double.parseDouble(lng)); }
        } catch (Exception ignored) {}
    }

    // ---------- loops: polling da fila (~10s online) + fila offline ----------
    void startLoops() {
        ui.postDelayed(new Runnable() {
            @Override public void run() {
                if (loggedIn() && online && !semVinculo()) pollFila();
                if (loggedIn() && !semVinculo()) pollAlertas();
                flushQueue(); updateOfflineBar();
                ui.postDelayed(this, 10000);
            }
        }, 10000);
    }
    void pollFila() {
        if (!loggedIn()) return;
        call("fila", new JSONObject(), false, r -> {
            if (!r.ok()) return;
            JSONObject d = Api.data(r.json);
            aplicarAtualizacaoApp(d);
            JSONArray disp = Api.arr(d, "disponiveis", "disponiveis_lista");
            disponiveis = disp != null ? disp : new JSONArray();
            JSONArray filaSrv = Api.arr(d, "fila", "entregas", "corridas");
            String atualSrv = Api.first(d, "entrega_atual_id", "proxima_entrega_id");
            if (filaSrv != null) guardarFila(filaSrv, atualSrv);
            // corrida ativa vinda do servidor manda (cancelamento, endereço alterado etc.)
            JSONObject ativa = Api.obj(d, "corrida_ativa", "ativa", "entrega_ativa", "corrida", "entrega");
            if (ativa != null && corridaId(ativa).length() > 0) {
                String st = statusOf(ativa);
                if (st.equals("CANCELADA") || st.equals("CANCELADO")) {
                    if (corrida != null) { notifyAviso("Corrida cancelada", "A central cancelou a corrida."); }
                    corrida = null; saveCorrida();
                    if (screen.equals(S_COLETA) || screen.equals(S_ENTREGA)) { aviso = "Corrida cancelada pela central."; render(S_INICIO); }
                } else if (!st.equals("ENTREGUE") && !st.equals("OFERTADA")) {
                    boolean mudou = corrida == null || !statusOf(corrida).equals(st)
                        || !corridaId(corrida).equals(corridaId(ativa));
                    // não troca no meio da finalização/cobrança
                    if (!screen.equals(S_FINALIZAR) && !screen.equals(S_COBRANCA)
                            && !screen.equals(S_COMPROVACAO)) {
                        corrida = ativa; entregaAtualId = corridaId(ativa);
                        saveCorrida();
                    }
                    if ((screen.equals(S_COBRANCA) || screen.equals(S_FINALIZAR))
                            && jaPago(ativa) && !pixConfirmado) {
                        pixConfirmado = true;
                        toast("✅ Pagamento confirmado pelo Painel.");
                        if (notifAtiva(CH_VALE)) vibrate();
                        rerender();
                    } else if (mudou && (screen.equals(S_COLETA) || screen.equals(S_ENTREGA))) rerender();
                }
            }
            extrairVale(d, true);
            int naoLidas = Math.max(d.optInt("mensagens_nao_lidas", 0),
                Math.max(d.optInt("nao_lidas", 0), d.optInt("chat_nao_lidas", 0)));
            prefs.edit().putInt("chat_nao_lidas_atual", naoLidas)
                .putInt("chat_nao_lidas_vistas", naoLidas).apply();
            JSONObject ultimaMsg = Api.obj(d, "ultima_mensagem");
            if (naoLidas > 0 && ultimaMsg != null && !screen.equals(S_CHAT)) {
                long mid = ultimaMsg.optLong("id", 0);
                if (mid > prefs.getLong("ultima_msg_notificada", 0)) {
                    prefs.edit().putLong("ultima_msg_notificada", mid).apply();
                    String tipoMsg = ultimaMsg.optString("tipo", "");
                    String textoMsg = ultimaMsg.optString("texto", "Toque para ver.");
                    if (tipoMsg.contains("vale")) notifyVale("Vale", textoMsg);
                    else notifyMensagem(ultimaMsg.optString("autor", "").contains("cliente")
                        ? "Mensagem do cliente" : "Mensagem da loja", textoMsg);
                }
            }
            if (screen.equals(S_INICIO)) rerender();
            if (corrida != null || !online) {
                if (screen.equals(S_ROTA)) rerender();
                return;
            }
            JSONArray ofertas = Api.arr(d, "ofertas", "fila", "corridas", "entregas", "items");
            JSONObject nova = Api.obj(d, "oferta", "nova_corrida", "proxima");
            if (nova == null && ofertas != null) {
                // fila nao e oferta: so vira Nova corrida quem aguarda aceite
                for (int i = 0; i < ofertas.length(); i++) {
                    JSONObject it = ofertas.optJSONObject(i);
                    if (it == null) continue;
                    String stIt = it.optString("status", "");
                    boolean semAceite = it.isNull("aceita_em")
                        || it.optString("aceita_em", "").isEmpty()
                        || it.optString("aceita_em", "").equals("null");
                    if ((stIt.equals("atribuida") || stIt.equals("a_caminho")) && semAceite) { nova = it; break; }
                }
            }
            if (nova != null && corridaId(nova).length() > 0) {
                String id = corridaId(nova);
                if (!id.equals(seenOfferId)) {
                    seenOfferId = id; oferta = nova;
                    // uma notificação por corrida, mesmo reabrindo o app
                    if (!id.equals(prefs.getString("notified_offer_id", ""))) {
                        prefs.edit().putString("notified_offer_id", id)
                            .putString("oferta_json", nova.toString()).apply();
                        notifyCorrida("Nova corrida solicitada!", "Toque para ver e aceitar.");
                    } else if (notifAtiva(CH_CORRIDA)) vibrate(new long[]{0, 400, 150, 400, 150, 600});
                    if (!screen.equals(S_OFERTA)) render(S_OFERTA); else rerender();
                } else if (screen.equals(S_OFERTA)) { oferta = nova; }
            } else if (screen.equals(S_OFERTA)) {
                oferta = null; seenOfferId = "";
                aviso = "A corrida não está mais disponível."; render(S_INICIO);
            }
        });
    }
    boolean alertaAberto = false;
    void pollAlertas() {
        call("alertas", new JSONObject(), false, r -> {
            if (!r.ok()) return;
            aplicarAtualizacaoApp(Api.data(r.json));
            if (alertaAberto) return;
            JSONArray lista = Api.arr(Api.data(r.json), "alertas");
            if (lista == null) return;
            for (int i = 0; i < lista.length(); i++) {
                JSONObject a = lista.optJSONObject(i);
                if (a == null) continue;
                String st = a.optString("status", "");
                if (!st.equals("enviado") && !st.equals("lido")) continue;
                String id = a.optString("id", "");
                String vistos = prefs.getString("alertas_notificados", "");
                if (!id.isEmpty() && ("," + vistos + ",").contains("," + id + ",")
                        && id.equals(prefs.getString("alerta_visto_id", ""))) continue;
                vistos = vistos.isEmpty() ? id : vistos + "," + id;
                if (vistos.length() > 400) vistos = vistos.substring(vistos.length() - 400);
                prefs.edit().putString("alerta_visto_id", id)
                    .putString("alertas_notificados", vistos)
                    .putString("alerta_pendente_json", a.toString()).apply();
                String tipoAlerta = a.optString("tipo", "").toLowerCase(Locale.ROOT);
                if (tipoAlerta.contains("vale")) {
                    JSONObject v = Api.obj(a, "vale", "vale_pendente");
                    if (v == null && a.has("valor_centavos")) v = a;
                    if (v != null) registrarVale(v, true);
                    else notifyVale("Vale", a.optString("texto", "A loja falou do seu vale."));
                    break;
                }
                if (tipoAlerta.contains("corrida") && !tipoAlerta.contains("cancel"))
                    notifyCorrida("Nova corrida solicitada!", a.optString("texto", "Toque para ver e aceitar."));
                else if (tipoAlerta.contains("pagamento") || tipoAlerta.contains("repasse")
                        || tipoAlerta.contains("pix"))
                    notifyVale("Pagamento", a.optString("texto", "Toque para ver."));
                else if (tipoAlerta.contains("cancel") || tipoAlerta.contains("aviso")
                        || tipoAlerta.contains("central"))
                    notifyAviso("Aviso da central", a.optString("texto", "Toque para ver."));
                else notifyMensagem("Mensagem da loja", a.optString("texto", "Toque para ver."));
                mostrarAlerta(a);
                break;
            }
        });
    }
    void mostrarAlerta(JSONObject a) {
        alertaAberto = true;
        String texto = a.optString("texto", "");
        String de = a.optString("enviado_por_nome", "");
        EditText resp = new EditText(this);
        resp.setHint("Responder (opcional)"); estilizarCampoDialog(resp);
        mostrarDialogo(new AlertDialog.Builder(this)
            .setTitle("Mensagem da loja" + (de.isEmpty() ? "" : " · " + de))
            .setMessage(Api.mascararTexto(this, texto)).setView(resp).setCancelable(false)
            .setPositiveButton("Confirmar", (d, w) -> responderAlerta(a, "confirmar", resp.getText().toString()))
            .setNegativeButton("Recusar", (d, w) -> responderAlerta(a, "recusar", resp.getText().toString()))
            .setNeutralButton("Responder", (d, w) -> responderAlerta(a, "responder", resp.getText().toString())));
    }
    void responderAlerta(JSONObject a, String acao, String texto) {
        alertaAberto = false;
        JSONObject b = new JSONObject();
        try { b.put("id", a.optLong("id")); b.put("acao", acao); b.put("texto", texto); }
        catch (Exception ignored) {}
        call("alerta_responder", b, true, r -> toast(r.ok() ? "Resposta enviada p/ a loja." : r.message()));
    }
    // Sons próprios (res/raw): corrida = 3 bipes ascendentes fortes;
    // mensagem da loja = 2 dings suaves. Canais separados p/ o entregador
    // reconhecer pelo ouvido e ajustar cada um nas configurações do Android.
    static final String CH_CORRIDA = "corridas_v2", CH_MENSAGEM = "mensagens_loja",
        CH_AVISO = "avisos_central", CH_VALE = "vale_pagamento";
    // Interruptor por tipo (Perfil → Notificações), salvo no aparelho e
    // valendo na hora: desligado = sem notificação, sem som e sem vibração
    // daquele tipo (a tela/banner dentro do app continua aparecendo).
    // Padrão ligado p/ não mudar o comportamento de quem já usa.
    String notifPref(String canal) {
        if (CH_CORRIDA.equals(canal)) return "notif_corrida";
        if (CH_MENSAGEM.equals(canal)) return "notif_mensagem";
        if (CH_VALE.equals(canal)) return "notif_vale_pagamento";
        if (CH_AVISO.equals(canal)) return "notif_aviso";
        return "";
    }
    boolean notifAtiva(String canal) {
        String pref = notifPref(canal);
        return pref.isEmpty() || prefs == null || prefs.getBoolean(pref, true);
    }
    int notifId(String canal) {
        if (CH_CORRIDA.equals(canal)) return 7001;
        if (CH_MENSAGEM.equals(canal)) return 7002;
        if (CH_AVISO.equals(canal)) return 7003;
        if (CH_VALE.equals(canal)) return 7004;
        return 7000;
    }
    void definirNotif(String canal, boolean ligada) {
        String pref = notifPref(canal);
        if (pref.isEmpty()) return;
        prefs.edit().putBoolean(pref, ligada).apply();
        if (!ligada) try { // tira da bandeja a que já estava lá
            NotificationManager nm = (NotificationManager) getSystemService(NOTIFICATION_SERVICE);
            if (nm != null) nm.cancel(notifId(canal));
        } catch (Exception ignored) {}
    }
    Uri somUri(String nome) {
        int id = getResources().getIdentifier(nome, "raw", getPackageName());
        return id == 0 ? RingtoneManager.getDefaultUri(RingtoneManager.TYPE_NOTIFICATION)
            : Uri.parse("android.resource://" + getPackageName() + "/" + id);
    }
    void garantirCanaisNotificacao() { Notificacoes.garantirCanais(this); }
    void notifyCorrida(String titulo, String texto) {
        Notificacoes.mostrar(this, Notificacoes.CH_CORRIDA, "🛵 " + titulo, texto, "oferta");
    }
    void notifyMensagem(String titulo, String texto) {
        Notificacoes.mostrar(this, Notificacoes.CH_MENSAGEM, "🏪 " + titulo, texto, "chat");
    }
    void notifyVale(String titulo, String texto) {
        Notificacoes.mostrar(this, Notificacoes.CH_VALE, "💸 " + titulo, texto, "vale");
    }
    void notifyAviso(String titulo, String texto) {
        Notificacoes.mostrar(this, Notificacoes.CH_AVISO, titulo, texto, "alertas");
    }
    /** Toca o som do canal p/ o entregador reconhecer (Perfil → Notificações). */
    void tocarSom(String nome) {
        try {
            MediaPlayer mp = new MediaPlayer();
            mp.setAudioAttributes(new AudioAttributes.Builder()
                .setUsage(AudioAttributes.USAGE_NOTIFICATION).build());
            mp.setDataSource(this, somUri(nome));
            mp.setOnCompletionListener(MediaPlayer::release);
            mp.prepare(); mp.start();
        } catch (Exception e) { toast("Não consegui tocar o som neste aparelho."); }
    }
    void vibrate() { vibrate(new long[]{0, 300, 150, 300}); }
    void vibrate(long[] padrao) {
        try {
            Vibrator v = (Vibrator) getSystemService(VIBRATOR_SERVICE);
            if (v == null) return;
            if (Build.VERSION.SDK_INT >= 26) v.vibrate(VibrationEffect.createWaveform(padrao, -1));
            else v.vibrate(padrao, -1);
        } catch (Exception ignored) {}
    }

    // ---------- foto (câmera/galeria) ----------
    void pickPhoto(String alvo) {
        fotoAlvo = alvo;
        String[] opts = {"Tirar foto", "Escolher da galeria"};
        new AlertDialog.Builder(this).setTitle("Foto").setItems(opts, (d, w) -> {
            if (w == 0) {
                if (checkSelfPermission(Manifest.permission.CAMERA) != PackageManager.PERMISSION_GRANTED) {
                    requestPermissions(new String[]{Manifest.permission.CAMERA}, 77);
                }
                try {
                    Intent cam = new Intent(MediaStore.ACTION_IMAGE_CAPTURE);
                    // foto em resolucao cheia via MediaStore (sem biblioteca externa)
                    try {
                        android.content.ContentValues cv = new android.content.ContentValues();
                        cv.put(MediaStore.Images.Media.DISPLAY_NAME, "entregador-" + System.currentTimeMillis() + ".jpg");
                        cv.put(MediaStore.Images.Media.MIME_TYPE, "image/jpeg");
                        Uri uri = getContentResolver().insert(MediaStore.Images.Media.EXTERNAL_CONTENT_URI, cv);
                        if (uri != null) {
                            prefs.edit().putString("foto_uri", uri.toString()).apply();
                            cam.putExtra(MediaStore.EXTRA_OUTPUT, uri);
                            cam.addFlags(Intent.FLAG_GRANT_WRITE_URI_PERMISSION | Intent.FLAG_GRANT_READ_URI_PERMISSION);
                        }
                    } catch (Exception ignored) {}
                    startActivityForResult(cam, 1001);
                } catch (Exception e) { toast("Câmera não encontrada neste aparelho."); }
            } else {
                Intent i = new Intent(Intent.ACTION_GET_CONTENT); i.setType("image/*");
                try { startActivityForResult(Intent.createChooser(i, "Escolher foto"), 1002); }
                catch (Exception e) { toast("Galeria não encontrada neste aparelho."); }
            }
        }).show();
    }
    @Override protected void onActivityResult(int req, int res, Intent data) {
        super.onActivityResult(req, res, data);
        if (req == 2001 || req == 2002) { resultadoBackup(req, res, data); return; }
        if (res != RESULT_OK) return;
        final Intent dados = data == null ? new Intent() : data;
        exec.execute(() -> {
            String b64 = "";
            try {
                Bitmap bmp = null;
                if (req == 1001) {
                    String fu = prefs.getString("foto_uri", "");
                    if (!fu.isEmpty()) {
                        try {
                            InputStream in = getContentResolver().openInputStream(Uri.parse(fu));
                            bmp = BitmapFactory.decodeStream(in); if (in != null) in.close();
                        } catch (Exception ignored) {}
                        prefs.edit().remove("foto_uri").apply();
                    }
                    if (bmp == null && dados.getExtras() != null) bmp = (Bitmap) dados.getExtras().get("data");
                }
                else if (req == 1002 && dados.getData() != null) {
                    InputStream in = getContentResolver().openInputStream(dados.getData());
                    bmp = BitmapFactory.decodeStream(in); if (in != null) in.close();
                }
                if (bmp != null) {
                    int max = 1280;
                    if (bmp.getWidth() > max || bmp.getHeight() > max) {
                        float s = Math.min((float) max / bmp.getWidth(), (float) max / bmp.getHeight());
                        bmp = Bitmap.createScaledBitmap(bmp, Math.round(bmp.getWidth() * s), Math.round(bmp.getHeight() * s), true);
                    }
                    ByteArrayOutputStream out = new ByteArrayOutputStream();
                    bmp.compress(Bitmap.CompressFormat.JPEG, 80, out);
                    b64 = Base64.encodeToString(out.toByteArray(), Base64.NO_WRAP);
                }
            } catch (Exception ignored) {}
            final String foto = b64;
            ui.post(() -> {
                if (foto.isEmpty()) { toast("Não consegui ler a foto. Tente de novo."); return; }
                if (fotoAlvo.startsWith("doc:")) docFotos.put(fotoAlvo.substring(4), foto);
                else if (fotoAlvo.equals("comprovacao")) proofFotoB64 = foto;
                else if (fotoAlvo.equals("ocorrencia")) ocorrenciaFotoB64 = foto;
                else docFotos.put(fotoAlvo, foto);
                toast("Foto anexada.");
                if (!motivoDevolucaoPendente.isEmpty()) {
                    String motivo = motivoDevolucaoPendente;
                    motivoDevolucaoPendente = "";
                    enviarNaoConsegui(motivo);
                    return;
                }
                rerender();
            });
        });
    }

    // ---------- campos da corrida (aliases) ----------
    String lojaNome(JSONObject c) {
        JSONObject l = Api.obj(c, "loja", "coleta", "origem");
        String n = l != null ? Api.first(l, "nome", "name") : "";
        if (n.isEmpty()) n = Api.first(c, "loja_nome", "coleta_nome", "origem_nome");
        return n.isEmpty() ? "Loja" : n;
    }
    String lojaEndereco(JSONObject c) {
        JSONObject l = Api.obj(c, "loja", "coleta", "origem");
        String e = l != null ? Api.first(l, "endereco", "endereço", "address") : "";
        if (e.isEmpty()) e = Api.first(c, "loja_endereco", "coleta_endereco", "origem_endereco", "endereco_coleta");
        return e;
    }
    String lojaTel(JSONObject c) {
        JSONObject l = Api.obj(c, "loja", "coleta", "origem");
        String t = l != null ? Api.first(l, "telefone", "celular", "fone") : "";
        if (t.isEmpty()) t = Api.first(c, "loja_telefone", "coleta_telefone");
        return t;
    }
    String clienteNome(JSONObject c) {
        JSONObject cl = Api.obj(c, "cliente", "destinatario", "destino");
        String n = cl != null ? Api.first(cl, "nome", "name") : "";
        if (n.isEmpty()) n = Api.first(c, "cliente_nome", "destinatario_nome");
        return n.isEmpty() ? "Cliente" : n;
    }
    String clienteEndereco(JSONObject c) {
        JSONObject cl = Api.obj(c, "cliente", "destinatario", "destino");
        String e = cl != null ? Api.first(cl, "endereco", "endereço", "address") : "";
        if (e.isEmpty()) e = Api.first(c, "cliente_endereco", "endereco_entrega", "destino_endereco", "endereco");
        String comp = Api.first(c, "complemento"); if (cl != null && comp.isEmpty()) comp = Api.first(cl, "complemento");
        String ref = Api.first(c, "referencia", "ponto_referencia"); if (cl != null && ref.isEmpty()) ref = Api.first(cl, "referencia");
        if (!comp.isEmpty()) e += "\nComplemento: " + comp;
        if (!ref.isEmpty()) e += "\nReferência: " + ref;
        return e;
    }
    String clienteTel(JSONObject c) {
        JSONObject cl = Api.obj(c, "cliente", "destinatario", "destino");
        String t = cl != null ? Api.first(cl, "telefone", "celular", "fone") : "";
        if (t.isEmpty()) t = Api.first(c, "cliente_telefone", "telefone_cliente", "telefone");
        return t;
    }
    String bairroDe(JSONObject c, boolean coleta) {
        JSONObject o = coleta ? Api.obj(c, "loja", "coleta", "origem") : Api.obj(c, "cliente", "destino", "destinatario");
        String b = o != null ? Api.first(o, "bairro") : "";
        if (b.isEmpty()) b = Api.first(c, coleta ? "bairro_coleta" : "bairro_entrega", coleta ? "coleta_bairro" : "entrega_bairro", "bairro");
        return b;
    }
    boolean mostrarValor(JSONObject c) {
        return c != null && c.optBoolean("mostrar_valor_entrega", false);
    }
    String ganho(JSONObject c) {
        return Api.money(c, "ganho_centavos", "ganho", "valor_entregador", "taxa_entregador", "valor_corrida", "ganho_estimado");
    }
    /** Total do cliente já encerrado/histórico: respeita o olhinho. */
    String totalCobrar(JSONObject c) {
        return Api.money(c, "total_centavos", "total", "valor_total", "total_cobrar", "valor_cobrar", "cobrar");
    }
    /** Total que SERÁ cobrado do cliente (não pago): exceção, sempre visível. */
    String totalCobrarVisivel(JSONObject c) {
        return Api.moneyVisivel(c, "total_centavos", "total", "valor_total", "total_cobrar", "valor_cobrar", "cobrar");
    }
    String formaPagamento(JSONObject c) {
        JSONObject p = Api.obj(c, "pagamento", "cobranca", "cobrança");
        String f = p != null ? Api.first(p, "forma", "tipo", "metodo") : "";
        if (f.isEmpty()) f = Api.first(c, "forma_pagamento", "pagamento_forma", "forma", "tipo_pagamento");
        return f.toLowerCase(Locale.ROOT);
    }
    String formaLabel(String f) {
        if (f.contains("pix")) return "Pix na entrega";
        if (f.contains("cart") || f.contains("maquin")) return "Cartão na maquininha";
        if (f.contains("dinheiro") || f.contains("especie") || f.contains("espécie")) return "Dinheiro";
        if (f.contains("pago") || f.contains("online") || f.contains("pre")) return "Já pago online";
        if (f.contains("link") || f.contains("checkout")) return "Link de pagamento";
        if (f.contains("boleto")) return "Boleto";
        return f.isEmpty() ? "A confirmar com a loja" : f;
    }
    boolean jaPago(JSONObject c) {
        String f = formaPagamento(c);
        JSONObject p = Api.obj(c, "pagamento", "cobranca");
        String sit = p != null ? Api.first(p, "situacao", "status") : Api.first(c, "pagamento_situacao", "situacao_pagamento");
        return f.contains("pago") || f.contains("online") || sit.toLowerCase(Locale.ROOT).contains("pago")
            || c.optBoolean("ja_pago", false) || c.optBoolean("pago_online", false)
            || Pagamentos.algumaPaga(c, config);
    }
    String distancia(JSONObject c) {
        String d = Api.first(c, "distancia_km", "distancia", "km");
        if (d.isEmpty()) return "";
        try { return String.format(Locale.forLanguageTag("pt-BR"), "%.1f km", Double.parseDouble(d.replace(",", "."))); }
        catch (Exception e) { return d; }
    }
    void navegar(String endereco, JSONObject c, boolean coleta) {
        String lat = "", lng = "";
        JSONObject o = coleta ? Api.obj(c, "loja", "coleta", "origem") : Api.obj(c, "cliente", "destino", "destinatario");
        if (o != null) { lat = Api.first(o, "lat", "latitude"); lng = Api.first(o, "lng", "lon", "longitude"); }
        if (lat.isEmpty()) { lat = Api.first(c, coleta ? "coleta_lat" : "entrega_lat", "lat", "latitude"); lng = Api.first(c, coleta ? "coleta_lng" : "entrega_lng", "lng", "longitude"); }
        String destino = (!lat.isEmpty() && !lng.isEmpty()) ? lat + "," + lng : endereco;
        navegarDestino(destino, null);
    }
    /** app: "maps" | "waze" | null = preferência do entregador/perguntar. */
    void navegarDestino(String destino, String app) {
        if (destino == null || destino.trim().isEmpty()) { toast("Endereço não informado."); return; }
        String pref = app != null ? app : prefs.getString("navegacao", "perguntar");
        if (pref.equals("waze")) abrirWaze(destino);
        else if (pref.equals("maps")) abrirMaps(destino);
        else new AlertDialog.Builder(this).setTitle("Navegar com")
            .setItems(new String[]{"Google Maps", "Waze"}, (d, w) -> { if (w == 0) abrirMaps(destino); else abrirWaze(destino); })
            .show();
    }
    void abrirMaps(String destino) {
        try {
            Intent i = new Intent(Intent.ACTION_VIEW,
                Uri.parse("google.navigation:q=" + Uri.encode(destino)));
            i.setPackage("com.google.android.apps.maps");
            startActivity(i);
        } catch (Exception e) {
            try { startActivity(new Intent(Intent.ACTION_VIEW,
                Uri.parse("https://www.google.com/maps/dir/?api=1&destination=" + Uri.encode(destino)))); }
            catch (Exception e2) { toast("Não consegui abrir o mapa."); }
        }
    }
    void abrirWaze(String destino) {
        try {
            String url = destino.contains(",") && destino.matches("[-0-9.]+,[-0-9.]+")
                ? "https://waze.com/ul?ll=" + destino + "&navigate=yes"
                : "https://waze.com/ul?q=" + Uri.encode(destino) + "&navigate=yes";
            startActivity(new Intent(Intent.ACTION_VIEW, Uri.parse(url)));
        } catch (Exception e) { toast("Waze não encontrado. Abrindo no Maps."); abrirMaps(destino); }
    }
    void ligar(String tel) {
        if (tel == null || tel.trim().isEmpty()) { toast("Telefone não informado."); return; }
        try { startActivity(new Intent(Intent.ACTION_DIAL, Uri.parse("tel:" + tel.replaceAll("[^0-9+]", "")))); }
        catch (Exception e) { toast("Não consegui abrir o telefone."); }
    }
    /** WhatsApp do cliente: campo próprio quando vier, senão o telefone. */
    String clienteWhatsapp(JSONObject c) {
        JSONObject cl = Api.obj(c, "cliente", "destinatario", "destino");
        String t = cl != null ? Api.first(cl, "whatsapp", "telefone_whatsapp",
            "celular_whatsapp") : "";
        if (t.isEmpty()) t = Api.first(c, "cliente_whatsapp", "whatsapp_cliente",
            "whatsapp");
        return t.isEmpty() ? clienteTel(c) : t;
    }
    /** Telefone BR p/ wa.me: só dígitos com DDI 55 ("" se não der). */
    static String telefoneWhatsApp(String tel) {
        if (tel == null) return "";
        String d = tel.replaceAll("[^0-9]", "");
        if (d.startsWith("55") && (d.length() == 12 || d.length() == 13)) return d;
        if (d.length() == 10 || d.length() == 11) return "55" + d;
        return "";
    }
    /** Abre a conversa do WhatsApp com o cliente da entrega. */
    void abrirWhatsAppCliente(JSONObject c) {
        String numero = telefoneWhatsApp(clienteWhatsapp(c));
        if (numero.isEmpty()) {
            toast("Telefone do cliente não informado nesta entrega.");
            return;
        }
        String pedido = Api.first(c, "numero", "pedido_numero", "id");
        String msg = "Olá" + (clienteNome(c).equals("Cliente") ? ""
                : ", " + clienteNome(c).split(" ")[0])
            + "! Sou o entregador da " + brandName()
            + (pedido.isEmpty() ? ", estou com seu pedido."
                : ", estou com seu pedido nº " + pedido + ".");
        String url = "https://wa.me/" + numero + "?text=" + Uri.encode(msg);
        try {
            Intent i = new Intent(Intent.ACTION_VIEW, Uri.parse(url));
            i.setPackage("com.whatsapp");
            startActivity(i);
        } catch (Exception e) {
            try { startActivity(new Intent(Intent.ACTION_VIEW, Uri.parse(url))); }
            catch (Exception e2) {
                toast("Não consegui abrir o WhatsApp neste aparelho.");
            }
        }
    }
    /** Atalhos visíveis na corrida: WhatsApp ou ligação p/ o cliente. */
    void botoesContatoCliente(JSONObject c) {
        if (c == null) return;
        boolean temTel = !telefoneWhatsApp(clienteWhatsapp(c)).isEmpty()
            || !clienteTel(c).trim().isEmpty();
        if (!temTel) {
            sub("📞 Telefone do cliente não informado nesta entrega — "
                + "use o chat com a central.");
            return;
        }
        rowBtns("💬 WhatsApp do cliente", v -> abrirWhatsAppCliente(c),
            "📞 Ligar p/ cliente", v -> ligar(clienteTel(c).isEmpty()
                ? clienteWhatsapp(c) : clienteTel(c)));
    }

    /** Envia mudança de status pela rota evento; sem internet entra na fila (ordem preservada). */
    void enviarEvento(String status, String acao, JSONObject extra, Cb cb) {
        JSONObject b = corrida != null ? idBody(corridaId(corrida)) : new JSONObject();
        try {
            b.put("event_id", UUID.randomUUID().toString());
            b.put("status", status); b.put("acao", acao);
            // nome que o servidor reconhece (aceite quebrava sem isto)
            String ev = acao.equals("aceitar") ? "aceitar"
                : acao.equals("iniciar_entrega") ? "iniciar"
                : acao.equals("cheguei_destino") ? "cheguei_cliente"
                : acao.equals("nao_consegui_entregar") ? "nao_consegui" : acao;
            b.put("evento", ev);
            b.put("occurred_at", nowIso());
            if (extra != null) {
                java.util.Iterator<String> it = extra.keys();
                while (it.hasNext()) { String k = it.next(); b.put(k, extra.opt(k)); }
            }
        } catch (Exception ignored) {}
        putLocation(b);
        call("evento", b, true, r -> {
            if (r.code == 0) {
                store.enqueue("evento", b); updateOfflineBar();
                toast("Sem conexão: registrado no aparelho e será enviado em ordem.");
                // avança localmente p/ não travar o motoboy na rua
                if (corrida != null) { try { corrida.put("status", status); } catch (Exception ignored) {} saveCorrida(); }
                Api.Result fake = new Api.Result(); fake.code = 200; fake.json = new JSONObject();
                cb.done(fake);
            } else cb.done(r);
        });
    }
    void aplicarCorridaResposta(Api.Result r) {
        JSONObject d = Api.data(r.json);
        JSONObject c = Api.obj(d, "corrida", "entrega", "corrida_ativa", "ativa");
        if (c == null && corridaId(d).length() > 0 && (d.has("status") || d.has("loja") || d.has("cliente"))) c = d;
        if (c != null) { corrida = c; saveCorrida(); }
    }

    // ================= T01 Abertura / servidor =================
    /** Logo do app (ícone da moto) como ImageView centrada. */
    ImageView logoView(int tamanhoDp) {
        ImageView iv = new ImageView(this);
        int res = getResources().getIdentifier("ic_launcher", "mipmap", getPackageName());
        if (res != 0) iv.setImageResource(res);
        iv.setContentDescription("Master Entregas");
        LinearLayout.LayoutParams lp = new LinearLayout.LayoutParams(dp(tamanhoDp), dp(tamanhoDp));
        lp.gravity = Gravity.CENTER_HORIZONTAL; lp.bottomMargin = dp(16);
        iv.setLayoutParams(lp);
        content.addView(iv);
        return iv;
    }
    void telaSplash() {
        // abertura animada: fundo da marca, moto entrando da esquerda com
        // leve balanço, nome e empresa surgindo; o boot segue após 1,8s
        root.setBackgroundColor(bg());
        spacer(70);
        ImageView logo = logoView(190);
        TextView n = txt("Master Entregas", 36, true, textColor()); n.setGravity(Gravity.CENTER);
        String emp = brandName();
        TextView s = txt(emp.equals("Master Entregas") ? "Entregas da sua loja" : "Entregas para " + emp,
            19, false, muted()); s.setGravity(Gravity.CENTER);
        ProgressBar pb = new ProgressBar(this);
        pb.setIndeterminateTintList(ColorStateList.valueOf(accent()));
        LinearLayout.LayoutParams lp = new LinearLayout.LayoutParams(dp(44), dp(44));
        lp.gravity = Gravity.CENTER_HORIZONTAL; lp.topMargin = dp(28);
        pb.setLayoutParams(lp); content.addView(pb);
        logo.setTranslationX(-dp(340)); logo.setAlpha(0f);
        n.setAlpha(0f); n.setTranslationY(dp(24));
        s.setAlpha(0f);
        logo.animate().translationX(0).alpha(1f).setDuration(850)
            .setInterpolator(new OvershootInterpolator(1.4f)).start();
        n.animate().alpha(1f).translationY(0).setStartDelay(380).setDuration(450).start();
        s.animate().alpha(1f).setStartDelay(650).setDuration(450).start();
    }
    void telaServidor() {
        cabecalho("🏪", "Conectar à loja", "Endereço do Painel e código da loja. Você só faz isso uma vez.", "#2563EB");
        label("Endereço do Painel");
        EditText url = inputText("ex.: painel.sualoja.com.br", prefs.getString("painel_url", ""));
        label("Código da loja (base)");
        EditText base = input("ex.: 1", prefs.getString("base_id", ""), InputType.TYPE_CLASS_TEXT);
        if (!erroTela.isEmpty()) txt(erroTxt(), 17, true, vermelho());
        btnPrimary("Conectar", v -> {
            String u = Api.normalizePainel(url.getText().toString());
            if (u.isEmpty()) { erroTela = "Informe o endereço do Painel."; rerender(); return; }
            prefs.edit().putString("painel_url", u).putString("base_id", base.getText().toString().trim()).apply();
            carregando = true; rerender();
            call("config", new JSONObject(), false, r -> {
                carregando = false;
                if (r.ok()) {
                    aplicarConfig(r.json);
                    erroTela = ""; render(loggedIn() ? S_INICIO : S_LOGIN);
                } else { erroTela = r.message(); rerender(); }
            });
        });
        if (carregando) loadingState("Conectando ao Painel…");
        sub("Use o endereço que a loja te passou. Prefira endereço com https://.");
    }

    // ================= T02 Login / recuperar =================
    /** Envia o login (código de acesso ou celular/e-mail+senha) e segue o fluxo. */
    void fazerLogin(JSONObject b, String loginId) {
        carregando = true; erroTela = ""; rerender();
        call("login", b, true, r -> {
            carregando = false;
            if (!r.ok()) { erroTela = r.message(); rerender(); return; }
            JSONObject d = Api.data(r.json);
            String tok = Api.first(d, "token", "access_token", "sessao");
            if (tok.isEmpty()) tok = Api.first(r.json, "token", "access_token");
            if (tok.isEmpty()) { erroTela = "O Painel não devolveu a sessão. Fale com a central."; rerender(); return; }
            SharedPreferences.Editor e = prefs.edit().putString("token", tok)
                .remove("sem_vinculo");
            if (loginId != null && !loginId.isEmpty()) e.putString("login_id", loginId);
            e.apply();
            JSONObject ent = Api.obj(d, "entregador", "perfil", "usuario", "driver");
            perfil = ent != null ? ent : d; savePerfil();
            // entrou com senha: guarda como padrão (criptografada, só
            // neste aparelho) p/ trocar Pix não pedir de novo
            String pwLogin = b.optString("senha", "");
            if (!pwLogin.isEmpty()) Seguranca.guardarSenhaPadrao(this, pwLogin);
            erroTela = "";
            String sit = situacao();
            if (semVinculoSituacao(sit)) entrarModoPessoal("Seu vínculo com a empresa foi encerrado. Fale com a central se foi engano.");
            else if (sit.contains("pend") || sit.contains("analise") || sit.contains("análise") || sit.contains("recus")) render(S_ANALISE);
            else if (!prefs.getBoolean("permissoes_vistas", false)) render(S_PERMISSOES);
            else { render(S_INICIO); pollFila(); }
        });
    }
    void telaLogin() {
        LinearLayout hero = new LinearLayout(this); hero.setOrientation(LinearLayout.VERTICAL);
        hero.setGravity(Gravity.CENTER_HORIZONTAL); hero.setPadding(dp(20), dp(20), dp(20), dp(18));
        GradientDrawable hg = new GradientDrawable(GradientDrawable.Orientation.TL_BR,
            new int[]{Color.parseColor("#7C2D12"), Color.parseColor("#EA580C"),
                Color.parseColor("#D97706")});
        hg.setCornerRadius(dp(24)); hero.setBackground(hg); hero.setElevation(dp(3));
        LinearLayout.LayoutParams hlp = new LinearLayout.LayoutParams(-1, -2);
        hlp.bottomMargin = dp(18); hero.setLayoutParams(hlp); content.addView(hero);
        TextView moto = tvEm(hero, "🛵", 54, false, Color.WHITE); moto.setGravity(Gravity.CENTER);
        TextView nome = tvEm(hero, "Master Entregas", 32, true, Color.WHITE);
        nome.setGravity(Gravity.CENTER);
        String emp = brandName();
        TextView para = tvEm(hero, semVinculo()
            ? "Vincule-se a uma empresa para receber corridas dela. Seu Meu bolso continua abaixo."
            : emp.equals("Master Entregas")
            ? "Entre para receber corridas." : "Você entrega para " + emp + ".",
            17, false, Color.argb(235, 255, 255, 255)); para.setGravity(Gravity.CENTER);
        if (!loginAlt) {
            // caminho principal: código de acesso que a loja passou
            label("Código de acesso");
            EditText codigo = input("Digite seu código de acesso", "",
                InputType.TYPE_CLASS_TEXT | InputType.TYPE_TEXT_FLAG_CAP_CHARACTERS);
            codigo.setTextSize(22); codigo.setGravity(Gravity.CENTER);
            if (!erroTela.isEmpty()) txt(erroTxt(), 17, true, vermelho());
            btnPrimary(carregando ? "Entrando…" : "Entrar", v -> {
                String cod = codigo.getText().toString().trim();
                if (cod.isEmpty()) { erroTela = "Digite o código de acesso que a loja te passou."; rerender(); return; }
                fazerLogin(body("codigo_acesso", cod), "");
            });
            sub("O código de acesso é o que a loja te passou. Sem ele, fale com a central.");
        } else {
            label("Celular ou e-mail");
            EditText id = inputText("Seu celular ou e-mail", prefs.getString("login_id", ""));
            label("Senha");
            EditText senha = input("Sua senha", "", InputType.TYPE_CLASS_TEXT | InputType.TYPE_TEXT_VARIATION_PASSWORD);
            if (!erroTela.isEmpty()) txt(erroTxt(), 17, true, vermelho());
            btnPrimary(carregando ? "Entrando…" : "Entrar", v -> {
                String login = id.getText().toString().trim(), pw = senha.getText().toString();
                if (login.isEmpty() || pw.isEmpty()) { erroTela = "Preencha celular/e-mail e senha."; rerender(); return; }
                fazerLogin(body("login", login, "celular", login, "email", login, "senha", pw, "password", pw), login);
            });
            btnOutline("Esqueci minha senha", v -> render(S_RECUPERAR));
            btnOutline("Ainda não tenho cadastro", v -> render(S_CADASTRO));
        }
        // alternativa discreta, sem competir com o código de acesso
        Button alt = new Button(this);
        alt.setTextSize(16);
        estilizarBotao(alt, loginAlt ? "Entrar com código de acesso"
            : "Entrar com celular/e-mail e senha", false);
        alt.setMinHeight(dp(52));
        LinearLayout.LayoutParams alp = new LinearLayout.LayoutParams(-1, dp(52));
        alp.topMargin = dp(10); alt.setLayoutParams(alp);
        alt.setOnClickListener(v -> { loginAlt = !loginAlt; erroTela = ""; rerender(); });
        content.addView(alt);
        if (!apkIdentificado()) btnOutline("Trocar endereço da loja", v -> render(S_SERVIDOR));
        menuItem("👛", "Meu bolso", "Meus ganhos e custos — só neste aparelho", "#9333EA", v -> render(S_PESSOAL));
        menuItem("🔒", "Privacidade", "O que vai para a loja e o que fica com você", "#475569",
            v -> { privacidadeVolta = S_LOGIN; render(S_PRIVACIDADE); });
        spacer(10);
        TextView dev = txt("Desenvolvido por " + desenvolvedor(), 14, false, muted());
        dev.setGravity(Gravity.CENTER);
    }
    void telaRecuperar() {
        cabecalho("🔑", "Recuperar senha", "A central envia as instruções para criar uma senha nova.", "#7C3AED");
        label("Celular ou e-mail");
        EditText id = inputText("Seu celular ou e-mail", prefs.getString("login_id", ""));
        if (!erroTela.isEmpty()) txt(erroTxt(), 17, true, vermelho());
        btnPrimary(carregando ? "Enviando…" : "Enviar", v -> {
            String login = id.getText().toString().trim();
            if (login.isEmpty()) { erroTela = "Informe celular ou e-mail."; rerender(); return; }
            carregando = true; rerender();
            call("recuperar", body("login", login, "celular", login, "email", login), true, r -> {
                carregando = false;
                if (r.ok()) { aviso = Api.first(Api.data(r.json), "message", "mensagem"); if (aviso.isEmpty()) aviso = "Pedido enviado. Confira seu celular/e-mail."; render(S_LOGIN); }
                else { erroTela = r.message(); rerender(); }
            });
        });
        btnOutline("Voltar para entrar", v -> render(S_LOGIN));
    }

    // ================= T03 Cadastro / T04 Documentos / T05 Análise =================
    void telaCadastro() {
        cabecalho("🛵", "Cadastro de entregador", "Preencha seus dados. Depois os documentos e a loja analisa.", "#EA580C");
        label("Nome completo"); EditText nome = inputText("Seu nome", prefs.getString("cad_nome", ""));
        label("CPF"); EditText cpf = input("000.000.000-00", prefs.getString("cad_cpf", ""), InputType.TYPE_CLASS_TEXT);
        label("Data de nascimento"); EditText nasc = inputText("DD/MM/AAAA", prefs.getString("cad_nasc", ""));
        label("Celular (com DDD)"); EditText cel = input("11 99999-9999", prefs.getString("cad_cel", ""), InputType.TYPE_CLASS_PHONE);
        label("E-mail"); EditText email = input("voce@email.com", prefs.getString("cad_email", ""), InputType.TYPE_CLASS_TEXT | InputType.TYPE_TEXT_VARIATION_EMAIL_ADDRESS);
        label("Endereço"); EditText end = inputText("Rua, número, bairro, cidade", prefs.getString("cad_end", ""));
        label("Crie uma senha"); EditText senha = input("Mínimo 6 caracteres", "", InputType.TYPE_CLASS_TEXT | InputType.TYPE_TEXT_VARIATION_PASSWORD);
        btnOutline(docFotos.containsKey("selfie") ? "✓ Selfie anexada — trocar" : "📷 Tirar selfie", v -> {
            salvarCadastroTemp(nome, cpf, nasc, cel, email, end); pickPhoto("selfie");
        });
        btnOutline("Ler a política de privacidade", v -> {
            salvarCadastroTemp(nome, cpf, nasc, cel, email, end);
            privacidadeVolta = S_CADASTRO; render(S_PRIVACIDADE);
        });
        CheckBox termo = new CheckBox(this);
        termo.setText("Li e aceito os termos de uso e a política de privacidade.");
        termo.setTextSize(16); termo.setTextColor(textColor());
        termo.setButtonTintList(ColorStateList.valueOf(accent()));
        content.addView(termo);
        if (!erroTela.isEmpty()) txt(erroTxt(), 17, true, vermelho());
        btnPrimary(carregando ? "Enviando…" : "Continuar para documentos", v -> {
            salvarCadastroTemp(nome, cpf, nasc, cel, email, end);
            if (nome.getText().toString().trim().isEmpty() || cel.getText().toString().trim().isEmpty()
                || senha.getText().length() < 6) { erroTela = "Preencha nome, celular e senha (mínimo 6)."; rerender(); return; }
            if (!termo.isChecked()) { erroTela = "Aceite os termos para continuar."; rerender(); return; }
            carregando = true; erroTela = ""; rerender();
            JSONObject b = body(
                "nome", nome.getText().toString().trim(), "cpf", cpf.getText().toString().trim(),
                "nascimento", nasc.getText().toString().trim(), "data_nascimento", nasc.getText().toString().trim(),
                "celular", cel.getText().toString().trim(), "email", email.getText().toString().trim(),
                "endereco", end.getText().toString().trim(),
                "senha", senha.getText().toString(), "password", senha.getText().toString(),
                "aceite_termos", true, "aceite_em", nowIso());
            if (docFotos.containsKey("selfie")) try { b.put("selfie_base64", docFotos.get("selfie")); } catch (Exception ignored) {}
            call("cadastro", b, true, r -> {
                carregando = false;
                if (!r.ok()) { erroTela = r.message(); rerender(); return; }
                JSONObject d = Api.data(r.json);
                String tok = Api.first(d, "token", "access_token");
                if (!tok.isEmpty()) prefs.edit().putString("token", tok).remove("sem_vinculo").apply();
                JSONObject e = Api.obj(d, "entregador", "perfil", "usuario");
                if (e != null) { perfil = e; savePerfil(); }
                Seguranca.guardarSenhaPadrao(this, senha.getText().toString());
                prefs.edit().putString("login_id", cel.getText().toString().trim()).apply();
                erroTela = ""; render(S_DOCS);
            });
        });
        btnOutline("Já tenho cadastro — entrar", v -> render(S_LOGIN));
    }
    void salvarCadastroTemp(EditText... campos) {
        String[] keys = {"cad_nome","cad_cpf","cad_nasc","cad_cel","cad_email","cad_end"};
        SharedPreferences.Editor e = prefs.edit();
        for (int i = 0; i < campos.length && i < keys.length; i++) e.putString(keys[i], campos[i].getText().toString());
        e.apply();
    }
    List<String[]> documentosExigidos() {
        List<String[]> out = new ArrayList<>();
        JSONArray arr = Api.arr(config, "documentos_exigidos", "documentos", "docs");
        if (arr != null) for (int i = 0; i < arr.length(); i++) {
            JSONObject o = arr.optJSONObject(i);
            if (o != null) {
                String tipo = Api.first(o, "tipo", "id", "chave", "nome");
                String rotulo = Api.first(o, "rotulo", "label", "titulo", "nome");
                if (!tipo.isEmpty()) out.add(new String[]{tipo, rotulo.isEmpty() ? tipo : rotulo});
            } else {
                String s = arr.optString(i, "");
                if (!s.isEmpty()) out.add(new String[]{s, s});
            }
        }
        if (out.isEmpty()) {
            out.add(new String[]{"cnh", "CNH (frente)"});
            out.add(new String[]{"documento_moto", "Documento da moto"});
            out.add(new String[]{"foto_moto", "Foto da moto com a placa"});
            out.add(new String[]{"selfie", "Selfie"});
        }
        return out;
    }
    void telaDocumentos() {
        cabecalho("🪪", "Documentos e veículo", "Fotos legíveis. A loja confere antes de liberar as corridas.", "#0891B2");
        label("Placa da moto"); EditText placa = inputText("ABC1D23", prefs.getString("vei_placa", ""));
        label("Modelo"); EditText modelo = inputText("Ex.: Honda CG 160", prefs.getString("vei_modelo", ""));
        label("Cor"); EditText cor = inputText("Ex.: vermelha", prefs.getString("vei_cor", ""));
        label("Ano"); EditText ano = input("Ex.: 2022", prefs.getString("vei_ano", ""), InputType.TYPE_CLASS_NUMBER);
        for (String[] doc : documentosExigidos()) {
            final String tipo = doc[0];
            boolean tem = docFotos.containsKey(tipo);
            btnOutline((tem ? "✓ " : "📷 ") + doc[1] + (tem ? " — trocar foto" : " — enviar foto"), v -> {
                prefs.edit().putString("vei_placa", placa.getText().toString())
                    .putString("vei_modelo", modelo.getText().toString())
                    .putString("vei_cor", cor.getText().toString())
                    .putString("vei_ano", ano.getText().toString()).apply();
                pickPhoto("doc:" + tipo);
            });
        }
        if (!erroTela.isEmpty()) txt(erroTxt(), 17, true, vermelho());
        btnPrimary(carregando ? "Enviando…" : "Enviar para análise", v -> {
            prefs.edit().putString("vei_placa", placa.getText().toString())
                .putString("vei_modelo", modelo.getText().toString())
                .putString("vei_cor", cor.getText().toString())
                .putString("vei_ano", ano.getText().toString()).apply();
            if (docFotos.isEmpty()) { erroTela = "Anexe pelo menos um documento."; rerender(); return; }
            carregando = true; erroTela = ""; rerender();
            JSONObject b = body("placa", placa.getText().toString().trim(),
                "modelo", modelo.getText().toString().trim(), "cor", cor.getText().toString().trim(),
                "ano", ano.getText().toString().trim());
            try {
                JSONObject docs = new JSONObject();
                JSONArray lista = new JSONArray();
                for (Map.Entry<String,String> e : docFotos.entrySet()) {
                    docs.put(e.getKey(), e.getValue());
                    lista.put(body("tipo", e.getKey(), "arquivo_base64", e.getValue(), "foto_base64", e.getValue()));
                }
                b.put("documentos", docs); b.put("arquivos", lista);
                b.put("veiculo", body("placa", placa.getText().toString().trim(),
                    "modelo", modelo.getText().toString().trim(), "cor", cor.getText().toString().trim(),
                    "ano", ano.getText().toString().trim()));
            } catch (Exception ignored) {}
            call("documentos", b, true, r -> {
                carregando = false;
                if (r.ok()) { erroTela = ""; aviso = "Documentos enviados para análise."; render(S_ANALISE); }
                else { erroTela = r.message(); rerender(); }
            });
        });
        if (loggedIn()) btnOutline("Voltar", v -> render(S_INICIO));
    }
    void telaAnalise() {
        cabecalho("🔎", "Análise do cadastro", "A loja confere seus dados e documentos.", "#D97706");
        String sit = situacao();
        LinearLayout c = card();
        if (sit.contains("bloque")) {
            cardTxt(c, "⛔ Conta bloqueada", 22, true, vermelho());
            cardTxt(c, Api.first(perfil, "motivo", "motivo_bloqueio", "message").isEmpty()
                ? "Fale com a central da loja para entender o motivo." : Api.first(perfil, "motivo", "motivo_bloqueio"), 17, false, textColor());
        } else if (sit.contains("recus") || sit.contains("reprov")) {
            cardTxt(c, "Cadastro recusado", 22, true, vermelho());
            String motivo = Api.first(perfil, "motivo", "motivo_recusa", "observacao");
            cardTxt(c, motivo.isEmpty() ? "A loja não informou o motivo. Corrija os documentos e reenvie." : "Motivo: " + motivo, 17, false, textColor());
            btnPrimary("Corrigir e reenviar documentos", v -> render(S_DOCS));
        } else if (sit.contains("aprov") || sit.contains("ativo")) {
            cardTxt(c, "✅ Cadastro aprovado!", 22, true, verde());
            cardTxt(c, "Você já pode ficar online e receber corridas.", 17, false, textColor());
            btnGreen("Começar", v -> render(prefs.getBoolean("permissoes_vistas", false) ? S_INICIO : S_PERMISSOES));
        } else {
            cardTxt(c, "⏳ Em análise", 22, true, amarelo());
            cardTxt(c, "A loja está conferindo seus dados e documentos. Avisamos aqui quando aprovar.", 17, false, textColor());
        }
        if (!erroTela.isEmpty()) txt(erroTxt(), 17, true, vermelho());
        btnOutline(carregando ? "Verificando…" : "Verificar de novo", v -> {
            carregando = true; rerender();
            call("perfil", new JSONObject(), false, r -> {
                carregando = false;
                if (r.ok()) { perfil = Api.data(r.json); savePerfil(); erroTela = ""; }
                else erroTela = r.message();
                rerender();
            });
        });
        btnOutline("Sair", v -> sair());
    }

    // ================= T06 Permissões =================
    boolean temLocalizacao() {
        return checkSelfPermission(Manifest.permission.ACCESS_FINE_LOCATION) == PackageManager.PERMISSION_GRANTED
            || checkSelfPermission(Manifest.permission.ACCESS_COARSE_LOCATION) == PackageManager.PERMISSION_GRANTED;
    }
    void telaPermissoes() {
        cabecalho("🛡️", "Permissões", "Para receber corridas e mostrar sua posição à loja e ao cliente.", "#059669");
        LinearLayout c = card();
        linhaInfo(c, "📍", "Localização", "Durante a corrida vai para a loja. Offline, nunca.", "#2563EB");
        linhaInfo(c, "🔔", "Notificações", "Avisar quando chegar corrida nova.", "#EA580C");
        linhaInfo(c, "📷", "Câmera", "Foto dos documentos e da entrega.", "#9333EA");
        linhaInfo(c, "🔋", "Bateria sem restrição", "Rastreamento não para com a tela apagada.", "#16A34A");
        btnPrimary("Permitir localização, notificações e câmera", v -> {
            List<String> ps = new ArrayList<>();
            ps.add(Manifest.permission.ACCESS_FINE_LOCATION);
            ps.add(Manifest.permission.ACCESS_COARSE_LOCATION);
            ps.add(Manifest.permission.CAMERA);
            if (Build.VERSION.SDK_INT >= 33) ps.add(Manifest.permission.POST_NOTIFICATIONS);
            requestPermissions(ps.toArray(new String[0]), 55);
            prefs.edit().putBoolean("permissoes_vistas", true).apply();
            ui.postDelayed(() -> { if (screen.equals(S_PERMISSOES)) rerender(); }, 800);
        });
        if (Build.VERSION.SDK_INT >= 29 && temLocalizacao()
            && checkSelfPermission(Manifest.permission.ACCESS_BACKGROUND_LOCATION) != PackageManager.PERMISSION_GRANTED) {
            btnOutline("Permitir localização em segundo plano", v ->
                requestPermissions(new String[]{Manifest.permission.ACCESS_BACKGROUND_LOCATION}, 56));
            sub("Escolha “Permitir o tempo todo” para o rastreamento continuar com a tela apagada durante a corrida.");
        }
        btnOutline("Liberar bateria sem restrição", v -> {
            try {
                Intent i = new Intent(Settings.ACTION_REQUEST_IGNORE_BATTERY_OPTIMIZATIONS,
                    Uri.parse("package:" + getPackageName()));
                startActivity(i);
            } catch (Exception e) {
                try { startActivity(new Intent(Settings.ACTION_IGNORE_BATTERY_OPTIMIZATION_SETTINGS)); }
                catch (Exception ignored) { toast("Abra Ajustes > Bateria e libere o app."); }
            }
        });
        btnGreen("Continuar", v -> {
            prefs.edit().putBoolean("permissoes_vistas", true).apply();
            render(corrida != null ? stageScreen() : S_INICIO);
            pollFila();
        });
    }

    // ================= T07 Início (visão do entregador, estilo Uber) =================
    /** Alterna online/offline de qualquer tela (botão central da barra). */
    void alternarOnline() {
        if (!online) { setOnline(true); return; }
        if (corrida != null) {
            confirm("Ficar offline?",
                "Você tem uma corrida em andamento. Ficar offline para de receber corridas novas e desliga a localização; a corrida atual continua registrada.",
                "Ficar offline", () -> setOnline(false));
        } else setOnline(false);
    }
    TextView tvEm(LinearLayout pai, String t, float sp, boolean bold, int cor) {
        TextView v = new TextView(this); v.setText(t); v.setTextSize(sp);
        v.setTextColor(cor); if (bold) v.setTypeface(null, Typeface.BOLD);
        v.setLineSpacing(0, 1.12f); pai.addView(v); return v;
    }
    /** Hero com mapa desenhado (ruas, rota e pin) — vida sem depender de rede. */
    View heroMapa() {
        View v = new View(this) {
            @Override protected void onDraw(Canvas cv) {
                int w = getWidth(), h = getHeight();
                Paint p = new Paint(Paint.ANTI_ALIAS_FLAG);
                p.setColor(dark() ? Color.parseColor("#16202B") : Color.parseColor("#DCEFE3"));
                cv.drawRect(0, 0, w, h, p);
                // quarteirões
                p.setColor(dark() ? Color.parseColor("#1E2A38") : Color.parseColor("#CBE7D6"));
                for (int i = 0; i < 5; i++) for (int j = 0; j < 3; j++)
                    cv.drawRoundRect(w * (0.03f + i * 0.2f), h * (0.06f + j * 0.32f),
                        w * (0.16f + i * 0.2f), h * (0.28f + j * 0.32f), dp(8), dp(8), p);
                // ruas
                p.setColor(dark() ? Color.parseColor("#334155") : Color.WHITE);
                p.setStrokeWidth(dp(10)); p.setStrokeCap(Paint.Cap.ROUND);
                cv.drawLine(0, h * 0.72f, w, h * 0.30f, p);
                cv.drawLine(w * 0.22f, h, w * 0.55f, 0, p);
                cv.drawLine(0, h * 0.18f, w, h * 0.55f, p);
                p.setStrokeWidth(dp(5));
                cv.drawLine(w * 0.75f, h, w * 0.9f, 0, p);
                // rota
                p.setColor(online ? Color.parseColor("#22C55E") : Color.parseColor("#94A3B8"));
                p.setStrokeWidth(dp(5));
                Path rota = new Path();
                rota.moveTo(w * 0.14f, h * 0.82f);
                rota.quadTo(w * 0.42f, h * 0.45f, w * 0.62f, h * 0.52f);
                rota.quadTo(w * 0.78f, h * 0.58f, w * 0.86f, h * 0.24f);
                p.setStyle(Paint.Style.STROKE); cv.drawPath(rota, p); p.setStyle(Paint.Style.FILL);
                // pin destino + moto
                p.setColor(Color.parseColor("#EF4444"));
                cv.drawCircle(w * 0.86f, h * 0.22f, dp(13), p);
                p.setColor(Color.WHITE); cv.drawCircle(w * 0.86f, h * 0.22f, dp(5), p);
                p.setTextSize(dp(34)); cv.drawText("🛵", w * 0.08f, h * 0.88f, p);
            }
        };
        v.setLayoutParams(new LinearLayout.LayoutParams(-1, dp(168)));
        return v;
    }
    LinearLayout tileAtalho(String emoji, String rotulo, int cor, View.OnClickListener click) {
        LinearLayout t = new LinearLayout(this); t.setOrientation(LinearLayout.VERTICAL);
        t.setGravity(Gravity.CENTER); t.setPadding(dp(6), dp(14), dp(6), dp(12));
        GradientDrawable g = new GradientDrawable(); g.setColor(surface());
        g.setCornerRadius(dp(18)); g.setStroke(dp(1), border()); t.setBackground(g);
        t.setElevation(dp(1)); t.setClickable(true); t.setOnClickListener(click);
        TextView ic = new TextView(this); ic.setText(emoji); ic.setTextSize(26);
        ic.setGravity(Gravity.CENTER);
        GradientDrawable cg = new GradientDrawable(); cg.setShape(GradientDrawable.OVAL);
        cg.setColor(misturar(surface(), cor, dark() ? 0.45f : 0.22f)); ic.setBackground(cg);
        LinearLayout.LayoutParams ilp = new LinearLayout.LayoutParams(dp(54), dp(54));
        ilp.bottomMargin = dp(8); ic.setLayoutParams(ilp); t.addView(ic);
        TextView lb = new TextView(this); lb.setText(rotulo); lb.setTextSize(14.5f);
        lb.setTypeface(null, Typeface.BOLD); lb.setTextColor(textColor());
        lb.setGravity(Gravity.CENTER); t.addView(lb);
        return t;
    }
    void linhaAtalhos(Object[][] itens) {
        LinearLayout row = new LinearLayout(this); row.setOrientation(LinearLayout.HORIZONTAL);
        LinearLayout.LayoutParams lp = new LinearLayout.LayoutParams(-1, -2);
        lp.bottomMargin = dp(12); row.setLayoutParams(lp); content.addView(row);
        for (int i = 0; i < itens.length; i++) {
            LinearLayout t = tileAtalho((String) itens[i][0], (String) itens[i][1],
                (Integer) itens[i][2], (View.OnClickListener) itens[i][3]);
            LinearLayout.LayoutParams tlp = new LinearLayout.LayoutParams(0, -2, 1);
            if (i > 0) tlp.leftMargin = dp(10);
            t.setLayoutParams(tlp); row.addView(t);
        }
    }
    void telaInicio() {
        // cabeçalho: quem é, pra quem entrega, chat à mão
        LinearLayout cab = new LinearLayout(this); cab.setOrientation(LinearLayout.HORIZONTAL);
        cab.setGravity(Gravity.CENTER_VERTICAL);
        LinearLayout.LayoutParams cabLp = new LinearLayout.LayoutParams(-1, -2);
        cabLp.bottomMargin = dp(14); cab.setLayoutParams(cabLp); content.addView(cab);
        TextView avatar = new TextView(this);
        String nome = nomePerfil();
        avatar.setText(nome.isEmpty() ? "🛵" : nome.substring(0, 1).toUpperCase(Locale.ROOT));
        avatar.setTextSize(22); avatar.setTypeface(null, Typeface.BOLD);
        avatar.setTextColor(Color.WHITE); avatar.setGravity(Gravity.CENTER);
        GradientDrawable ag = new GradientDrawable(); ag.setShape(GradientDrawable.OVAL);
        ag.setColor(primary()); avatar.setBackground(ag);
        avatar.setLayoutParams(new LinearLayout.LayoutParams(dp(52), dp(52)));
        avatar.setClickable(true); avatar.setOnClickListener(v -> render(S_PERFIL));
        cab.addView(avatar);
        LinearLayout cabTxt = new LinearLayout(this); cabTxt.setOrientation(LinearLayout.VERTICAL);
        LinearLayout.LayoutParams ctlp = new LinearLayout.LayoutParams(0, -2, 1);
        ctlp.leftMargin = dp(12); cabTxt.setLayoutParams(ctlp); cab.addView(cabTxt);
        tvEm(cabTxt, "Olá" + (nome.isEmpty() ? "" : ", " + primeiroNome()) + " 👋", 22, true, textColor());
        tvEm(cabTxt, "Entregando para " + brandName(), 14.5f, false, muted());
        int naoLidasChat = prefs.getInt("chat_nao_lidas_atual", 0);
        Button chat = new Button(this);
        chat.setText(naoLidasChat > 0 ? "💬" + (naoLidasChat > 9 ? "9+" : naoLidasChat) : "💬");
        chat.setTextSize(naoLidasChat > 0 ? 17 : 20);
        chat.setAllCaps(false); chat.setStateListAnimator(null);
        chat.setBackground(degradeSuave(naoLidasChat > 0
            ? Color.parseColor("#DC2626") : Color.parseColor("#0891B2"), 26));
        if (naoLidasChat > 0) chat.setTextColor(vermelhoBtn());
        chat.setLayoutParams(new LinearLayout.LayoutParams(dp(52), dp(52)));
        chat.setOnClickListener(v -> render(S_CHAT)); cab.addView(chat);

        // hero mapa + estado
        LinearLayout hero = new LinearLayout(this); hero.setOrientation(LinearLayout.VERTICAL);
        GradientDrawable hg = new GradientDrawable(); hg.setColor(surface());
        hg.setCornerRadius(dp(20)); hg.setStroke(dp(1), border()); hero.setBackground(hg);
        hero.setElevation(dp(2)); hero.setClipToOutline(true);
        LinearLayout.LayoutParams hlp = new LinearLayout.LayoutParams(-1, -2);
        hlp.bottomMargin = dp(14); hero.setLayoutParams(hlp); content.addView(hero);
        hero.addView(heroMapa());
        LinearLayout heroTxt = new LinearLayout(this); heroTxt.setOrientation(LinearLayout.VERTICAL);
        heroTxt.setPadding(dp(16), dp(12), dp(16), dp(14)); hero.addView(heroTxt);
        tvEm(heroTxt, online ? "🟢 Você está online" : "⚪ Você está offline", 20, true,
            online ? verde() : textColor());
        tvEm(heroTxt, online
            ? (corrida != null ? "Corrida em andamento — boa entrega!" : "Aguardando corridas da loja…")
            : "Fique online para receber corridas.", 15.5f, false, muted());

        // botão principal: um toque, sempre no mesmo lugar
        if (online) {
            Button bOff = btnGrande("⏻  Ficar offline", Color.parseColor("#111827"),
                v -> alternarOnline());
            bOff.setTextColor(Color.WHITE);
        } else {
            Button bOn = btnGrande(carregando ? "Entrando…" : "⏻  FICAR ONLINE",
                Color.parseColor("#16A34A"), v -> setOnline(true));
            bOn.setTextColor(Color.WHITE);
            TextView dica = txt("Localização só enquanto estiver online", 14, false, muted());
            dica.setGravity(Gravity.CENTER);
        }
        if (corrida != null) {
            LinearLayout c = card();
            cardTxt(c, "🛵 Corrida em andamento", 18, true, accent());
            cardTxt(c, "Pedido " + Api.first(corrida, "numero", "pedido_numero", "id")
                + " · " + clienteNome(corrida), 16, false, textColor());
            btnGrande("▶  Continuar corrida — " + rotuloEtapaCorrida(), verdeBtn(), v -> render(stageScreen()));
            String stCorrida = statusOf(corrida);
            if (stCorrida.equals("EM_ROTA") || stCorrida.equals("NO_DESTINO"))
                btnGrande("🏁  ENTREGUEI — finalizar entrega", verdeBtn(), v -> render(S_FINALIZAR));
        }
        renderParadasRota(true);
        bannerVale();
        bannerAtualizacaoApp();
        atualizarConfigSePreciso(false);
        renderDisponiveis(true);

        cardClima();
        txt("Atalhos", 18, true, textColor());
        linhaAtalhos(new Object[][]{
            {"💰", "Ganhos", Color.parseColor("#16A34A"), (View.OnClickListener) v -> render(S_GANHOS)},
            {"👛", "Meu bolso", Color.parseColor("#9333EA"), (View.OnClickListener) v -> render(S_PESSOAL)},
            {"🗺️", "Rota", Color.parseColor("#2563EB"), (View.OnClickListener) v -> render(S_ROTA)}});
        linhaAtalhos(new Object[][]{
            {"🧾", "Histórico", Color.parseColor("#EA580C"), (View.OnClickListener) v -> render(S_HISTORICO)},
            {"💬", prefs.getInt("chat_nao_lidas_atual", 0) > 0
                ? "Chat (" + prefs.getInt("chat_nao_lidas_atual", 0) + ")" : "Chat",
                Color.parseColor("#0891B2"), (View.OnClickListener) v -> render(S_CHAT)},
            {"🆘", "Ajuda", Color.parseColor("#DC2626"), (View.OnClickListener) v -> render(S_OCORRENCIA)}});

        JSONArray avisos = Api.arr(config, "avisos", "comunicados");
        if (avisos != null && avisos.length() > 0) {
            LinearLayout a = card(); cardTxt(a, "📣 Avisos da loja", 18, true, textColor());
            for (int i = 0; i < Math.min(avisos.length(), 5); i++) {
                JSONObject o = avisos.optJSONObject(i);
                cardTxt(a, "• " + Api.mascararTexto(this,
                    o != null ? Api.first(o, "texto", "titulo", "mensagem") : avisos.optString(i)),
                    16, false, textColor());
            }
        }
        if (valores == null && !carregando && erroTela.isEmpty()) carregarValores();
    }
    String rotuloEtapaCorrida() {
        String st = corrida == null ? "" : statusOf(corrida);
        if (st.equals("NA_COLETA")) return "marcar COLETEI";
        if (st.equals("COLETADA")) return "marcar SAÍ P/ ENTREGA";
        if (st.equals("EM_ROTA") || st.equals("NO_DESTINO")) return "marcar ENTREGUEI";
        return "coleta na loja";
    }
    String nomePerfil() {
        String n = Api.first(perfil, "nome", "name");
        JSONObject e = Api.obj(perfil, "entregador", "usuario", "driver");
        if (n.isEmpty() && e != null) n = Api.first(e, "nome", "name");
        return n;
    }
    String primeiroNome() { String n = nomePerfil(); return n.contains(" ") ? n.split(" ")[0] : n; }
    void setOnline(boolean on) {
        if (on && !temLocalizacao()) {
            info("Localização necessária", "Para ficar online, permita a localização. Sem ela a loja não sabe onde você está.");
            render(S_PERMISSOES); return;
        }
        JSONObject b = body("online", on, "status", on ? "online" : "offline");
        putLocation(b);
        if (!on) {
            // Offline é decisão do entregador: vale na hora no aparelho,
            // mesmo sem internet ou se o servidor demorar/falhar. O aviso
            // à loja vai pela fila e sincroniza quando der.
            online = false; oferta = null; seenOfferId = ""; countdown = 0;
            prefs.edit().putBoolean("online", false).remove("notified_offer_id").apply();
            try { NotificationManager nm = (NotificationManager) getSystemService(NOTIFICATION_SERVICE);
                if (nm != null) { nm.cancel(7001); nm.cancel(7002); nm.cancel(7003); nm.cancel(7004); } } catch (Exception ignored) {}
            LocationService.stop(this);
            AvisosService.stop(this);
            store.enqueue("status", b); flushQueue();
            toast("Você está offline. Bom descanso!");
            if (screen.equals(S_OFERTA)) render(S_INICIO); else rerender();
            return;
        }
        carregando = true; rerender();
        call("status", b, true, r -> {
            carregando = false;
            if (r.ok() || r.code == 0) {
                online = true; prefs.edit().putBoolean("online", true).apply();
                if (r.code == 0) store.enqueue("status", b);
                LocationService.start(this); AvisosService.start(this); pollFila();
                toast("Você está online. Boas entregas!");
            } else toast(r.message());
            rerender();
        });
    }
    void carregarValores() {
        carregando = true;
        call("valores", new JSONObject(), false, r -> {
            carregando = false;
            if (r.ok()) { valores = Api.data(r.json); extrairVale(valores, true); }
            else if (screen.equals(S_GANHOS) || screen.equals(S_INICIO)) erroTela = r.message();
            if (screen.equals(S_INICIO) || screen.equals(S_GANHOS)) rerender();
        });
    }
    // ---------- previsão do tempo (card discreto na inicial) ----------
    // Fonte: Painel, rota "clima" do app (= entregas/app/clima no backend).
    // Se a config já trouxer "clima", usa ela e nem chama a rota. Painel
    // antigo sem a rota (404), sem internet ou erro qualquer: mostra o
    // último clima guardado ou esconde o card — nunca trava a inicial.
    // Coordenadas só vão se o entregador estiver ONLINE (regra de
    // localização do app); offline o Painel usa a cidade da loja.
    boolean climaValido(JSONObject c) {
        return c != null && (c.has("temp") || c.has("temperatura")
            || c.has("temperatura_atual") || c.has("temp_atual"));
    }
    void guardarClima(JSONObject c) {
        clima = c;
        prefs.edit().putString("clima_json", c.toString())
            .putLong("clima_em", System.currentTimeMillis()).apply();
    }
    void buscarClimaSePreciso(boolean forcar) {
        if (climaBuscando || !loggedIn() || semVinculo()) return;
        long agora = System.currentTimeMillis();
        if (!forcar) {
            if (agora - prefs.getLong("clima_em", 0) < 30L * 60 * 1000) return;
            if (agora - prefs.getLong("clima_tentativa_em", 0) < 15L * 60 * 1000) return;
            // Painel sem a rota ainda: não fica batendo a cada abertura
            if (agora - prefs.getLong("clima_sem_rota_em", 0) < 6L * 60 * 60 * 1000) return;
        }
        climaBuscando = true;
        prefs.edit().putLong("clima_tentativa_em", agora).apply();
        JSONObject b = new JSONObject();
        if (online) {
            putLocation(b);
            try { if (b.has("lng")) b.put("lon", b.opt("lng")); } catch (Exception ignored) {}
        }
        call("clima", b, false, r -> {
            climaBuscando = false;
            if (r.ok()) {
                JSONObject d = Api.data(r.json);
                JSONObject c = Api.obj(d, "clima", "tempo", "previsao", "previsao_tempo");
                if (c == null && climaValido(d)) c = d;
                if (climaValido(c)) {
                    guardarClima(c);
                    if (screen.equals(S_INICIO)) rerender();
                    return;
                }
            }
            if (r.code == 404 || r.code == 405 || r.code == 501)
                prefs.edit().putLong("clima_sem_rota_em",
                    System.currentTimeMillis()).apply();
            // erro/offline: fica o cache (ou nada) — sem erro na tela
            if (screen.equals(S_INICIO) && clima == null) rerender();
        });
    }
    /** Código WMO (Open-Meteo, mesmo do Relógio/TV) -> ícone + condição. */
    String[] condicaoClima(JSONObject c) {
        String desc = Api.first(c, "condicao", "descricao", "description", "resumo");
        int codigo = c.optInt("codigo", c.optInt("weather_code",
            c.optInt("codigo_tempo", -1)));
        String icone, texto;
        if (codigo == 0) { icone = "☀️"; texto = "Céu limpo"; }
        else if (codigo == 1 || codigo == 2) { icone = "🌤️"; texto = "Poucas nuvens"; }
        else if (codigo == 3) { icone = "☁️"; texto = "Nublado"; }
        else if (codigo == 45 || codigo == 48) { icone = "🌫️"; texto = "Neblina"; }
        else if (codigo >= 51 && codigo <= 57) { icone = "🌦️"; texto = "Garoa"; }
        else if (codigo >= 61 && codigo <= 67) { icone = "🌧️"; texto = "Chuva"; }
        else if (codigo >= 71 && codigo <= 77) { icone = "❄️"; texto = "Neve"; }
        else if (codigo >= 80 && codigo <= 82) { icone = "🌦️"; texto = "Pancadas de chuva"; }
        else if (codigo >= 95) { icone = "⛈️"; texto = "Temporal"; }
        else { icone = "🌤️"; texto = "Tempo agora"; }
        return new String[]{icone, desc.isEmpty() ? texto : desc};
    }
    String numeroClima(JSONObject c, String... chaves) {
        for (String k : chaves) {
            if (c.has(k) && !c.isNull(k)) {
                double v = c.optDouble(k, Double.NaN);
                if (!Double.isNaN(v)) return String.valueOf(Math.round(v));
            }
        }
        return "";
    }
    void cardClima() {
        buscarClimaSePreciso(false);
        if (clima == null || !climaValido(clima)) {
            if (climaBuscando) {
                LinearLayout c = card();
                cardTxt(c, "🌤️  Clima: buscando a previsão…", 15, false, muted());
            }
            return; // sem clima: card some, inicial segue normal (offline idem)
        }
        String temp = numeroClima(clima, "temp", "temperatura",
            "temperatura_atual", "temp_atual");
        String[] cond = condicaoClima(clima);
        String cidade = Api.first(clima, "cidade", "city", "local");
        String chuva = numeroClima(clima, "chuva_chance", "chance_chuva",
            "precipitacao_probabilidade", "probabilidade_chuva", "chuva");
        String min = numeroClima(clima, "min", "temp_min", "minima");
        String max = numeroClima(clima, "max", "temp_max", "maxima");
        LinearLayout c = new LinearLayout(this);
        c.setOrientation(LinearLayout.HORIZONTAL);
        c.setGravity(Gravity.CENTER_VERTICAL);
        c.setPadding(dp(16), dp(12), dp(16), dp(12));
        c.setBackground(degradeSuave(Color.parseColor("#0284C7"), 18));
        c.setElevation(dp(1));
        LinearLayout.LayoutParams lp = new LinearLayout.LayoutParams(-1, -2);
        lp.bottomMargin = dp(14); c.setLayoutParams(lp); content.addView(c);
        TextView ic = new TextView(this);
        ic.setText(cond[0]); ic.setTextSize(30); ic.setGravity(Gravity.CENTER);
        GradientDrawable cg = new GradientDrawable(); cg.setShape(GradientDrawable.OVAL);
        cg.setColor(misturar(surface(), Color.parseColor("#0284C7"),
            dark() ? 0.45f : 0.20f));
        ic.setBackground(cg);
        LinearLayout.LayoutParams ilp = new LinearLayout.LayoutParams(dp(54), dp(54));
        ilp.rightMargin = dp(12); ic.setLayoutParams(ilp); c.addView(ic);
        LinearLayout col = new LinearLayout(this);
        col.setOrientation(LinearLayout.VERTICAL);
        col.setLayoutParams(new LinearLayout.LayoutParams(0, -2, 1)); c.addView(col);
        tvEm(col, (temp.isEmpty() ? "" : temp + "°C · ") + cond[1]
            + (cidade.isEmpty() ? "" : " · " + cidade), 17.5f, true, textColor());
        StringBuilder det = new StringBuilder();
        if (!chuva.isEmpty()) det.append("🌧️ Chuva hoje: ").append(chuva).append("%");
        if (!min.isEmpty() && !max.isEmpty()) {
            if (det.length() > 0) det.append("  ·  ");
            det.append("mín ").append(min).append("° / máx ").append(max).append("°");
        }
        long idadeMin = (System.currentTimeMillis()
            - prefs.getLong("clima_em", 0)) / 60000;
        if (idadeMin > 90) {
            if (det.length() > 0) det.append("  ·  ");
            det.append("atualizado há ").append(idadeMin / 60).append("h");
        }
        if (det.length() > 0) tvEm(col, det.toString(), 14.5f, false, muted());
        c.setClickable(true);
        c.setOnClickListener(v -> {
            toast("Atualizando o clima…");
            buscarClimaSePreciso(true);
        });
    }
    void sair() {
        call("logout", new JSONObject(), true, r -> {});
        clearSession(); valores = null; historico = null; mensagens = null;
        render(S_LOGIN);
    }

    // ---------- corridas disponíveis (fila.disponiveis) ----------
    // Entregas/coletas aguardando SEM entregador: quem está online pode
    // assumir (aceitar/evento aceitar). Não é oferta atribuída — não tem
    // contagem regressiva; quem assumir primeiro leva, o Painel confirma.
    void assumirDisponivel(JSONObject alvo) {
        if (corrida != null) {
            toast("Termine a corrida atual antes de assumir outra.");
            return;
        }
        if (!online) {
            confirm("Ficar online e assumir?",
                "Você precisa estar online p/ assumir uma corrida disponível.",
                "Ficar online", () -> setOnline(true));
            return;
        }
        String pedido = Api.first(alvo, "numero", "pedido_numero", "id");
        confirm("Assumir esta corrida?",
            "Pedido " + pedido + "\nColeta: " + lojaNome(alvo)
                + "\nEntrega: " + (bairroDe(alvo, false).isEmpty()
                    ? clienteNome(alvo) : bairroDe(alvo, false))
                + (mostrarValor(alvo) ? "\nVocê ganha: " + ganho(alvo) : ""),
            "Assumir corrida", () -> {
                aceitarVolta = screen;
                oferta = alvo;
                aceitar();
            });
    }
    void renderDisponiveis(boolean mostrarVazio) {
        if (disponiveis == null) {
            if (loggedIn() && !semVinculo()) pollFila();
            return;
        }
        // tira a corrida já assumida/ativa da lista
        java.util.List<JSONObject> lista = new ArrayList<>();
        for (int i = 0; i < disponiveis.length(); i++) {
            JSONObject d = disponiveis.optJSONObject(i);
            if (d == null) continue;
            if (corrida != null && corridaId(d).equals(corridaId(corrida))) continue;
            lista.add(d);
        }
        if (lista.isEmpty()) {
            if (mostrarVazio && online) {
                LinearLayout c = card();
                cardTxt(c, "🛵 Nenhuma corrida aguardando agora", 16, true, textColor());
                cardTxt(c, "Quando a loja lançar uma entrega sem entregador, "
                    + "ela aparece aqui p/ você assumir.", 14.5f, false, muted());
            }
            return;
        }
        secao("🛵", "Corridas disponíveis (" + lista.size() + ")");
        sub("Aguardando entregador na loja — assuma a que quiser"
            + (corrida != null ? " depois de terminar a atual." : "."));
        int mostrar = Math.min(lista.size(), 10);
        for (int i = 0; i < mostrar; i++) {
            final JSONObject d = lista.get(i);
            LinearLayout c = card();
            String pedido = Api.first(d, "numero", "pedido_numero", "id");
            linhaInfo(c, "🧾", "Pedido " + pedido
                    + (distancia(d).isEmpty() ? "" : " · " + distancia(d)),
                lojaNome(d) + " → " + (bairroDe(d, false).isEmpty()
                    ? clienteNome(d) : bairroDe(d, false)), "#2563EB");
            String endColeta = lojaEndereco(d);
            if (!endColeta.isEmpty())
                cardTxt(c, "🏪 Coleta: " + endColeta, 15, false, muted());
            String endEntrega = clienteEndereco(d);
            if (!endEntrega.isEmpty())
                cardTxt(c, "📍 Entrega: " + endEntrega, 15, false, muted());
            StringBuilder det = new StringBuilder();
            if (mostrarValor(d)) det.append("💰 Você ganha ").append(ganho(d));
            String forma = formaLabel(formaPagamento(d));
            if (!forma.isEmpty()) {
                if (det.length() > 0) det.append("  ·  ");
                det.append(forma);
            }
            long troco = trocoALevar(d);
            if (troco > 0) {
                if (det.length() > 0) det.append("  ·  ");
                det.append("levar troco de ").append(Api.brlVisivel(troco));
            }
            if (det.length() > 0) cardTxt(c, det.toString(), 16, true, verde());
            if (corrida != null) {
                cardTxt(c, "Termine a corrida atual p/ assumir esta.",
                    14.5f, false, amarelo());
            } else if (!online) {
                btnOutline("Ficar online p/ assumir", v -> setOnline(true));
            } else {
                btnGreen(carregando ? "Assumindo…" : "✓ Assumir esta corrida",
                    v -> assumirDisponivel(d));
            }
        }
        if (lista.size() > mostrar)
            sub("+ " + (lista.size() - mostrar) + " outra(s) aguardando na loja.");
    }

    // ================= T08 Nova corrida =================
    void telaOferta() {
        if (oferta == null) {
            cabecalho("🛵", "Nova corrida", "", "#16A34A"); emptyState("Nenhuma corrida ofertada agora.");
            btnOutline("Voltar", v -> render(S_INICIO)); return;
        }
        cabecalho("🛵", "Nova corrida!", "Confira coleta e entrega e responda rápido.", "#16A34A");
        if (countdown <= 0) {
            String t = Api.first(oferta, "tempo_restante_seg", "tempo_segundos", "expira_em_segundos", "prazo_segundos");
            try { countdown = t.isEmpty() ? 30 : Integer.parseInt(t); } catch (Exception e) { countdown = 30; }
            tickCountdown();
        }
        TextView cd = txt("Responda em " + countdown + "s", 22, true, countdown <= 10 ? vermelho() : amarelo());
        cd.setGravity(Gravity.CENTER);
        LinearLayout c = card();
        if (mostrarValor(oferta)) linhaInfo(c, "💰", "Você ganha", ganho(oferta), "#16A34A");
        String dist = distancia(oferta);
        if (!dist.isEmpty()) linhaInfo(c, "🛣️", "Distância", dist, "#2563EB");
        linhaInfo(c, "🏪", "Coleta", lojaNome(oferta) + (bairroDe(oferta, true).isEmpty() ? "" : " · " + bairroDe(oferta, true)), "#EA580C");
        linhaInfo(c, "📍", "Entrega", bairroDe(oferta, false).isEmpty() ? clienteNome(oferta) : bairroDe(oferta, false), "#DC2626");
        linhaInfo(c, "💵", "Pagamento", jaPago(oferta) ? "Já pago online — não cobrar"
            : formaLabel(formaPagamento(oferta)) + " · cobrar " + totalCobrarVisivel(oferta), "#16A34A");
        long trocoOferta = trocoALevar(oferta);
        if (trocoOferta > 0) linhaInfo(c, "🪙", "Levar troco", Api.brlVisivel(trocoOferta), "#D97706");
        String pedido = Api.first(oferta, "numero", "pedido_numero", "pedido");
        if (!pedido.isEmpty()) linhaInfo(c, "🧾", "Pedido", "nº " + pedido, "#475569");
        if (!erroTela.isEmpty()) txt(erroTxt(), 17, true, vermelho());
        btnGrande(carregando ? "Aceitando…" : "✓  Aceitar corrida", verdeBtn(), v -> aceitar());
        btnOutline("Recusar", v -> {
            String[] motivos = {"Estou longe", "Moto com problema", "Já vou encerrar", "Outro motivo"};
            new AlertDialog.Builder(this).setTitle("Motivo da recusa")
                .setItems(motivos, (d, w) -> recusar(motivos[w])).show();
        });
    }
    void tickCountdown() {
        ui.postDelayed(() -> {
            if (!screen.equals(S_OFERTA) || oferta == null) { countdown = 0; return; }
            countdown--;
            if (countdown <= 0) {
                oferta = null; seenOfferId = ""; countdown = 0;
                aviso = "Tempo esgotado. A corrida voltou para a fila.";
                render(S_INICIO); pollFila(); return;
            }
            rerender(); tickCountdown();
        }, 1000);
    }
    void aceitar() {
        if (oferta == null) return;
        if (!hasNet()) { erroTela = "Aceitar corrida precisa de internet."; rerender(); return; }
        carregando = true; rerender();
        JSONObject alvo = oferta;
        corrida = alvo; // p/ enviarEvento montar o id
        enviarEvento("ACEITA", "aceitar", null, r -> {
            carregando = false; countdown = 0;
            if (r.ok()) {
                aplicarCorridaResposta(r);
                if (corrida == null) corrida = alvo;
                try { if (statusOf(corrida).equals("OFERTADA") || statusOf(corrida).isEmpty()) corrida.put("status", "ACEITA"); } catch (Exception ignored) {}
                oferta = null; seenOfferId = ""; saveCorrida(); erroTela = "";
                LocationService.start(this);
                render(S_COLETA);
            } else {
                corrida = null;
                if (S_INICIO.equals(aceitarVolta) || S_HISTORICO.equals(aceitarVolta)) {
                    oferta = null; erroTela = r.message();
                    pollFila(); render(aceitarVolta);
                } else {
                    oferta = alvo; // mantém a oferta p/ tentar de novo
                    erroTela = r.message(); render(S_OFERTA);
                }
            }
        });
    }
    void recusar(String motivo) {
        if (oferta == null) { render(S_INICIO); return; }
        JSONObject b = idBody(corridaId(oferta));
        try { b.put("motivo", motivo); b.put("event_id", UUID.randomUUID().toString()); b.put("occurred_at", nowIso()); }
        catch (Exception ignored) {}
        putLocation(b);
        oferta = null; seenOfferId = ""; countdown = 0;
        call("recusar", b, true, r -> { if (!r.ok() && r.code != 0) toast(r.message()); });
        aviso = "Corrida recusada."; render(S_INICIO);
    }

    /** Paradas da rota c/ troca manual da atual/próxima. */
    void renderParadasRota(boolean compacto) {
        java.util.List<JSONObject> paradas = paradasAbertas("");
        if (paradas.size() < 2) return;
        secao("🗺️", "Minha rota (" + paradas.size() + " paradas)");
        for (int i = 0; i < paradas.size(); i++) {
            final JSONObject parada = paradas.get(i);
            boolean atual = corrida != null
                && corridaId(parada).equals(corridaId(corrida));
            LinearLayout c = card();
            cardTxt(c, (i + 1) + "ª · " + clienteNome(parada)
                + (atual ? "  ● ATUAL" : "")
                + (iniciada(parada) ? "  · iniciada" : ""),
                19, true, atual ? accent() : textColor());
            String end = clienteEndereco(parada).replace("\n", " · ");
            if (!end.isEmpty()) cardTxt(c, "📍 " + end, 16, false, muted());
            if (!atual)
                btnGrande("▶  Fazer esta agora", Color.parseColor("#2563EB"),
                    v -> selecionarEntrega(parada));
            else if (!iniciada(parada))
                btnGrande("▶  INICIAR ESTA ENTREGA", verdeBtn(),
                    v -> iniciarEntrega());
            if (compacto && i >= 4 && paradas.size() > 5) {
                sub("+ " + (paradas.size() - 5) + " parada(s) — veja em Rota.");
                break;
            }
        }
    }
    // ================= T09 Coleta / T10 Entrega =================
    void telaColeta() {
        if (corrida == null) { cabecalho("🏪", "Coleta", "", "#EA580C"); emptyState("Nenhuma corrida ativa."); btnOutline("Voltar", v -> render(S_INICIO)); return; }
        String st = statusOf(corrida);
        cabecalho("🏪", "Coleta na loja", "Pedido nº " + Api.first(corrida, "numero", "pedido_numero", "id")
            + (mostrarValor(corrida) ? " · você ganha " + ganho(corrida) : ""), "#EA580C");
        etapasCorrida(0);
        fluxoCorrida(0);
        if (!erroTela.isEmpty()) txt(erroTxt(), 17, true, vermelho());
        if (st.equals("ACEITA") || st.isEmpty() || st.equals("OFERTADA")) {
            btnGrande("🏪  Cheguei na loja", Color.parseColor("#EA580C"),
                v -> mudarStatus("NA_COLETA", "cheguei_coleta", S_COLETA));
            body("Quando pegar o pedido, toque em COLETEI aqui em cima.");
        } else if (st.equals("NA_COLETA")) {
            btnGrande("✓  COLETEI o pedido", verdeBtn(), v ->
                confirm("Pedido coletado?", "Confira o número do pedido " + Api.first(corrida, "numero", "pedido_numero", "id") + " com a loja.",
                    "Sim, coletei", () -> {
                        if (trocoALevar(corrida) > 0 && !trocoConfirmado(corrida)) {
                            pendenteAposTroco = "coletado"; render(S_TROCO);
                        } else mudarStatus("COLETADA", "coletado", S_ENTREGA);
                    }));
        } else {
            btnGrande("🛵  SAÍ P/ ENTREGA", verdeBtn(), v -> render(S_ENTREGA));
        }
        LinearLayout c = card();
        linhaInfo(c, "🏪", "Loja", lojaNome(corrida), "#EA580C");
        if (!lojaEndereco(corrida).isEmpty()) linhaInfo(c, "📍", "Endereço", lojaEndereco(corrida), "#2563EB");
        JSONArray itens = Api.arr(corrida, "itens", "items", "produtos");
        if (itens != null && itens.length() > 0) {
            cardTxt(c, "Itens do pedido:", 17, true, textColor());
            for (int i = 0; i < itens.length(); i++) {
                JSONObject it = itens.optJSONObject(i);
                if (it != null) cardTxt(c, "• " + Api.first(it, "quantidade", "qtd", "qty") + "x " + Api.first(it, "nome", "descricao", "produto"), 17, false, textColor());
                else cardTxt(c, "• " + itens.optString(i), 17, false, textColor());
            }
        }
        String obs = Api.first(corrida, "observacoes", "observacao", "obs");
        if (!obs.isEmpty()) cardTxt(c, "Obs.: " + obs, 17, false, amarelo());
        bannerTroco(corrida);
        rowBtns("🧭 Navegar", v -> navegar(lojaEndereco(corrida), corrida, true),
                "📞 Ligar p/ loja", v -> ligar(lojaTel(corrida)));
        botoesContatoCliente(corrida);
        rowBtns("💬 Chat", v -> render(S_CHAT), "🆘 Ocorrência", v -> render(S_OCORRENCIA));
        menuItem("🗺️", "Minha rota", "Mapa e paradas — toque p/ trocar a atual", "#2563EB", v -> render(S_ROTA));
    }
    void telaEntrega() {
        if (corrida == null) { cabecalho("📍", "Entrega", "", "#2563EB"); emptyState("Nenhuma corrida ativa."); btnOutline("Voltar", v -> render(S_INICIO)); return; }
        String st = statusOf(corrida);
        cabecalho("📍", st.equals("DEVOLVENDO") ? "Devolução à loja" : "Entrega ao cliente",
            "Pedido nº " + Api.first(corrida, "numero", "pedido_numero", "id")
            + (mostrarValor(corrida) ? " · você ganha " + ganho(corrida) : ""), "#2563EB");
        etapasCorrida(1);
        fluxoCorrida(st.equals("COLETADA") ? 1 : 2);
        if (!erroTela.isEmpty()) txt(erroTxt(), 17, true, vermelho());
        if (st.equals("COLETADA") || st.equals("ACEITA") || st.equals("NA_COLETA")) {
            btnGrande("▶  INICIAR ESTA ENTREGA", verdeBtn(), v -> {
                if (trocoALevar(corrida) > 0 && !trocoConfirmado(corrida)) {
                    pendenteAposTroco = "iniciar"; render(S_TROCO); return;
                }
                iniciarEntrega();
            });
        } else if (st.equals("EM_ROTA")) {
            btnGrande("🏁  ENTREGUEI", verdeBtn(), v ->
                mudarStatus("NO_DESTINO", "cheguei_destino", S_FINALIZAR));
        } else if (st.equals("NO_DESTINO")) {
            btnGrande("🏁  ENTREGUEI — finalizar", verdeBtn(), v -> render(S_FINALIZAR));
        } else if (st.equals("DEVOLVENDO")) {
            btnGrande("↩  DEVOLVI na loja", Color.parseColor("#EA580C"),
                v -> mudarStatus("DEVOLVIDA", "devolvido", S_INICIO));
        } else {
            // Nunca deixar a corrida sem saída: estado desconhecido
            // também mostra o finalizar (cobrança/comprovação na tela).
            btnGrande("🏁  ENTREGUEI — finalizar entrega", verdeBtn(), v -> render(S_FINALIZAR));
        }
        LinearLayout c = card();
        if (st.equals("DEVOLVENDO")) {
            linhaInfo(c, "🏪", "Loja", lojaNome(corrida), "#EA580C");
            linhaInfo(c, "📍", "Endereço", lojaEndereco(corrida), "#2563EB");
            cardTxt(c, "Devolva o pedido e confirme com a loja/central.", 17, false, amarelo());
        } else {
            linhaInfo(c, "👤", "Cliente", clienteNome(corrida), "#9333EA");
            if (!clienteEndereco(corrida).isEmpty()) linhaInfo(c, "📍", "Endereço", clienteEndereco(corrida), "#DC2626");
            String obs = Api.first(corrida, "observacoes", "observacao", "obs_entrega");
            if (!obs.isEmpty()) cardTxt(c, "Obs.: " + obs, 17, false, amarelo());
            if (jaPago(corrida)) linhaInfo(c, "✅", "Pagamento", "JÁ PAGO — NÃO COBRAR", "#16A34A");
            else linhaInfo(c, "💵", "Cobrar", totalCobrarVisivel(corrida) + " (" + formaLabel(formaPagamento(corrida)) + ")", "#16A34A");
        }
        boolean devolvendo = st.equals("DEVOLVENDO");
        if (!devolvendo) bannerTroco(corrida);
        if (devolvendo) {
            rowBtns("🧭 Navegar", v -> navegar(lojaEndereco(corrida), corrida, true),
                    "📞 Ligar p/ loja", v -> ligar(lojaTel(corrida)));
        } else {
            botoesContatoCliente(corrida);
            btnOutline("🧭 Navegar até o cliente",
                v -> navegar(clienteEndereco(corrida), corrida, false));
        }
        rowBtns("💬 Chat", v -> render(S_CHAT), "🆘 Ocorrência", v -> render(S_OCORRENCIA));
        if (!devolvendo) {
            menuItem("🗺️", "Minha rota", "Mapa e paradas — toque p/ trocar a atual", "#2563EB", v -> render(S_ROTA));
            renderParadasRota(true);
        }
        if (st.equals("EM_ROTA") || st.equals("NO_DESTINO"))
            btnOutline("↩ Não consegui / cliente recusou — devolver", v -> naoConsegui());
        else if (!st.equals("COLETADA") && !st.equals("DEVOLVENDO"))
            btnPrimary("Atualizar", v -> pollFila());
    }
    /** Padrão iFood/Uber/99: motivo -> tentar de novo, foto da
     *  ocorrência ou devolver p/ a loja (central é avisada). */
    void naoConsegui() {
        String[] motivos = {"Cliente ausente", "Endereço errado", "Cliente recusou o pedido",
            "Cliente recusou pagar", "Pedido errado ou danificado", "Outro motivo"};
        new AlertDialog.Builder(this).setTitle("Por que não conseguiu entregar?")
            .setItems(motivos, (d, w) -> confirmarDevolucao(motivos[w])).show();
    }
    void confirmarDevolucao(String motivo) {
        new AlertDialog.Builder(this)
            .setTitle(motivo)
            .setMessage("Tente falar com o cliente mais uma vez. Se não der, "
                + "devolva o pedido p/ a loja — a central é avisada com o motivo.")
            .setPositiveButton("↩ Devolver p/ a loja", (d, w) -> enviarNaoConsegui(motivo))
            .setNeutralButton("📷 Foto e devolver", (d, w) -> {
                motivoDevolucaoPendente = motivo;
                pickPhoto("ocorrencia");
            })
            .setNegativeButton("Tentar de novo", (d, w) -> {
                aviso = "Beleza — tente de novo. Se não der, toque em devolver.";
                rerender();
            }).show();
    }
    void enviarNaoConsegui(String motivo) {
        JSONObject extra = body("motivo", motivo);
        if (!ocorrenciaFotoB64.isEmpty()) try { extra.put("foto_base64", ocorrenciaFotoB64); } catch (Exception ignored) {}
        enviarEvento("DEVOLVENDO", "nao_consegui_entregar", extra, r -> {
            if (r.ok()) {
                ocorrenciaFotoB64 = "";
                aplicarCorridaResposta(r); saveCorrida();
                aviso = "Registrado: " + motivo + ". Volte à loja e toque em DEVOLVI na loja.";
                render(S_ENTREGA);
            } else { erroTela = r.message(); rerender(); }
        });
    }
    void mudarStatus(String status, String acao, String proxima) {
        carregando = true;
        enviarEvento(status, acao, null, r -> {
            carregando = false;
            if (r.ok()) {
                aplicarCorridaResposta(r);
                if (corrida != null && !statusOf(corrida).equals(status)) {
                    try { corrida.put("status", status); } catch (Exception ignored) {}
                }
                if (status.equals("DEVOLVIDA")) {
                    JSONObject proxDev = Api.obj(Api.data(r.json),
                        "proxima_entrega", "proxima");
                    if (proxDev != null && !corridaId(proxDev).isEmpty()) {
                        corrida = proxDev; entregaAtualId = corridaId(proxDev);
                        aviso = "Devolução registrada. Próxima: "
                            + clienteNome(proxDev) + ".";
                        saveCorrida(); erroTela = "";
                        render(stageScreen()); pollFila(); return;
                    }
                    corrida = null;
                }
                if (status.equals("EM_ROTA"))
                    aviso = "Entrega iniciada — cliente avisado que é a próxima.";
                saveCorrida(); erroTela = "";
                if (status.equals("EM_ROTA") || status.equals("NO_DESTINO")) LocationService.start(this);
                render(proxima);
            } else { erroTela = r.message(); rerender(); }
        });
    }

    // ================= Pagamento: Pix + provedor genérico do Painel =================
    // O app só mostra o que o servidor manda (chave/copia-e-cola/QR/link/
    // código/status — contrato em Pagamentos.java). Empresa nova de
    // pagamento entra pelo Painel, sem editar o APK; sem conta/chave da
    // loja configurada lá, nenhuma opção de provedor aparece aqui.
    List<Pagamentos.Opcao> opcoesPagamento() {
        List<Pagamentos.Opcao> lista = Pagamentos.daCorrida(corrida, config);
        if (pagamentoAtualizado != null && corrida != null
                && pagamentoAtualizadoCorridaId.equals(corridaId(corrida))) {
            Pagamentos.Opcao nova = Pagamentos.deObjeto(pagamentoAtualizado);
            if (nova != null) {
                lista.removeIf(o -> o.id.equals(nova.id) && o.tipo.equals(nova.tipo));
                lista.add(nova);
            }
        }
        long total = corrida != null
            ? Api.centavos(corrida, "total_centavos", "total", "valor_total", "total_cobrar")
            : Long.MIN_VALUE;
        for (Pagamentos.Opcao o : lista)
            Pagamentos.completarPix(o, total, Api.first(config, "cidade", "cidade_loja"));
        return lista;
    }
    Pagamentos.Opcao opcaoPix() {
        for (Pagamentos.Opcao o : opcoesPagamento()) if (o.ehPix()) return o;
        return null;
    }
    Pagamentos.Opcao opcaoSelecionada() {
        List<Pagamentos.Opcao> lista = opcoesPagamento();
        for (Pagamentos.Opcao o : lista) if (!payOpcaoId.isEmpty() && o.id.equals(payOpcaoId)) return o;
        for (Pagamentos.Opcao o : lista)
            if (o.tipo.equals(payForma) || o.id.equals(payForma)) return o;
        return payForma.contains("pix") ? opcaoPix() : null;
    }
    List<Pagamentos.Opcao> opcoesExtras() {
        List<Pagamentos.Opcao> extras = new ArrayList<>();
        for (Pagamentos.Opcao o : opcoesPagamento()) if (o.ehExtra()) extras.add(o);
        return extras;
    }
    /** Se a forma combinada já é de um provedor, seleciona a opção dele. */
    void autoSelecionarOpcao() {
        if (!payOpcaoId.isEmpty() || payForma.isEmpty()) return;
        for (Pagamentos.Opcao o : opcoesPagamento())
            if (o.id.equals(payForma) || o.tipo.equals(payForma)) {
                payOpcaoId = o.id; if (o.pago()) pixConfirmado = true; return;
            }
    }
    void selecionarForma(String id) {
        payForma = id;
        Pagamentos.Opcao pix = "pix".equals(id) ? opcaoPix() : null;
        payOpcaoId = pix != null ? pix.id : "";
        pixConfirmado = pix != null && pix.pago();
        rerender();
    }
    void selecionarOpcao(Pagamentos.Opcao o) {
        payForma = o.tipo.isEmpty() ? "provedor" : o.tipo;
        payOpcaoId = o.id;
        pixConfirmado = o.pago();
        rerender();
    }
    /** Botões das formas extras (provedores) vindas do servidor. */
    void botoesOpcoesExtras() {
        for (Pagamentos.Opcao o : opcoesExtras()) {
            final Pagamentos.Opcao op = o;
            boolean sel = op.id.equals(payOpcaoId);
            String rotulo = (sel ? "● " : "○ ") + op.nome
                + (op.nome.equals(op.tipoLabel()) ? "" : " · " + op.tipoLabel())
                + (op.pago() ? " · ✅ pago" : op.indisponivel() ? " · indisponível" : "");
            Button b = btnOutline(rotulo, v -> selecionarOpcao(op));
            if (sel) marcarSelecionado(b, rotulo);
        }
    }
    void copiarTexto(String rotulo, String texto, String msg) {
        ClipboardManager cm = (ClipboardManager) getSystemService(CLIPBOARD_SERVICE);
        if (cm != null) cm.setPrimaryClip(ClipData.newPlainText(rotulo, texto));
        toast(msg);
    }
    void abrirLinkPagamento(String link) {
        if (!Pagamentos.linkSeguro(link)) {
            toast("Link de pagamento inválido (precisa ser https). Fale com a central.");
            return;
        }
        try { startActivity(new Intent(Intent.ACTION_VIEW, Uri.parse(link.trim()))); }
        catch (Exception e) { toast("Não consegui abrir o link neste aparelho."); }
    }
    void compartilharTexto(String titulo, String texto) {
        Intent i = new Intent(Intent.ACTION_SEND);
        i.setType("text/plain");
        i.putExtra(Intent.EXTRA_SUBJECT, titulo);
        i.putExtra(Intent.EXTRA_TEXT, texto);
        try { startActivity(Intent.createChooser(i, titulo)); }
        catch (Exception e) { toast("Não consegui abrir o compartilhamento."); }
    }
    /** QR desenhado no aparelho a partir do texto (copia-e-cola/link/código). */
    Bitmap qrBitmapTexto(String texto) {
        boolean[][] m = QrCode.encode(texto);
        if (m == null) return null;
        int n = m.length, escala = Math.max(1, dp(260) / (n + 8));
        int lado = (n + 8) * escala;
        Bitmap bmp = Bitmap.createBitmap(lado, lado, Bitmap.Config.ARGB_8888);
        bmp.eraseColor(Color.WHITE);
        for (int y = 0; y < n; y++)
            for (int x = 0; x < n; x++)
                if (m[y][x])
                    for (int dy = 0; dy < escala; dy++)
                        for (int dx = 0; dx < escala; dx++)
                            bmp.setPixel((x + 4) * escala + dx, (y + 4) * escala + dy, Color.BLACK);
        return bmp;
    }
    Bitmap qrBitmapImagem(String base64) {
        try {
            String b64 = base64.trim();
            int virgula = b64.indexOf(',');
            if (b64.startsWith("data:") && virgula > 0) b64 = b64.substring(virgula + 1);
            byte[] bytes = Base64.decode(b64, Base64.DEFAULT);
            if (bytes.length == 0 || bytes.length > 2_000_000) return null;
            return BitmapFactory.decodeByteArray(bytes, 0, bytes.length);
        } catch (Exception e) { return null; }
    }
    /** QR por URL https do servidor (cache na sessão; falha não trava a tela). */
    Bitmap qrBitmapUrl(final String url) {
        if (qrUrlCache.containsKey(url)) return qrUrlCache.get(url);
        if (!Pagamentos.linkSeguro(url) || qrUrlBuscando.containsKey(url)) return null;
        qrUrlBuscando.put(url, true);
        exec.execute(() -> {
            Bitmap bmp = null;
            java.net.HttpURLConnection con = null;
            try {
                con = (java.net.HttpURLConnection) new java.net.URL(url.trim()).openConnection();
                con.setConnectTimeout(10000); con.setReadTimeout(15000);
                InputStream in = con.getInputStream();
                ByteArrayOutputStream out = new ByteArrayOutputStream();
                byte[] buf = new byte[8192]; int lidos;
                while ((lidos = in.read(buf)) > 0 && out.size() <= 2_000_000) out.write(buf, 0, lidos);
                in.close();
                byte[] bytes = out.toByteArray();
                if (bytes.length <= 2_000_000)
                    bmp = BitmapFactory.decodeByteArray(bytes, 0, bytes.length);
            } catch (Exception ignored) {
            } finally { if (con != null) con.disconnect(); }
            final Bitmap resultado = bmp;
            ui.post(() -> {
                qrUrlBuscando.remove(url);
                qrUrlCache.put(url, resultado);
                if (screen.equals(S_COBRANCA) || screen.equals(S_FINALIZAR)
                        || screen.equals(S_VALE) || screen.equals(S_PERFIL)
                        || screen.equals(S_GANHOS)) rerender();
            });
        });
        return null;
    }
    void mostrarQr(LinearLayout card, Pagamentos.Opcao op) {
        Bitmap bmp = null;
        if (!op.qrImagem.isEmpty()) bmp = qrBitmapImagem(op.qrImagem);
        if (bmp == null && !op.qrUrl.isEmpty()) bmp = qrBitmapUrl(op.qrUrl);
        if (bmp == null && !op.textoQr().isEmpty()) bmp = qrBitmapTexto(op.textoQr());
        if (bmp == null) {
            if (!op.qrUrl.isEmpty() && !qrUrlCache.containsKey(op.qrUrl))
                cardTxt(card, "Carregando o QR…", 15, false, muted());
            return;
        }
        ImageView iv = new ImageView(this);
        iv.setImageBitmap(bmp);
        iv.setBackgroundColor(Color.WHITE);
        iv.setPadding(dp(8), dp(8), dp(8), dp(8));
        iv.setContentDescription("QR Code de pagamento " + op.nome);
        LinearLayout.LayoutParams lp = new LinearLayout.LayoutParams(dp(276), dp(276));
        lp.gravity = Gravity.CENTER_HORIZONTAL;
        lp.topMargin = dp(8); lp.bottomMargin = dp(8);
        iv.setLayoutParams(lp);
        card.addView(iv);
        TextView dica = cardTxt(card, "QR Code do pagamento — ler com o app do banco.",
            15, false, muted());
        dica.setGravity(Gravity.CENTER);
    }
    /**
     * Cartão de uma opção de pagamento (Pix ou provedor) + ações.
     * confirmarCliente=true na cobrança: verificar no servidor e/ou
     * confirmar o recebimento conferido pelo entregador.
     */
    void renderOpcaoPagamento(final Pagamentos.Opcao op, boolean confirmarCliente) {
        LinearLayout c = card();
        cardTxt(c, (op.ehPix() ? "📱 " : "💳 ") + op.nome
            + (op.nome.equals(op.tipoLabel()) ? "" : " · " + op.tipoLabel()), 19, true, textColor());
        cardTxt(c, op.statusLabel(), 16, true,
            op.pago() ? verde() : op.indisponivel() ? vermelho() : amarelo());
        if (op.valorCent != Long.MIN_VALUE && op.valorCent > 0)
            cardTxt(c, "Valor: " + (confirmarCliente
                ? Api.brlVisivel(op.valorCent) : Api.brl(op.valorCent)),
                17, true, textColor());
        if (!op.titular.isEmpty())
            cardTxt(c, "Recebedor: " + op.titular, 16, false, textColor());
        if (!op.chave.isEmpty()) {
            cardTxt(c, "Chave Pix" + (op.chaveTipo.isEmpty() ? "" : " (" + op.chaveTipo + ")") + ":",
                15, true, muted());
            TextView t = cardTxt(c, op.chave, 19, true, textColor());
            t.setTextIsSelectable(true);
        }
        mostrarQr(c, op);
        // Fora da cobrança do cliente (ex.: vale), copia-e-cola/código/link
        // embutem o valor: com o olhinho oculto não aparecem em texto
        // (copiar/abrir continua funcionando pelos botões).
        boolean esconderDados = !confirmarCliente && valoresOcultos();
        if (!op.copiaECola.isEmpty()) {
            cardTxt(c, op.copiaGeradaLocalmente
                ? "Pix copia e cola (montado da chave informada pela loja):"
                : "Pix copia e cola:", 15, true, muted());
            TextView t = cardTxt(c, esconderDados ? "•••• (oculto pelo olhinho)"
                : op.copiaECola, 13, false, textColor());
            t.setTextIsSelectable(!esconderDados);
        }
        if (!op.codigo.isEmpty() && !op.codigo.equals(op.copiaECola)) {
            cardTxt(c, "Código p/ digitar:", 15, true, muted());
            TextView t = cardTxt(c, esconderDados ? "•••• (oculto pelo olhinho)"
                : op.codigo, 17, true, textColor());
            t.setTextIsSelectable(!esconderDados);
        }
        if (!op.link.isEmpty()) {
            cardTxt(c, "Link de pagamento:", 15, true, muted());
            TextView t = cardTxt(c, esconderDados ? "•••• (oculto pelo olhinho)"
                : op.link, 14, false, textColor());
            t.setTextIsSelectable(!esconderDados);
        }
        if (!op.instrucoes.isEmpty()) cardTxt(c,
            confirmarCliente ? op.instrucoes : Api.mascararTexto(this, op.instrucoes),
            16, false, textColor());
        if (!op.expiraEm.isEmpty())
            cardTxt(c, "Válido até: " + op.expiraEm.replace("T", " "), 15, false, muted());
        if (!op.temDados())
            cardTxt(c, "Os dados vêm do Painel. Se não aparecerem, atualize ou fale "
                + "com a central — não invente chave nem link.", 16, false, textColor());

        if (!op.chave.isEmpty())
            btnOutline("Copiar chave Pix", v -> copiarTexto("Chave Pix", op.chave, "Chave Pix copiada."));
        if (!op.copiaECola.isEmpty())
            btnOutline("Copiar código Pix", v -> copiarTexto("Pix", op.copiaECola, "Código Pix copiado."));
        if (!op.codigo.isEmpty() && !op.codigo.equals(op.copiaECola))
            btnOutline("Copiar código", v -> copiarTexto("Código", op.codigo, "Código copiado."));
        if (!op.link.isEmpty()) {
            btnPrimary("Abrir link de pagamento", v -> abrirLinkPagamento(op.link));
            rowBtns("Copiar link", v -> copiarTexto("Link de pagamento", op.link, "Link copiado."),
                "Enviar ao cliente", v -> compartilharTexto("Link de pagamento",
                    "Link p/ pagar o pedido: " + op.link));
        }
        if (!op.temDados() && confirmarCliente)
            btnOutline("Atualizar cobrança", v -> { pollFila(); toast("Atualizando…"); });
        if (confirmarCliente) {
            if (op.pago()) {
                pixConfirmado = true;
                body("✅ Recebimento confirmado pelo Painel.");
            } else if (!op.indisponivel()) {
                btnOutline(verificandoPagamento ? "Verificando…" : "Verificar se o pagamento caiu",
                    v -> verificarPagamento(op));
                btnGrande(pixConfirmado ? "✓ Recebimento conferido por mim"
                        : "Cliente pagou — conferi o recebimento",
                    pixConfirmado ? verdeBtn() : primary(),
                    v -> { pixConfirmado = !pixConfirmado; rerender(); });
                if (!pixConfirmado)
                    sub("Só confirme depois de conferir o recebimento. "
                        + "Se o Painel confirmar sozinho, aparece aqui.");
            }
        }
    }
    /** Pergunta ao Painel se a cobrança caiu (rota pagamento_status; reserva: fila). */
    void verificarPagamento(final Pagamentos.Opcao op) {
        if (corrida == null || verificandoPagamento) return;
        verificandoPagamento = true;
        toast("Verificando com a loja…");
        JSONObject b = idBody(corridaId(corrida));
        try {
            b.put("provedor_id", op.id); b.put("provedor_nome", op.nome);
            b.put("tipo", op.tipo); b.put("forma", op.tipo);
            if (!op.transacaoId.isEmpty()) b.put("transacao_id", op.transacaoId);
        } catch (Exception ignored) {}
        call("pagamento_status", b, true, r -> {
            verificandoPagamento = false;
            if (r.ok()) {
                if (aplicarStatusPagamento(r.json)) {
                    pixConfirmado = true; vibrate();
                    toast("✅ Pagamento confirmado pelo Painel.");
                } else toast("Ainda não caiu. Aguarde um pouco e verifique de novo.");
                if (screen.equals(S_COBRANCA) || screen.equals(S_FINALIZAR)) rerender();
            } else if (r.code == 404 || r.code == 405 || r.code == 501) {
                verificarPagamentoPelaFila(op);
            } else if (r.code == 0) {
                toast("Sem conexão p/ verificar. Confira o recebimento e confirme aqui.");
            } else toast(r.message());
        });
    }
    void verificarPagamentoPelaFila(final Pagamentos.Opcao op) {
        call("fila", new JSONObject(), false, r -> {
            boolean confirmado = false;
            if (r.ok()) {
                JSONObject ativa = Api.obj(Api.data(r.json),
                    "corrida_ativa", "ativa", "entrega_ativa", "corrida", "entrega");
                if (ativa != null && corrida != null
                        && corridaId(ativa).equals(corridaId(corrida))) {
                    corrida = ativa; saveCorrida();
                    confirmado = jaPago(ativa);
                }
            }
            if (confirmado) {
                pixConfirmado = true; vibrate();
                toast("✅ Pagamento confirmado pelo Painel.");
            } else toast("O Painel ainda não confirma sozinho. Confira o recebimento e confirme aqui.");
            if (screen.equals(S_COBRANCA) || screen.equals(S_FINALIZAR)) rerender();
        });
    }
    /** Lê status pago de uma resposta e guarda a opção atualizada. */
    boolean aplicarStatusPagamento(JSONObject json) {
        JSONObject d = Api.data(json);
        JSONObject pag = Api.obj(d, "pagamento", "cobranca");
        JSONObject prov = Api.obj(d, "provedor", "opcao", "opcao_pagamento");
        if (pag != null && corrida != null) {
            try { corrida.put("pagamento", pag); saveCorrida(); } catch (Exception ignored) {}
        }
        if (prov != null && corrida != null) {
            pagamentoAtualizado = prov;
            pagamentoAtualizadoCorridaId = corridaId(corrida);
        }
        JSONObject[] fontes = {d, pag, prov};
        for (JSONObject f : fontes) {
            if (f == null) continue;
            if (f.optBoolean("pago", false) || f.optBoolean("confirmado", false)) return true;
            String s = Api.first(f, "status", "situacao", "pagamento_status")
                .toLowerCase(Locale.ROOT);
            if (s.contains("pago") || s.contains("confirmado") || s.contains("aprovado")) return true;
            Pagamentos.Opcao op = Pagamentos.deObjeto(f);
            if (op != null && op.pago()) return true;
        }
        return corrida != null && jaPago(corrida);
    }
    /** Chave Pix do próprio entregador (p/ a loja pagar vale/repasse). */
    Pagamentos.Opcao chavePixPropria() {
        Pagamentos.Opcao op = new Pagamentos.Opcao();
        op.id = "pix_entregador"; op.tipo = "pix"; op.nome = "Sua chave Pix";
        op.chave = Api.first(perfil, "pix_chave", "chave_pix");
        op.chaveTipo = Api.first(perfil, "pix_tipo", "tipo_chave");
        op.titular = Api.first(perfil, "pix_titular", "titular");
        op.cidade = Api.first(perfil, "pix_cidade", "cidade");
        op.copiaECola = Api.first(perfil, "pix_copia_e_cola", "copia_e_cola");
        Pagamentos.completarPix(op, 0, Api.first(config, "cidade", "cidade_loja"));
        return op;
    }
    void renderChavePropria(boolean comQr) {
        Pagamentos.Opcao op = chavePixPropria();
        LinearLayout c = card();
        cardTxt(c, "📱 Receber da loja por Pix", 18, true, textColor());
        if (op.chave.isEmpty()) {
            cardTxt(c, "Você ainda não cadastrou sua chave Pix. Cadastre no Perfil "
                + "p/ a loja pagar seu vale e repasse nela.", 16, false, textColor());
            if (!screen.equals(S_PERFIL))
                btnOutline("Cadastrar chave Pix no Perfil", v -> render(S_PERFIL));
            return;
        }
        if (comQr) cardTxt(c, "Chave salva no seu perfil:", 15, true, muted());
        if (!op.titular.isEmpty()) cardTxt(c, "Titular: " + op.titular, 16, false, textColor());
        cardTxt(c, "Chave" + (op.chaveTipo.isEmpty() ? "" : " (" + op.chaveTipo + ")") + ":",
            15, true, muted());
        TextView t = cardTxt(c, op.chave, 19, true, textColor());
        t.setTextIsSelectable(true);
        if (comQr) {
            if (!op.copiaECola.isEmpty()) {
                mostrarQr(c, op);
                cardTxt(c, "Pix copia e cola (sem valor — quem paga digita):", 15, true, muted());
                TextView cc = cardTxt(c, valoresOcultos()
                    ? "•••• (oculto pelo olhinho)" : op.copiaECola,
                    13, false, textColor());
                cc.setTextIsSelectable(!valoresOcultos());
            } else cardTxt(c, "QR aparece quando titular e cidade estiverem completos, "
                + "ou quando a loja enviar seu copia-e-cola.", 15, false, muted());
        }
        btnOutline("Copiar minha chave Pix",
            v -> copiarTexto("Chave Pix", op.chave, "Sua chave Pix foi copiada."));
        if (comQr && !op.copiaECola.isEmpty())
            btnOutline("Copiar meu copia-e-cola",
                v -> copiarTexto("Pix", op.copiaECola, "Copia-e-cola copiado."));
    }

    // ================= T11 Cobrança / T12 Comprovação / T13 Resumo =================
    void telaCobranca() {
        if (corrida == null) { cabecalho("💵", "Cobrança", "", "#16A34A"); emptyState("Nenhuma corrida ativa."); btnOutline("Voltar", v -> render(S_INICIO)); return; }
        cabecalho("💵", "Cobrança", "Receba do cliente do jeito combinado.", "#16A34A");
        etapasCorrida(2);
        String forma = formaPagamento(corrida);
        if (payForma.isEmpty()) payForma = forma;
        autoSelecionarOpcao();
        if (jaPago(corrida)) {
            LinearLayout c = card();
            cardTxt(c, "✅ NÃO COBRAR", 30, true, verde());
            cardTxt(c, "O cliente já pagou online. Só entregue e peça o código de confirmação.", 18, false, textColor());
            btnGreen("Continuar para finalizar", v -> { payForma = "ja_pago"; render(S_FINALIZAR); });
            btnOutline("Voltar", v -> render(S_ENTREGA));
            return;
        }
        LinearLayout c = card();
        cardTxt(c, "Total a cobrar", 16, true, muted());
        cardTxt(c, totalCobrarVisivel(corrida), 32, true, textColor());
        JSONObject p = Api.obj(corrida, "pagamento", "cobranca");
        JSONObject base = p != null ? p : corrida;
        // composição do total a cobrar do cliente: visível (exceção)
        String sub = Api.moneyVisivel(base, "subtotal_centavos", "subtotal");
        String taxa = Api.moneyVisivel(base, "taxa_entrega_centavos", "taxa_entrega", "frete");
        String desc = Api.moneyVisivel(base, "desconto_centavos", "desconto");
        String gorj = Api.moneyVisivel(base, "gorjeta_centavos", "gorjeta");
        if (!sub.equals("—")) cardTxt(c, "Pedido: " + sub, 16, false, muted());
        if (!taxa.equals("—")) cardTxt(c, "Taxa de entrega: " + taxa, 16, false, muted());
        if (!desc.equals("—")) cardTxt(c, "Desconto: " + desc, 16, false, muted());
        if (!gorj.equals("—")) cardTxt(c, "Gorjeta: " + gorj, 16, false, muted());
        cardTxt(c, "Forma combinada: " + formaLabel(forma), 17, true, textColor());

        label("Como o cliente pagou?");
        String[][] formas = {{"dinheiro", "💵 Dinheiro"}, {"pix", "📱 Pix"}, {"cartao", "💳 Cartão na maquininha"}};
        for (String[] f : formas) {
            final String id = f[0];
            boolean sel = payOpcaoId.isEmpty()
                && (payForma.contains(id) || (id.equals("cartao") && payForma.contains("cart")));
            Button b = btnOutline((sel ? "● " : "○ ") + f[1], v -> selecionarForma(id));
            if (sel) marcarSelecionado(b, (sel ? "● " : "○ ") + f[1]);
        }
        botoesOpcoesExtras();
        if (payForma.contains("dinheiro")) {
            String trocoPara = Api.first(base, "troco_para", "troco");
            if (!trocoPara.isEmpty()) body("Cliente pediu troco para: " + Api.moneyVisivel(base, "troco_para_centavos", "troco_para"));
            label("Valor recebido do cliente (R$)");
            EditText recebido = input("Ex.: 50,00", payTrocoPara, InputType.TYPE_CLASS_NUMBER | InputType.TYPE_NUMBER_FLAG_DECIMAL);
            recebido.setOnFocusChangeListener((v, has) -> { if (!has) payTrocoPara = recebido.getText().toString(); });
            btnOutline("Calcular troco", v -> {
                payTrocoPara = recebido.getText().toString();
                long total = Api.centavos(corrida, "total_centavos", "total", "valor_total", "total_cobrar");
                long rec = parseReais(payTrocoPara);
                if (total == Long.MIN_VALUE || rec == Long.MIN_VALUE) toast("Informe o valor recebido.");
                else if (rec < total) toast("Valor menor que o total.");
                else info("Troco", "Devolva " + Api.brlVisivel(rec - total) + " de troco.");
            });
            btnGreen("Recebi o dinheiro — continuar", v -> {
                payTrocoPara = recebido.getText().toString();
                if (payTrocoPara.trim().isEmpty()) { toast("Informe o valor recebido."); return; }
                render(S_FINALIZAR);
            });
        } else if (payForma.contains("pix")
                || (opcaoSelecionada() != null && opcaoSelecionada().ehExtra())) {
            Pagamentos.Opcao op = opcaoSelecionada();
            if (op == null) { // Pix combinado, mas servidor ainda não mandou os dados
                op = new Pagamentos.Opcao();
                op.id = "pix"; op.tipo = "pix"; op.nome = "Pix";
            }
            renderOpcaoPagamento(op, true);
            btnGreen("Continuar para finalizar", v -> render(S_FINALIZAR));
        } else if (payForma.contains("cart")) {
            label("Débito ou crédito?");
            rowBtns(("debito".equals(payCartaoTipo) ? "● " : "○ ") + "Débito", v -> { payCartaoTipo = "debito"; rerender(); },
                    ("credito".equals(payCartaoTipo) ? "● " : "○ ") + "Crédito", v -> { payCartaoTipo = "credito"; rerender(); });
            label("Código da transação (da maquininha)");
            EditText codigo = inputText("Ex.: 123456", payCartaoCodigo);
            body("Nunca anote número do cartão, validade ou CVV.");
            btnGreen("Aprovado na maquininha — continuar", v -> {
                payCartaoCodigo = codigo.getText().toString().trim();
                render(S_FINALIZAR);
            });
        } else {
            body("Escolha acima como o cliente pagou.");
        }
        btnOutline("Voltar", v -> render(S_ENTREGA));
    }
    long parseReais(String s) {
        if (s == null || s.trim().isEmpty()) return Long.MIN_VALUE;
        try {
            String v = s.trim().replace("R$", "").trim();
            if (v.contains(",") && v.contains(".")) v = v.replace(".", "").replace(",", ".");
            else if (v.contains(",")) v = v.replace(",", ".");
            return Math.round(Double.parseDouble(v) * 100);
        } catch (Exception e) { return Long.MIN_VALUE; }
    }
    void telaComprovacao() {
        if (corrida == null) { cabecalho("✅", "Comprovação", "", "#059669"); emptyState("Nenhuma corrida ativa."); btnOutline("Voltar", v -> render(S_INICIO)); return; }
        cabecalho("✅", "Comprovação da entrega", "Peça o código de 4 dígitos ao cliente.", "#059669");
        etapasCorrida(3);
        label("Código do cliente");
        EditText codigo = input("4 dígitos", proofCodigo, InputType.TYPE_CLASS_NUMBER);
        codigo.setTextSize(28); codigo.setGravity(Gravity.CENTER);
        String exige = Api.first(config, "comprovacao", "comprovacao_tipo", "exigir_comprovacao");
        boolean assAtiva = assinaturaAtiva();
        if (!assAtiva) { proofAssinaturaB64 = ""; mostrarAssinatura = false; }
        body(assAtiva
            ? "Se o cliente não tiver o código, anexe foto ou assinatura" + (exige.isEmpty() ? "." : " (configurado pela loja: " + exige + ").")
            : "Se o cliente não tiver o código, anexe a foto da entrega.");
        btnOutline(proofFotoB64.isEmpty() ? "📷 Foto da entrega" : "✓ Foto anexada — trocar", v -> {
            proofCodigo = codigo.getText().toString(); pickPhoto("comprovacao");
        });
        if (assAtiva) {
            label("Assinatura do cliente (desenhe com o dedo)");
            assinaturaView = new SignatureView(this);
            LinearLayout.LayoutParams lp = new LinearLayout.LayoutParams(-1, dp(160));
            lp.bottomMargin = dp(8); assinaturaView.setLayoutParams(lp);
            content.addView(assinaturaView);
            btnOutline("Limpar assinatura", v -> { if (assinaturaView != null) assinaturaView.clear(); });
        }
        if (!erroTela.isEmpty()) txt(erroTxt(), 17, true, vermelho());
        btnGrande("🏁  ENTREGUEI — concluir", verdeBtn(), v -> {
            proofCodigo = codigo.getText().toString().trim();
            if (assinaturaView != null && assinaturaView.hasDrawing()) proofAssinaturaB64 = assinaturaView.toBase64();
            if (proofCodigo.length() != 4 && proofFotoB64.isEmpty()
                    && (!assinaturaAtiva() || proofAssinaturaB64.isEmpty())) {
                erroTela = assinaturaAtiva()
                    ? "Informe o código de 4 dígitos, ou anexe foto/assinatura."
                    : "Informe o código de 4 dígitos, ou anexe a foto.";
                rerender(); return;
            }
            concluir();
        });
        btnOutline("Voltar para cobrança", v -> render(S_COBRANCA));
    }
    void concluir() {
        if (corrida == null || carregando) return;
        carregando = true; erroTela = ""; rerender(); toast("Finalizando…");
        JSONObject b = idBody(corridaId(corrida));
        try {
            b.put("event_id", UUID.randomUUID().toString());
            b.put("status", "ENTREGUE"); b.put("acao", "concluir"); b.put("occurred_at", nowIso());
            JSONObject pag = new JSONObject();
            pag.put("forma", payForma.isEmpty() ? formaPagamento(corrida) : payForma);
            Pagamentos.Opcao opSel = opcaoSelecionada();
            if (opSel != null) {
                pag.put("provedor_id", opSel.id);
                pag.put("provedor_nome", opSel.nome);
                pag.put("tipo", opSel.tipo);
                if (!opSel.transacaoId.isEmpty()) pag.put("transacao_id", opSel.transacaoId);
                if (!opSel.codigo.isEmpty()) pag.put("codigo_pagamento", opSel.codigo);
            }
            pag.put("confirmado_pelo_entregador", pixConfirmado);
            if (pixConfirmado) pag.put("status_informado", "pago");
            long rec = parseReais(payTrocoPara);
            if (rec != Long.MIN_VALUE) { pag.put("recebido_centavos", rec); pag.put("troco_para_centavos", rec); }
            if (!payCartaoCodigo.isEmpty()) { pag.put("cartao_tipo", payCartaoTipo); pag.put("codigo_transacao", payCartaoCodigo); }
            b.put("pagamento", pag);
            JSONObject prov = new JSONObject();
            if (!proofCodigo.isEmpty()) prov.put("codigo", proofCodigo);
            if (!proofFotoB64.isEmpty()) prov.put("foto_base64", proofFotoB64);
            if (!proofAssinaturaB64.isEmpty()) prov.put("assinatura_base64", proofAssinaturaB64);
            b.put("comprovacao", prov);
            if (!proofCodigo.isEmpty()) b.put("codigo_confirmacao", proofCodigo);
            // Campos planos que o Painel lê (o aninhado sozinho fazia
            // foto/assinatura "sumirem" e a entrega não concluir).
            String formaPlana = payForma.isEmpty() ? formaPagamento(corrida) : payForma;
            if (formaPlana.contains("pago") || formaPlana.contains("online"))
                formaPlana = "sem_cobranca";
            else if (formaPlana.contains("pix")) formaPlana = "pix";
            else if (formaPlana.contains("cart")) formaPlana = "cartao";
            else if (formaPlana.contains("dinheiro")) formaPlana = "dinheiro";
            b.put("forma_recebimento", formaPlana);
            long recPlano = parseReais(payTrocoPara);
            if (recPlano != Long.MIN_VALUE) {
                b.put("valor_recebido", recPlano / 100.0);
                b.put("troco_para", recPlano / 100.0);
            }
            if (!proofCodigo.isEmpty()) b.put("codigo", proofCodigo);
            if (!proofFotoB64.isEmpty()) b.put("foto_base64", proofFotoB64);
            if (!proofAssinaturaB64.isEmpty())
                b.put("assinatura_desenho", proofAssinaturaB64);
        } catch (Exception ignored) {}
        putLocation(b);
        final JSONObject corridaFinal = corrida;
        ultimoResumoInfo = "Pedido " + Api.first(corrida, "numero", "pedido_numero", "id")
            + (jaPago(corrida) ? " · já pago (nada cobrado)"
               : " · cobrado " + totalCobrar(corrida) + " (" + formaLabel(
                   payForma.isEmpty() ? formaPagamento(corrida) : payForma) + ")")
            + (!proofCodigo.isEmpty() ? " · código confirmado"
               : !proofFotoB64.isEmpty() ? " · foto anexada"
               : !proofAssinaturaB64.isEmpty() ? " · assinatura coletada" : "");
        call("concluir", b, true, r -> {
            carregando = false;
            if (r.ok()) {
                JSONObject d = Api.data(r.json);
                resumo = d;
                JSONObject rc = Api.obj(resumo, "corrida", "entrega", "resumo");
                if (rc != null) resumo = rc;
                if (resumo == null || resumo.length() == 0) resumo = corridaFinal;
                registrarGanhoPessoal(corridaFinal, resumo);
                JSONObject proxima = Api.obj(d, "proxima_entrega", "proxima");
                limparFinalizacao(corridaFinal);
                erroTela = ""; vibrate();
                irParaProxima(proxima, corridaFinal,
                    "✓ Entrega concluída!");
            } else if (r.code == 0) {
                store.enqueue("concluir", b); updateOfflineBar();
                resumo = corridaFinal; registrarGanhoPessoal(corridaFinal, resumo);
                java.util.List<JSONObject> restantes =
                    paradasAbertas(corridaId(corridaFinal));
                JSONObject proxima = restantes.isEmpty() ? null : restantes.get(0);
                limparFinalizacao(corridaFinal);
                irParaProxima(proxima, corridaFinal,
                    "Sem conexão: conclusão guardada no aparelho, envia em ordem.");
            } else {
                // erro curto na tela, sem travar nem perder o que preencheu
                erroTela = r.message();
                toast(r.message());
                rerender();
            }
        });
    }
    void limparFinalizacao(JSONObject corridaFinal) {
        payForma = ""; payTrocoPara = ""; payCartaoCodigo = ""; payOpcaoId = "";
        pagamentoAtualizado = null; pagamentoAtualizadoCorridaId = "";
        proofCodigo = ""; proofFotoB64 = ""; proofAssinaturaB64 = "";
        pixConfirmado = false; mostrarAssinatura = false;
        prefs.edit().remove("troco_confirmado_" + corridaId(corridaFinal)).apply();
        // tira a concluída da rota local
        if (filaEntregas != null) {
            JSONArray nova = new JSONArray();
            for (int i = 0; i < filaEntregas.length(); i++) {
                JSONObject it = filaEntregas.optJSONObject(i);
                if (it != null && !corridaId(it).equals(corridaId(corridaFinal)))
                    nova.put(it);
            }
            guardarFila(nova, "");
        }
    }
    /** Concluiu e tem mais na rota: vai direto p/ a próxima. */
    void irParaProxima(JSONObject proxima, JSONObject concluida, String msg) {
        if (proxima != null && !corridaId(proxima).isEmpty()
                && !corridaId(proxima).equals(corridaId(concluida))
                && !statusOf(proxima).equals("ENTREGUE")) {
            corrida = proxima;
            entregaAtualId = corridaId(proxima);
            saveCorrida();
            aviso = msg + " Próxima: " + clienteNome(proxima)
                + (iniciada(proxima) ? "." : " — toque INICIAR quando sair.");
            render(stageScreen());
            pollFila();
            return;
        }
        corrida = null; entregaAtualId = ""; saveCorrida();
        if (!online) LocationService.stop(this);
        aviso = msg;
        render(S_RESUMO);
        pollFila();
    }
    /** Anota o ganho da corrida no "Meu bolso" (só neste aparelho, como
     *  "a receber" até o repasse). Sem valor informado pela loja, não
     *  inventa: o entregador anota manualmente se quiser. Não duplica. */
    void registrarGanhoPessoal(JSONObject corridaFinal, JSONObject resumoCorrida) {
        ultimoGanhoAnotado = false; ultimoGanhoCent = 0;
        try {
            long cent = Api.centavos(resumoCorrida, "ganho_centavos", "ganho",
                "valor_entregador", "taxa_entregador", "valor_corrida", "ganho_estimado");
            if (cent == Long.MIN_VALUE || cent <= 0)
                cent = Api.centavos(corridaFinal, "ganho_centavos", "ganho",
                    "valor_entregador", "taxa_entregador", "valor_corrida", "ganho_estimado");
            if (cent == Long.MIN_VALUE || cent <= 0) return;
            PessoalDb.Lanc l = new PessoalDb.Lanc();
            l.tipo = PessoalDb.TIPO_GANHO; l.categoria = "Entrega da empresa";
            l.descricao = "Entrega pedido "
                + Api.first(corridaFinal, "numero", "pedido_numero", "id")
                + " · " + lojaNome(corridaFinal);
            l.valorCent = cent; l.data = PessoalDb.hoje(); l.recebido = false;
            String id = corridaId(corridaFinal);
            l.ref = id.isEmpty() ? null : "empresa:" + id;
            long novo = pessoal.salvar(l);
            ultimoGanhoAnotado = novo > 0;
            ultimoGanhoCent = cent;
        } catch (Exception ignored) {}
    }
    void telaResumo() {
        cabecalho("🎉", "Entrega concluída!", "Bom trabalho! Veja o resumo da corrida.", "#16A34A");
        if (!ultimoResumoInfo.isEmpty()) {
            LinearLayout ok = card();
            cardTxt(ok, "✓ " + Api.mascararTexto(this, ultimoResumoInfo), 18, true, verde());
        }
        JSONObject r = resumo != null ? resumo : new JSONObject();
        LinearLayout c = card();
        cardTxt(c, "Você ganhou nesta corrida", 16, true, muted());
        cardTxt(c, ganho(r), 32, true, verde());
        String[][] linhas = {
            {"Taxa base", Api.money(r, "taxa_base_centavos", "taxa_base")},
            {"Por distância", Api.money(r, "valor_km_centavos", "valor_km", "por_km")},
            {"Espera", Api.money(r, "espera_centavos", "espera")},
            {"Bônus", Api.money(r, "bonus_centavos", "bonus")},
            {"Gorjeta", Api.money(r, "gorjeta_centavos", "gorjeta")},
            {"Descontos", Api.money(r, "descontos_centavos", "descontos")},
        };
        for (String[] l : linhas) if (!l[1].equals("—")) cardTxt(c, l[0] + ": " + l[1], 17, false, textColor());
        String tempo = Api.first(r, "tempo_minutos", "duracao_minutos", "tempo");
        if (!tempo.isEmpty()) cardTxt(c, "Tempo: " + tempo + " min", 17, false, muted());
        String dist = distancia(r);
        if (!dist.isEmpty()) cardTxt(c, "Distância: " + dist, 17, false, muted());
        String nota = Api.first(r, "avaliacao", "nota_loja", "nota");
        if (!nota.isEmpty()) cardTxt(c, "Avaliação da loja: ⭐ " + nota, 17, false, muted());
        cardTxt(c, "Valores calculados pelo Painel. Confira no extrato em Ganhos.", 15, false, muted());
        if (ultimoGanhoAnotado) {
            LinearLayout mb = card();
            cardTxt(mb, "💰 Anotado no seu Meu bolso: " + Api.brl(ultimoGanhoCent)
                + " (a receber). Só neste aparelho — a loja não vê.", 16, false, textColor());
        }
        btnGreen(online ? "Pronto para a próxima" : "Voltar ao início", v -> { render(S_INICIO); pollFila(); });
        rowBtns("Ver meus ganhos", v -> render(S_GANHOS),
            "💰 Meu bolso", v -> render(S_PESSOAL));
    }


    // ================= Troco a levar =================
    /** Troco que o entregador precisa levar. Prefere campo explícito do servidor
     *  (troco_levar_centavos etc.); senão, em dinheiro com "troco para X",
     *  é X - total. 0 = não precisa levar troco. */
    long trocoALevar(JSONObject c) {
        if (c == null || jaPago(c)) return 0;
        JSONObject p = Api.obj(c, "pagamento", "cobranca");
        JSONObject[] fontes = p != null ? new JSONObject[]{p, c} : new JSONObject[]{c};
        for (JSONObject f : fontes) {
            long v = Api.centavos(f, "troco_levar_centavos",
                "troco_levar", "troco_a_levar", "levar_troco", "valor_troco_levar", "troco_entregador");
            if (v == Long.MIN_VALUE)
                v = Api.centavos(f, "troco_a_levar_centavos");
            if (v == Long.MIN_VALUE)
                v = Api.centavos(f, "levar_troco_centavos");
            if (v != Long.MIN_VALUE) return Math.max(0, v);
        }
        String forma = formaPagamento(c);
        if (!forma.isEmpty() && !forma.contains("dinheiro") && !forma.contains("especie")
                && !forma.contains("espécie")) return 0;
        for (JSONObject f : fontes) {
            long para = Api.centavos(f, "troco_para_centavos", "troco_para");
            long total = Api.centavos(c, "total_centavos", "total", "valor_total", "total_cobrar");
            if (para != Long.MIN_VALUE && total != Long.MIN_VALUE && para > total) return para - total;
        }
        return 0;
    }
    boolean trocoConfirmado(JSONObject c) {
        return c != null && prefs.getLong("troco_confirmado_" + corridaId(c), 0) == trocoALevar(c)
            && trocoALevar(c) > 0;
    }
    void bannerTroco(JSONObject c) {
        long t = trocoALevar(c);
        if (t <= 0) return;
        LinearLayout b = card();
        if (trocoConfirmado(c)) cardTxt(b, "💵 Troco confirmado: você saiu com " + Api.brlVisivel(t) + ".", 18, true, verde());
        else {
            cardTxt(b, "💵 Levar troco: " + Api.brlVisivel(t), 20, true, amarelo());
            cardTxt(b, "Confirme antes de sair da loja.", 16, false, textColor());
            btnPrimary("Confirmar que peguei o troco", v -> { pendenteAposTroco = ""; render(S_TROCO); });
        }
    }
    void iniciarEntrega() {
        if (!temLocalizacao()) { info("GPS necessário", "Ative a localização para iniciar a entrega."); render(S_PERMISSOES); return; }
        LocationService.start(this);
        mudarStatus("EM_ROTA", "iniciar_entrega", S_ENTREGA);
    }
    void telaTroco() {
        if (corrida == null) { cabecalho("💵", "Troco", "", "#D97706"); emptyState("Nenhuma corrida ativa."); btnOutline("Voltar", v -> render(S_INICIO)); return; }
        long t = trocoALevar(corrida);
        cabecalho("💵", "Troco da entrega", "Confirme que saiu com o troco antes de ir.", "#D97706");
        if (t <= 0) {
            emptyState("Esta corrida não pede troco.");
            btnPrimary("Voltar para a corrida", v -> render(stageScreen())); return;
        }
        LinearLayout c = card();
        cardTxt(c, "Leve de troco", 17, true, muted());
        cardTxt(c, Api.brlVisivel(t), 40, true, amarelo());
        cardTxt(c, "Pedido nº " + Api.first(corrida, "numero", "pedido_numero", "id")
            + " · " + clienteNome(corrida), 18, true, textColor());
        cardTxt(c, "Cobrar do cliente: " + totalCobrarVisivel(corrida) + " em dinheiro.", 17, false, textColor());
        JSONObject p = Api.obj(corrida, "pagamento", "cobranca");
        String para = Api.moneyVisivel(p != null ? p : corrida, "troco_para_centavos", "troco_para");
        if (!para.equals("—")) cardTxt(c, "Cliente paga com " + para + " — devolva " + Api.brlVisivel(t) + ".", 17, false, textColor());
        body("Pegue o troco na loja e confira as notas/moedas antes de sair.");
        btnGrande("✓ Saí com o troco de " + Api.brlVisivel(t), verdeBtn(), v -> {
            prefs.edit().putLong("troco_confirmado_" + corridaId(corrida), t).apply();
            toastVisivel("Troco confirmado: " + Api.brlVisivel(t));
            String pend = pendenteAposTroco; pendenteAposTroco = "";
            if (pend.equals("coletado")) mudarStatus("COLETADA", "coletado", S_ENTREGA);
            else if (pend.equals("iniciar")) iniciarEntrega();
            else render(stageScreen());
        });
        btnOutline("Ainda não peguei o troco", v -> {
            pendenteAposTroco = "";
            aviso = "Sem confirmar o troco você não avança nesta corrida.";
            render(stageScreen());
        });
    }

    // ================= Maquininha (perfil) =================
    JSONObject maquininhaObj() {
        JSONObject m = Api.obj(perfil, "maquininha", "cartao_maquininha", "pos", "maquina_cartao");
        if (m == null) {
            JSONObject e = Api.obj(perfil, "entregador", "usuario", "driver");
            if (e != null) m = Api.obj(e, "maquininha", "cartao_maquininha", "pos");
        }
        if (m == null) m = Api.obj(config, "maquininha", "cartao_maquininha", "pos");
        return m;
    }
    String campoMaquininha(String[] doObj, String[] soltos) {
        JSONObject m = maquininhaObj();
        String v = m != null ? Api.first(m, doObj) : "";
        if (v.isEmpty()) v = Api.first(perfil, soltos);
        if (v.isEmpty()) {
            JSONObject e = Api.obj(perfil, "entregador", "usuario", "driver");
            if (e != null) v = Api.first(e, soltos);
        }
        if (v.isEmpty()) v = Api.first(config, soltos);
        return v;
    }
    String maquininhaCodigo() {
        return campoMaquininha(
            new String[]{"codigo", "codigo_maquininha", "serial", "numero_serie", "id", "pos_codigo"},
            new String[]{"maquininha_codigo", "codigo_maquininha", "pos_codigo", "maquininha_serial"});
    }
    String maquininhaEmpresa() {
        return campoMaquininha(
            new String[]{"empresa", "empresa_maquininha", "adquirente", "operadora", "nome", "bandeira_empresa"},
            new String[]{"maquininha_empresa", "empresa_maquininha", "adquirente", "operadora_cartao"});
    }

    // ================= Rota de sugestão =================
    // Contrato esperado do Painel (cliente tolerante a 404 enquanto não existir):
    //   GET  route=rota_sugerida -> {ok:true, rota:{id, aceita, paradas:[
    //          {ordem, entrega_id, numero, tipo:"coleta"|"entrega", nome, endereco,
    //           bairro, lat, lng, telefone, status, distancia_km, eta_minutos}]}}
    //   POST route=rota_aceitar {rota_id, paradas:[entrega_id...]} -> {ok:true}
    // Sem a rota no servidor: monta a sugestão no aparelho a partir da corrida
    // ativa (coleta -> entrega) e o aceite fica salvo no aparelho/fila offline.
    /** Mapa da rota: todas as paradas numeradas (lat/lng quando
     *  houver; senão grade na ordem). Atual em verde. */
    View mapaParadas(final java.util.List<JSONObject> paradas) {
        View v = new View(this) {
            @Override protected void onDraw(Canvas cv) {
                int w = getWidth(), h = getHeight();
                Paint paint = new Paint(Paint.ANTI_ALIAS_FLAG);
                paint.setColor(dark() ? Color.parseColor("#16202B")
                    : Color.parseColor("#DCEFE3"));
                cv.drawRect(0, 0, w, h, paint);
                paint.setColor(dark() ? Color.parseColor("#1E2A38")
                    : Color.parseColor("#CBE7D6"));
                for (int i = 0; i < 5; i++) for (int j = 0; j < 3; j++)
                    cv.drawRoundRect(w * (0.03f + i * 0.2f), h * (0.06f + j * 0.32f),
                        w * (0.16f + i * 0.2f), h * (0.28f + j * 0.32f),
                        dp(8), dp(8), paint);
                paint.setColor(dark() ? Color.parseColor("#334155") : Color.WHITE);
                paint.setStrokeWidth(dp(9)); paint.setStrokeCap(Paint.Cap.ROUND);
                cv.drawLine(0, h * 0.75f, w, h * 0.28f, paint);
                cv.drawLine(w * 0.25f, h, w * 0.58f, 0, paint);
                cv.drawLine(0, h * 0.2f, w, h * 0.58f, paint);
                int n = paradas.size();
                if (n == 0) return;
                double minLat = 1e9, maxLat = -1e9, minLng = 1e9, maxLng = -1e9;
                boolean temCoord = true;
                double[] lats = new double[n], lngs = new double[n];
                for (int i = 0; i < n; i++) {
                    JSONObject par = paradas.get(i);
                    String la = Api.first(par, "lat", "latitude");
                    String lo = Api.first(par, "lng", "lon", "longitude");
                    try {
                        lats[i] = Double.parseDouble(la);
                        lngs[i] = Double.parseDouble(lo);
                        if (lats[i] == 0 || lngs[i] == 0) temCoord = false;
                    } catch (Exception e) { temCoord = false; }
                    minLat = Math.min(minLat, lats[i]); maxLat = Math.max(maxLat, lats[i]);
                    minLng = Math.min(minLng, lngs[i]); maxLng = Math.max(maxLng, lngs[i]);
                }
                if (maxLat - minLat < 0.0005) { maxLat += 0.0005; minLat -= 0.0005; }
                if (maxLng - minLng < 0.0005) { maxLng += 0.0005; minLng -= 0.0005; }
                float[] xs = new float[n], ys = new float[n];
                for (int i = 0; i < n; i++) {
                    if (temCoord) {
                        xs[i] = (float) (w * (0.12 + 0.76
                            * (lngs[i] - minLng) / (maxLng - minLng)));
                        ys[i] = (float) (h * (0.86 - 0.72
                            * (lats[i] - minLat) / (maxLat - minLat)));
                    } else {
                        int colunas = (int) Math.ceil(Math.sqrt(n * 1.6));
                        int linhas = (int) Math.ceil((double) n / colunas);
                        int col = i % colunas, lin = i / colunas;
                        xs[i] = w * (colunas == 1 ? 0.5f
                            : 0.14f + 0.72f * col / (colunas - 1));
                        ys[i] = h * (linhas == 1 ? 0.5f
                            : 0.2f + 0.6f * lin / (linhas - 1));
                    }
                }
                paint.setColor(Color.parseColor("#2563EB"));
                paint.setStrokeWidth(dp(4));
                paint.setStyle(Paint.Style.STROKE);
                Path caminho = new Path();
                caminho.moveTo(xs[0], ys[0]);
                for (int i = 1; i < n; i++) caminho.lineTo(xs[i], ys[i]);
                cv.drawPath(caminho, paint);
                paint.setStyle(Paint.Style.FILL);
                paint.setTextAlign(Paint.Align.CENTER);
                for (int i = 0; i < n; i++) {
                    JSONObject par = paradas.get(i);
                    boolean atual = corrida != null
                        && corridaId(par).equals(corridaId(corrida));
                    paint.setColor(atual ? Color.parseColor("#16A34A")
                        : Color.parseColor("#DC2626"));
                    cv.drawCircle(xs[i], ys[i], dp(atual ? 19 : 16), paint);
                    paint.setColor(Color.WHITE);
                    paint.setStrokeWidth(dp(2));
                    paint.setStyle(Paint.Style.STROKE);
                    cv.drawCircle(xs[i], ys[i], dp(atual ? 19 : 16), paint);
                    paint.setStyle(Paint.Style.FILL);
                    paint.setTypeface(Typeface.DEFAULT_BOLD);
                    paint.setTextSize(dp(16));
                    cv.drawText(String.valueOf(i + 1), xs[i],
                        ys[i] + dp(6), paint);
                }
            }
        };
        LinearLayout.LayoutParams lp = new LinearLayout.LayoutParams(-1, dp(240));
        lp.bottomMargin = dp(12);
        v.setLayoutParams(lp);
        v.setContentDescription("Mapa com " + paradas.size() + " paradas numeradas");
        return v;
    }
    void telaRotaSugerida() {
        cabecalho("🗺️", "Minha rota", "Todas as paradas no mapa. Toque p/ trocar a atual.", "#2563EB");
        if (rotaParadas == null && !rotaCarregando) { carregarRota(); }
        if (rotaCarregando) { loadingState("Buscando a rota sugerida…"); return; }
        if (rotaParadas == null || rotaParadas.length() == 0) {
            emptyState(rotaErro.isEmpty()
                ? "Nenhuma rota sugerida agora. Quando a loja montar sua rota, as paradas aparecem aqui na ordem."
                : rotaErro);
            btnPrimary("Tentar de novo", v -> { rotaParadas = null; rotaErro = ""; rerender(); });
            btnOutline("Voltar", v -> render(corrida != null ? stageScreen() : S_INICIO));
            return;
        }
        sub(rotaParadas.length() + " parada(s) nesta ordem"
            + (rotaFonte.equals("aparelho") ? " · montada no aparelho" : ""));
        java.util.List<JSONObject> paradasMapa = new ArrayList<>();
        for (int i = 0; i < rotaParadas.length(); i++) {
            JSONObject pp = rotaParadas.optJSONObject(i);
            if (pp != null) paradasMapa.add(pp);
        }
        content.addView(mapaParadas(paradasMapa));
        if (rotaAceita) {
            LinearLayout ok = card();
            cardTxt(ok, "✓ Rota aceita — todas as paradas no mapa acima.", 18, true, verde());
        }
        boolean proximaMarcada = false;
        for (int i = 0; i < rotaParadas.length(); i++) {
            JSONObject p = rotaParadas.optJSONObject(i);
            if (p == null) continue;
            String st = Api.first(p, "status", "situacao").toUpperCase(Locale.ROOT);
            boolean feita = st.contains("ENTREGUE") || st.contains("COLETAD") && i == 0 && corrida != null
                && (statusOf(corrida).equals("COLETADA") || statusOf(corrida).equals("EM_ROTA")
                    || statusOf(corrida).equals("NO_DESTINO")) || st.contains("CONCLU") || st.contains("FEITA");
            boolean proxima = !feita && !proximaMarcada;
            if (proxima) proximaMarcada = true;
            LinearLayout c = card();
            String tipo = Api.first(p, "tipo", "etapa").toLowerCase(Locale.ROOT);
            String rotuloTipo = tipo.contains("coleta") || tipo.contains("loja") ? "Coleta na loja" : "Entrega";
            cardTxt(c, (feita ? "✓ " : "") + (i + 1) + "ª parada · " + rotuloTipo
                + (proxima ? " · PRÓXIMA" : ""), 20, true, feita ? verde() : proxima ? accent() : textColor());
            String nome = Api.first(p, "nome", "cliente_nome", "loja_nome", "destinatario");
            if (!nome.isEmpty()) cardTxt(c, nome, 19, true, textColor());
            String end = Api.first(p, "endereco", "endereço", "address");
            String bairro = Api.first(p, "bairro");
            if (!end.isEmpty()) cardTxt(c, "📍 " + end + (bairro.isEmpty() || end.contains(bairro) ? "" : " · " + bairro), 17, false, textColor());
            String pedido = Api.first(p, "numero", "pedido_numero", "pedido");
            String dist = Api.first(p, "distancia_km", "distancia");
            String eta = Api.first(p, "eta_minutos", "tempo_minutos", "eta");
            String extra = (pedido.isEmpty() ? "" : "Pedido nº " + pedido)
                + (dist.isEmpty() ? "" : " · " + dist + " km")
                + (eta.isEmpty() ? "" : " · ~" + eta + " min");
            if (!extra.isEmpty()) cardTxt(c, extra, 16, false, muted());
            String destino = destinoParada(p);
            if (!destino.isEmpty() && !feita) {
                rowBtns("🧭 Abrir no Maps", v -> navegarDestino(destino, "maps"),
                        "🧭 Abrir no Waze", v -> navegarDestino(destino, "waze"));
            }
            final JSONObject paradaSel = p;
            boolean ehAtual = corrida != null
                && corridaId(p).equals(corridaId(corrida));
            if (!feita && !ehAtual
                    && !Api.first(p, "entrega_id", "id").isEmpty())
                btnGrande("▶  Fazer esta agora", Color.parseColor("#2563EB"),
                    v -> selecionarEntrega(paradaSel));
            else if (!feita && ehAtual && !iniciada(p))
                btnGrande("▶  INICIAR ESTA ENTREGA", verdeBtn(),
                    v -> iniciarEntrega());
        }
        if (!rotaAceita)
            btnGrande("✓ Aceitar esta rota", verdeBtn(), v -> aceitarRota());
        if (rotaParadas.length() >= 2)
            btnOutline("Abrir rota completa no Maps", v -> abrirRotaCompletaMaps());
        rowBtns("Atualizar rota", v -> { rotaParadas = null; rotaErro = ""; rerender(); },
                "Voltar", v -> render(corrida != null ? stageScreen() : S_INICIO));
    }
    String destinoParada(JSONObject p) {
        String lat = Api.first(p, "lat", "latitude"), lng = Api.first(p, "lng", "lon", "longitude");
        if (!lat.isEmpty() && !lng.isEmpty()) return lat + "," + lng;
        return Api.first(p, "endereco", "endereço", "address");
    }
    void abrirRotaCompletaMaps() {
        try {
            StringBuilder way = new StringBuilder(); String ultimo = "";
            for (int i = 0; i < rotaParadas.length(); i++) {
                JSONObject p = rotaParadas.optJSONObject(i);
                String d = p == null ? "" : destinoParada(p);
                if (d.isEmpty()) continue;
                if (!ultimo.isEmpty()) {
                    if (way.length() > 0) way.append("|");
                    way.append(Uri.encode(ultimo));
                }
                ultimo = d;
            }
            if (ultimo.isEmpty()) { toast("Paradas sem endereço p/ montar a rota."); return; }
            String url = "https://www.google.com/maps/dir/?api=1&destination=" + Uri.encode(ultimo)
                + (way.length() > 0 ? "&waypoints=" + way : "");
            startActivity(new Intent(Intent.ACTION_VIEW, Uri.parse(url)));
        } catch (Exception e) { toast("Não consegui abrir o Maps."); }
    }
    JSONArray paradasDe(JSONObject d) {
        if (d == null) return null;
        JSONArray a = Api.arr(d, "paradas", "paradas_sugeridas", "rota_paradas", "itens", "lista");
        if (a != null && a.length() > 0) return a;
        JSONObject rota = Api.obj(d, "rota", "rota_sugerida", "sugestao");
        if (rota != null) {
            a = Api.arr(rota, "paradas", "paradas_sugeridas", "itens", "lista");
            if (a != null && a.length() > 0) return a;
        }
        return null;
    }
    JSONArray ordenarParadas(JSONArray a) {
        java.util.List<JSONObject> lista = new ArrayList<>();
        for (int i = 0; i < a.length(); i++) {
            JSONObject p = a.optJSONObject(i);
            if (p != null) lista.add(p);
        }
        java.util.Collections.sort(lista, (x, y) -> {
            int ox = x.optInt("ordem", x.optInt("posicao", 999));
            int oy = y.optInt("ordem", y.optInt("posicao", 999));
            return Integer.compare(ox, oy);
        });
        JSONArray out = new JSONArray();
        for (JSONObject p : lista) out.put(p);
        return out;
    }
    void carregarRota() {
        // entregas da rota (fila) = todas as paradas no mapa
        if (filaEntregas != null && filaEntregas.length() > 0) {
            rotaParadas = ordenarParadas(filaEntregas);
            rotaFonte = "loja"; rotaErro = "";
            rotaAceita = prefs.getBoolean("rota_aceita_" + rotaChave(), false)
                || corrida != null;
            return;
        }
        JSONArray embutida = paradasDe(corrida);
        if (embutida == null) embutida = paradasDe(oferta);
        if (embutida != null) {
            rotaParadas = ordenarParadas(embutida); rotaFonte = "loja"; rotaErro = "";
            rotaAceita = prefs.getBoolean("rota_aceita_" + rotaChave(), false);
            return;
        }
        rotaCarregando = true;
        JSONObject b = corrida != null ? idBody(corridaId(corrida)) : new JSONObject();
        putLocation(b);
        call("rota_sugerida", b, false, r -> {
            rotaCarregando = false;
            JSONArray a = r.ok() ? paradasDe(Api.data(r.json)) : null;
            if (a != null) {
                JSONObject d = Api.data(r.json);
                JSONObject rota = Api.obj(d, "rota", "rota_sugerida", "sugestao");
                rotaId = rota != null ? Api.first(rota, "id", "rota_id") : Api.first(d, "rota_id", "id");
                rotaParadas = ordenarParadas(a); rotaFonte = "loja"; rotaErro = "";
                rotaAceita = (rota != null && rota.optBoolean("aceita", false))
                    || d.optBoolean("aceita", false)
                    || prefs.getBoolean("rota_aceita_" + rotaChave(), false);
            } else {
                // 404/sem rota no servidor: sugestão local da corrida ativa
                rotaParadas = rotaLocal(); rotaFonte = "aparelho";
                rotaErro = rotaParadas.length() == 0
                    ? "Nenhuma rota sugerida agora. Aceite uma corrida ou peça a rota p/ a loja." : "";
                rotaAceita = prefs.getBoolean("rota_aceita_" + rotaChave(), false);
            }
            if (screen.equals(S_ROTA)) rerender();
        });
    }
    JSONArray rotaLocal() {
        JSONArray a = new JSONArray();
        if (corrida == null) return a;
        try {
            String st = statusOf(corrida);
            boolean coletada = st.equals("COLETADA") || st.equals("EM_ROTA") || st.equals("NO_DESTINO");
            JSONObject coleta = new JSONObject();
            coleta.put("ordem", 1); coleta.put("tipo", "coleta");
            coleta.put("nome", lojaNome(corrida)); coleta.put("endereco", lojaEndereco(corrida));
            coleta.put("bairro", bairroDe(corrida, true));
            coleta.put("numero", Api.first(corrida, "numero", "pedido_numero", "id"));
            coleta.put("entrega_id", corridaId(corrida));
            if (coletada) coleta.put("status", "COLETADA");
            a.put(coleta);
            JSONObject entrega = new JSONObject();
            entrega.put("ordem", 2); entrega.put("tipo", "entrega");
            entrega.put("nome", clienteNome(corrida));
            entrega.put("endereco", clienteEndereco(corrida).replace("\n", " · "));
            entrega.put("bairro", bairroDe(corrida, false));
            entrega.put("numero", Api.first(corrida, "numero", "pedido_numero", "id"));
            entrega.put("entrega_id", corridaId(corrida));
            a.put(entrega);
        } catch (Exception ignored) {}
        return a;
    }
    String rotaChave() {
        if (!rotaId.isEmpty()) return rotaId;
        StringBuilder sb = new StringBuilder();
        if (rotaParadas != null) for (int i = 0; i < rotaParadas.length(); i++) {
            JSONObject p = rotaParadas.optJSONObject(i);
            if (p != null) sb.append(Api.first(p, "entrega_id", "id", "numero")).append("-");
        }
        return sb.length() == 0 ? "sem-rota" : sb.toString();
    }
    void aceitarRota() {
        JSONObject b = new JSONObject();
        try {
            if (!rotaId.isEmpty()) b.put("rota_id", rotaId);
            JSONArray ids = new JSONArray();
            for (int i = 0; i < rotaParadas.length(); i++) {
                JSONObject p = rotaParadas.optJSONObject(i);
                if (p != null) ids.put(Api.first(p, "entrega_id", "id", "numero"));
            }
            b.put("paradas", ids); b.put("acao", "aceitar");
            b.put("event_id", UUID.randomUUID().toString()); b.put("occurred_at", nowIso());
        } catch (Exception ignored) {}
        putLocation(b);
        prefs.edit().putBoolean("rota_aceita_" + rotaChave(), true).apply();
        rotaAceita = true; rerender();
        call("rota_aceitar", b, true, r -> {
            if (r.ok()) {
                JSONObject d = Api.data(r.json);
                JSONArray paradasSrv = paradasDe(d);
                if (paradasSrv != null && paradasSrv.length() > 0) {
                    rotaParadas = ordenarParadas(paradasSrv);
                    guardarFila(rotaParadas,
                        Api.first(d, "entrega_atual_id"));
                }
                toast("Rota aceita. Todas as paradas estão no mapa.");
                if (screen.equals(S_ROTA)) rerender();
            } else if (r.code == 0) {
                store.enqueue("rota_aceitar", b); updateOfflineBar();
                toast("Rota aceita no aparelho. Será enviada quando a internet voltar.");
            } else {
                erroTela = r.message(); toast(r.message()); rerender();
            }
        });
    }

    // ================= Finalizar em poucos toques =================
    /** Assinatura na finalização (config da loja). Sem config =
     *  ligada, como sempre foi. Desligada: campo some. */
    boolean assinaturaAtiva() {
        JSONObject[] fontes = {corrida, config};
        for (JSONObject f : fontes) {
            if (f == null) continue;
            for (String k : new String[]{"assinatura_ativa",
                    "permitir_assinatura", "assinatura"}) {
                if (f.has(k) && !f.isNull(k)) {
                    Object v = f.opt(k);
                    if (v instanceof Boolean) return (Boolean) v;
                    String t = String.valueOf(v).trim().toLowerCase(Locale.ROOT);
                    if (t.equals("0") || t.equals("false") || t.equals("nao")
                            || t.equals("não")) return false;
                    if (t.equals("1") || t.equals("true") || t.equals("sim"))
                        return true;
                }
            }
        }
        return true;
    }
    boolean exige(String campo, String... palavras) {
        JSONObject[] fontes = {corrida, config};
        for (JSONObject f : fontes) {
            if (f == null) continue;
            if (f.optBoolean("exige_" + campo, false) || f.optBoolean("exigir_" + campo, false)
                    || f.optBoolean(campo + "_obrigatorio", false)
                    || f.optBoolean(campo + "_obrigatoria", false)) return true;
            JSONObject comp = Api.obj(f, "comprovacao", "exigencias", "requisitos");
            if (comp != null && (comp.optBoolean(campo, false)
                    || comp.optBoolean("exige_" + campo, false))) return true;
            String tipo = Api.first(f, "comprovacao_tipo", "comprovacao_exigida", "exigir_comprovacao")
                .toLowerCase(Locale.ROOT);
            for (String palavra : palavras) if (tipo.contains(palavra)) return true;
        }
        return false;
    }
    void telaFinalizar() {
        if (corrida == null) { cabecalho("🏁", "Finalizar entrega", "", "#16A34A"); emptyState("Nenhuma corrida ativa."); btnOutline("Voltar", v -> render(S_INICIO)); return; }
        cabecalho("🏁", "Finalizar entrega", "Pedido nº " + Api.first(corrida, "numero", "pedido_numero", "id") + " · " + clienteNome(corrida), "#16A34A");
        etapasCorrida(2);
        botoesContatoCliente(corrida);
        String forma = formaPagamento(corrida);
        if (payForma.isEmpty()) payForma = jaPago(corrida) ? "ja_pago" : forma;
        autoSelecionarOpcao();

        // 1) cobrança (só o necessário da forma combinada)
        if (jaPago(corrida)) {
            LinearLayout c = card();
            cardTxt(c, "✅ NÃO COBRAR — já pago", 26, true, verde());
            cardTxt(c, "Só comprove a entrega abaixo e conclua.", 17, false, textColor());
            payForma = "ja_pago";
        } else {
            LinearLayout c = card();
            cardTxt(c, "Cobrar do cliente", 16, true, muted());
            cardTxt(c, totalCobrarVisivel(corrida), 36, true, textColor());
            cardTxt(c, "Forma combinada: " + formaLabel(forma), 17, true, textColor());
            String[][] formas = {{"dinheiro", "💵 Dinheiro"}, {"pix", "📱 Pix"}, {"cartao", "💳 Cartão"}};
            LinearLayout row = new LinearLayout(this); row.setOrientation(LinearLayout.HORIZONTAL);
            LinearLayout.LayoutParams rlp = new LinearLayout.LayoutParams(-1, -2);
            rlp.topMargin = dp(8); row.setLayoutParams(rlp); content.addView(row);
            for (String[] f : formas) {
                final String id = f[0];
                boolean sel = payOpcaoId.isEmpty()
                    && (payForma.contains(id) || (id.equals("cartao") && payForma.contains("cart")));
                Button bt = new Button(this);
                bt.setTextSize(16);
                estilizarBotao(bt, (sel ? "● " : "○ ") + f[1], sel);
                bt.setMinHeight(dp(56));
                LinearLayout.LayoutParams blp = new LinearLayout.LayoutParams(0, dp(56), 1);
                blp.rightMargin = dp(6); bt.setLayoutParams(blp);
                bt.setOnClickListener(v -> selecionarForma(id));
                row.addView(bt);
            }
            botoesOpcoesExtras();
            JSONObject p = Api.obj(corrida, "pagamento", "cobranca");
            JSONObject base = p != null ? p : corrida;
            if (payForma.contains("dinheiro") && payOpcaoId.isEmpty()) {
                long total = Api.centavos(corrida, "total_centavos", "total", "valor_total", "total_cobrar");
                long para = Api.centavos(base, "troco_para_centavos", "troco_para");
                if (payTrocoPara.isEmpty() && para != Long.MIN_VALUE)
                    payTrocoPara = String.format(Locale.forLanguageTag("pt-BR"), "%.2f", para / 100.0);
                label("Valor recebido (R$)");
                EditText recebido = input("Ex.: 50,00", payTrocoPara,
                    InputType.TYPE_CLASS_NUMBER | InputType.TYPE_NUMBER_FLAG_DECIMAL);
                recebido.setTextSize(24); recebido.setGravity(Gravity.CENTER);
                recebido.addTextChangedListener(new android.text.TextWatcher() {
                    public void beforeTextChanged(CharSequence s, int a, int b, int c2) {}
                    public void onTextChanged(CharSequence s, int a, int b, int c2) { payTrocoPara = s.toString(); }
                    public void afterTextChanged(android.text.Editable s) {}
                });
                // atalhos de 1 toque: exato / troco p/ / notas comuns
                LinearLayout chips = new LinearLayout(this); chips.setOrientation(LinearLayout.HORIZONTAL);
                content.addView(chips);
                java.util.List<long[]> atalhos = new ArrayList<>();
                if (total != Long.MIN_VALUE) atalhos.add(new long[]{total});
                if (para != Long.MIN_VALUE && para != total) atalhos.add(new long[]{para});
                atalhos.add(new long[]{5000}); atalhos.add(new long[]{10000});
                for (long[] at : atalhos) {
                    final long valor = at[0];
                    Button chip = new Button(this);
                    chip.setTextSize(15);
                    estilizarBotao(chip, "💵 " + Api.brlVisivel(valor), false);
                    chip.setMinHeight(dp(48));
                    LinearLayout.LayoutParams clp = new LinearLayout.LayoutParams(0, dp(48), 1);
                    clp.rightMargin = dp(6); clp.bottomMargin = dp(8); chip.setLayoutParams(clp);
                    chip.setOnClickListener(v -> {
                        payTrocoPara = String.format(Locale.forLanguageTag("pt-BR"), "%.2f", valor / 100.0);
                        rerender();
                    });
                    chips.addView(chip);
                }
                long rec = parseReais(payTrocoPara);
                if (rec != Long.MIN_VALUE && total != Long.MIN_VALUE) {
                    if (rec >= total) body("💵 Devolva " + Api.brlVisivel(rec - total) + " de troco.");
                    else txt("Faltam " + Api.brlVisivel(total - rec) + " p/ fechar o total.", 17, true, vermelho());
                }
            } else if (payForma.contains("pix")
                    || (opcaoSelecionada() != null && opcaoSelecionada().ehExtra())) {
                Pagamentos.Opcao op = opcaoSelecionada();
                if (op == null) {
                    op = new Pagamentos.Opcao();
                    op.id = "pix"; op.tipo = "pix"; op.nome = "Pix";
                }
                renderOpcaoPagamento(op, true);
            } else if (payForma.contains("cart")) {
                String mq = maquininhaCodigo(), mqEmp = maquininhaEmpresa();
                if (!mq.isEmpty() || !mqEmp.isEmpty())
                    body("💳 Sua maquininha: " + (mq.isEmpty() ? "" : "código " + mq)
                        + (mqEmp.isEmpty() ? "" : " · " + mqEmp));
                rowBtns(("debito".equals(payCartaoTipo) ? "● " : "○ ") + "Débito", v -> { payCartaoTipo = "debito"; rerender(); },
                        ("credito".equals(payCartaoTipo) ? "● " : "○ ") + "Crédito", v -> { payCartaoTipo = "credito"; rerender(); });
                label("Código da transação (da maquininha)");
                EditText codigo = inputText("Ex.: 123456", payCartaoCodigo);
                codigo.setTextSize(22); codigo.setGravity(Gravity.CENTER);
                codigo.addTextChangedListener(new android.text.TextWatcher() {
                    public void beforeTextChanged(CharSequence s, int a, int b, int c2) {}
                    public void onTextChanged(CharSequence s, int a, int b, int c2) { payCartaoCodigo = s.toString().trim(); }
                    public void afterTextChanged(android.text.Editable s) {}
                });
                body("Passe o cartão, espere aprovar e anote o código. Nunca anote número do cartão/CVV.");
            } else {
                body("Toque acima em como o cliente pagou.");
            }
        }

        // 2) comprovação: só o exigido; sem exigência, um destes basta
        boolean exCodigo = exige("codigo", "codigo", "código");
        boolean exFoto = exige("foto", "foto");
        boolean assAtiva = assinaturaAtiva();
        if (!assAtiva) { proofAssinaturaB64 = ""; mostrarAssinatura = false; }
        boolean exAssinatura = assAtiva && exige("assinatura", "assinatura");
        boolean algumExigido = exCodigo || exFoto || exAssinatura;
        secao("✅", "Comprovação da entrega");
        sub(algumExigido ? "Basta um dos itens marcados abaixo."
                         : assAtiva
                           ? "Código do cliente OU foto OU assinatura — um destes basta."
                           : "Código do cliente OU foto — um destes basta.");
        if (exCodigo || !algumExigido) {
            label((exCodigo ? "★ " : "") + "Código de 4 dígitos do cliente");
            EditText codigo = input("4 dígitos", proofCodigo, InputType.TYPE_CLASS_NUMBER);
            codigo.setTextSize(32); codigo.setGravity(Gravity.CENTER);
            codigo.addTextChangedListener(new android.text.TextWatcher() {
                public void beforeTextChanged(CharSequence s, int a, int b, int c2) {}
                public void onTextChanged(CharSequence s, int a, int b, int c2) { proofCodigo = s.toString().trim(); }
                public void afterTextChanged(android.text.Editable s) {}
            });
        }
        if (exFoto || !algumExigido)
            btnOutline(proofFotoB64.isEmpty() ? (exFoto ? "★ 📷 Tirar foto da entrega" : "📷 Foto da entrega (se não tiver código)")
                                              : "✓ Foto anexada — trocar",
                v -> pickPhoto("comprovacao"));
        if (assAtiva && (exAssinatura || mostrarAssinatura)) {
            label((exAssinatura ? "★ " : "") + "Assinatura do cliente (desenhe com o dedo)");
            assinaturaView = new SignatureView(this);
            LinearLayout.LayoutParams lp = new LinearLayout.LayoutParams(-1, dp(160));
            lp.bottomMargin = dp(8); assinaturaView.setLayoutParams(lp);
            content.addView(assinaturaView);
            btnOutline("Limpar assinatura", v -> { if (assinaturaView != null) assinaturaView.clear(); });
        } else if (assAtiva && !algumExigido) {
            btnOutline("✍ Assinatura do cliente (se não tiver código)",
                v -> { mostrarAssinatura = true; rerender(); });
        }
        // erro daqui pode citar o total a cobrar do cliente: visível (exceção)
        if (!erroTela.isEmpty()) txt(erroTela, 18, true, vermelho());
        btnGrande(carregando ? "Concluindo…" : "🏁  ENTREGUEI — concluir", verdeBtn(), v -> confirmarConclusao());
        btnOutline("↩ Não consegui / cliente recusou — devolver", v -> naoConsegui());
        btnOutline("Voltar", v -> render(S_ENTREGA));
    }
    void confirmarConclusao() {
        if (corrida == null || carregando) return;
        if (assinaturaView != null && assinaturaView.hasDrawing())
            proofAssinaturaB64 = assinaturaView.toBase64();
        // validações claras, sem sair da tela
        if (!jaPago(corrida)) {
            if (payForma.isEmpty()) { erroTela = "Toque em como o cliente pagou (dinheiro, Pix ou cartão)."; rerender(); return; }
            if (payForma.contains("dinheiro")) {
                long rec = parseReais(payTrocoPara);
                long total = Api.centavos(corrida, "total_centavos", "total", "valor_total", "total_cobrar");
                if (rec == Long.MIN_VALUE) { erroTela = "Informe o valor recebido em dinheiro (ou toque num atalho)."; rerender(); return; }
                if (total != Long.MIN_VALUE && rec < total) {
                    erroTela = "Valor recebido menor que o total (" + totalCobrarVisivel(corrida) + "). Confira com o cliente.";
                    rerender(); return;
                }
            }
            Pagamentos.Opcao opSel = opcaoSelecionada();
            boolean precisaConfirmar = payForma.contains("pix")
                || (opSel != null && opSel.ehExtra());
            if (precisaConfirmar && !pixConfirmado && !(opSel != null && opSel.pago())) {
                erroTela = "Confirme o recebimento tocando em “Cliente pagou — conferi o recebimento”.";
                rerender(); return;
            }
        }
        boolean exCodigo = exige("codigo", "codigo", "código");
        boolean exFoto = exige("foto", "foto");
        boolean assAtiva = assinaturaAtiva();
        if (!assAtiva) proofAssinaturaB64 = "";
        boolean exAssinatura = assAtiva && exige("assinatura", "assinatura");
        // Basta UM dos exigidos (mesma regra do Painel): exigir
        // todos travava a conclusão de quem tinha só um.
        boolean temProva = proofCodigo.length() == 4
            || !proofFotoB64.isEmpty()
            || (assAtiva && !proofAssinaturaB64.isEmpty());
        if (!temProva) {
            erroTela = assAtiva
                ? "Informe um destes: código do cliente, foto ou assinatura."
                : "Informe o código do cliente ou anexe a foto.";
            rerender(); return;
        }
        erroTela = "";
        String resumoTxt = "Pedido " + Api.first(corrida, "numero", "pedido_numero", "id")
            + " p/ " + clienteNome(corrida) + "\n"
            + (jaPago(corrida) ? "Pagamento: já pago — nada cobrado."
               : "Cobrado: " + totalCobrarVisivel(corrida) + " ("
                   + (opcaoSelecionada() != null && opcaoSelecionada().ehExtra()
                       ? opcaoSelecionada().nome : formaLabel(payForma)) + ")"
                 + (payForma.contains("dinheiro") && parseReais(payTrocoPara) != Long.MIN_VALUE
                     ? "\nRecebido: " + Api.brlVisivel(parseReais(payTrocoPara)) : "")
                 + (payForma.contains("cart") && payCartaoCodigo.isEmpty()
                     ? "\nSem código da maquininha anotado." : ""))
            + "\nComprovação: " + (!proofCodigo.isEmpty() ? "código do cliente"
               : !proofFotoB64.isEmpty() ? "foto" : "assinatura");
        mostrarDialogo(new AlertDialog.Builder(this).setTitle("Concluir esta entrega?")
            .setMessage(resumoTxt)
            .setPositiveButton("✓ Sim, concluir", (d, w) -> concluir())
            .setNegativeButton("Voltar", null));
    }

    // ================= T14 Histórico / T15 Ganhos =================
    void telaHistorico() {
        cabecalho("🧾", "Histórico de corridas", "Suas entregas anteriores, com situação e ganho.", "#EA580C");
        renderDisponiveis(false);
        label("Filtrar por situação");
        String filtro = prefs.getString("hist_filtro", "");
        String[] filtros = {"", "ENTREGUE", "CANCELADA", "DEVOLVIDA"};
        String[] rotulos = {"Todas", "Entregues", "Canceladas", "Devolvidas"};
        LinearLayout row = new LinearLayout(this); row.setOrientation(LinearLayout.HORIZONTAL);
        content.addView(row);
        for (int i = 0; i < filtros.length; i++) {
            final String f = filtros[i];
            Button b = new Button(this); b.setTextSize(14);
            estilizarBotao(b, rotulos[i], f.equals(filtro));
            b.setMinHeight(dp(48));
            LinearLayout.LayoutParams lp = new LinearLayout.LayoutParams(0, dp(48), 1);
            lp.rightMargin = dp(6); lp.bottomMargin = dp(12); b.setLayoutParams(lp);
            b.setOnClickListener(v -> { prefs.edit().putString("hist_filtro", f).apply(); historico = null; rerender(); });
            row.addView(b);
        }
        label("Data (AAAA-MM-DD, vazio = todas)");
        EditText data = inputText("Ex.: 2026-12-12", prefs.getString("hist_data", ""));
        btnOutline("Buscar", v -> {
            prefs.edit().putString("hist_data", data.getText().toString().trim()).apply();
            historico = null; rerender();
        });
        if (historico == null) {
            if (carregando) { loadingState("Carregando histórico…"); return; }
            carregando = true;
            JSONObject b = new JSONObject();
            try {
                if (!filtro.isEmpty()) b.put("status", filtro);
                String d = prefs.getString("hist_data", "");
                if (!d.isEmpty()) { b.put("data", d); b.put("de", d); b.put("ate", d); }
            } catch (Exception ignored) {}
            call("historico", b, false, r -> {
                carregando = false;
                if (r.ok()) {
                    historico = Api.arr(Api.data(r.json), "corridas", "entregas", "historico", "items", "lista");
                    if (historico == null) historico = new JSONArray();
                    erroTela = "";
                } else { historico = new JSONArray(); erroTela = r.message(); }
                if (screen.equals(S_HISTORICO)) rerender();
            });
            loadingState("Carregando histórico…"); return;
        }
        if (!erroTela.isEmpty()) { errorState(erroTela, () -> { historico = null; erroTela = ""; rerender(); }); return; }
        if (historico.length() == 0) { emptyState("Nenhuma corrida neste filtro ainda."); return; }
        for (int i = 0; i < historico.length(); i++) {
            JSONObject c = historico.optJSONObject(i);
            if (c == null) continue;
            LinearLayout card = card();
            boolean entregue = statusOf(c).contains("ENTREG");
            linhaInfo(card, entregue ? "✅" : "🛵",
                "Pedido " + Api.first(c, "numero", "pedido_numero", "id") + " · " + statusOf(c),
                lojaNome(c) + " → " + (bairroDe(c, false).isEmpty() ? clienteNome(c) : bairroDe(c, false)),
                entregue ? "#16A34A" : "#EA580C");
            String quando = Api.first(c, "concluida_em", "created_at", "data", "aceita_em");
            if (!quando.isEmpty()) cardTxt(card, "🕐 " + quando.replace("T", " "), 15, false, muted());
            cardTxt(card, "💰 Ganho: " + ganho(c) + (distancia(c).isEmpty() ? "" : "  ·  🛣️ " + distancia(c)), 17, true, verde());
            final JSONObject detalhe = c;
            card.setOnClickListener(v -> info("Corrida " + Api.first(detalhe, "numero", "id"),
                "Situação: " + statusOf(detalhe)
                + "\nLoja: " + lojaNome(detalhe) + "\nCliente: " + clienteNome(detalhe)
                + "\nGanho: " + ganho(detalhe)
                + "\nCobrado: " + totalCobrar(detalhe) + " (" + formaLabel(formaPagamento(detalhe)) + ")"
                + (distancia(detalhe).isEmpty() ? "" : "\nDistância: " + distancia(detalhe))));
        }
    }
    void telaGanhos() {
        cabecalho("💰", "Meus ganhos", "Hoje, a receber, em mãos e repasses da loja.", "#16A34A");
        botaoOlhinho();
        if (valores == null) {
            if (!carregando && erroTela.isEmpty()) carregarValores();
            if (!erroTela.isEmpty()) errorState(erroTela, () -> { erroTela = ""; rerender(); });
            else loadingState("Carregando ganhos…");
            return;
        }
        if (!erroTela.isEmpty()) txt(erroTxt(), 16, true, vermelho());
        LinearLayout c = new LinearLayout(this); c.setOrientation(LinearLayout.VERTICAL);
        GradientDrawable gg = new GradientDrawable(GradientDrawable.Orientation.TL_BR,
            new int[]{Color.parseColor("#14532D"), Color.parseColor("#166534"),
                Color.parseColor("#0F766E")});
        gg.setCornerRadius(dp(22)); c.setBackground(gg); c.setElevation(dp(3));
        c.setPadding(dp(20), dp(18), dp(20), dp(18));
        LinearLayout.LayoutParams clp2 = new LinearLayout.LayoutParams(-1, -2);
        clp2.bottomMargin = dp(16); c.setLayoutParams(clp2); content.addView(c);
        tvEm(c, "💰  GANHOS DE HOJE", 14, true, Color.parseColor("#BBF7D0"));
        tvEm(c, Api.money(valores, "hoje_centavos", "hoje", "ganhos_hoje"), 38, true, Color.WHITE);
        tvEm(c, "Semana " + Api.money(valores, "semana_centavos", "semana", "ganhos_semana")
            + "   ·   Mês " + Api.money(valores, "mes_centavos", "mes", "ganhos_mes"),
            16, false, Color.parseColor("#D1FAE5"));
        LinearLayout s = card();
        linhaInfo(s, "💵", "Dinheiro em mãos", Api.money(valores, "dinheiro_em_maos_centavos", "dinheiro_em_maos", "em_maos"), "#D97706");
        linhaInfo(s, "🏦", "Saldo na loja", Api.money(valores, "saldo_centavos", "saldo"), "#2563EB");
        String limite = Api.money(valores, "limite_em_maos_centavos", "limite_em_maos", "limite_dinheiro");
        if (!limite.equals("—")) cardTxt(s, "Limite de dinheiro em mãos: " + limite, 16, false, muted());
        cardTxt(s, "Acerte o dinheiro em mãos com a loja. Repasse por Pix é registrado pelo Painel.", 15, false, muted());
        renderChavePropria(false);
        bannerVale();
        secao("💸", "Vale (adiantamento)");
        if (valesLista != null && valesLista.length() > 0) {
            for (int i = 0; i < Math.min(valesLista.length(), 10); i++) {
                JSONObject item = valesLista.optJSONObject(i);
                if (item == null) continue;
                JSONObject dentro = Api.obj(item, "vale");
                final JSONObject vItem = dentro != null ? dentro : item;
                LinearLayout vc = card();
                cardTxt(vc, "💸 " + Api.brl(valeValorCent(vItem)) + " · "
                    + (valePago(vItem) ? "pago — ver comprovante"
                       : valePrecisaAceite(vItem) ? "aguardando seu aceite"
                       : valeStatus(vItem).isEmpty() ? "em andamento" : valeStatus(vItem)),
                    17, true, valePago(vItem) ? verde()
                        : valePrecisaAceite(vItem) ? amarelo() : textColor());
                String q = Api.first(vItem, "pago_em", "gerado_em", "created_at");
                if (!q.isEmpty()) cardTxt(vc, q.replace("T", " "), 14, false, muted());
                vc.setOnClickListener(x -> { valeAtual = vItem; render(S_VALE); });
            }
        } else if (valeAtual != null) {
            btnOutline("💸 Ver meu vale (" + Api.brl(valeValorCent(valeAtual)) + ")",
                x -> render(S_VALE));
        }
        if (valeAtivo()) btnOutline("Pedir vale pelas mensagens", x -> render(S_VALE_PEDIR));
        JSONArray extrato = Api.arr(valores, "extrato", "lancamentos", "movimentacoes");
        if (extrato != null && extrato.length() > 0) {
            secao("🧾", "Extrato");
            for (int i = 0; i < Math.min(extrato.length(), 50); i++) {
                JSONObject l = extrato.optJSONObject(i);
                if (l == null) continue;
                LinearLayout lc = card();
                cardTxt(lc, Api.first(l, "descricao", "tipo", "titulo"), 17, true, textColor());
                String q = Api.first(l, "created_at", "data", "quando");
                if (!q.isEmpty()) cardTxt(lc, q.replace("T", " "), 14, false, muted());
                cardTxt(lc, Api.money(l, "valor_centavos", "valor"), 18, true, textColor());
            }
        }
        JSONArray repasses = Api.arr(valores, "repasses", "pagamentos", "payouts");
        if (repasses != null && repasses.length() > 0) {
            secao("🏦", "Repasses recebidos");
            for (int i = 0; i < repasses.length(); i++) {
                JSONObject l = repasses.optJSONObject(i);
                if (l == null) continue;
                LinearLayout lc = card();
                String sitRep = Api.first(l, "situacao", "status");
                cardTxt(lc, Api.money(l, "valor_centavos", "valor")
                    + (sitRep.isEmpty() ? "" : " · " + sitRep), 17, true, textColor());
                String formaRep = Api.first(l, "provedor_nome", "forma_pagamento", "forma", "metodo");
                JSONObject pagRep = Api.obj(l, "pagamento", "provedor");
                if (formaRep.isEmpty() && pagRep != null)
                    formaRep = Api.first(pagRep, "nome", "provedor_nome", "tipo", "forma");
                if (!formaRep.isEmpty())
                    cardTxt(lc, "Via: " + formaRep, 15, false, muted());
                String q = Api.first(l, "created_at", "data", "pago_em");
                if (!q.isEmpty()) cardTxt(lc, q.replace("T", " "), 14, false, muted());
                final JSONObject repasse = l;
                String repId = Api.first(l, "id", "repasse_id", "pagamento_id");
                String sitNorm = sitRep.toLowerCase(Locale.ROOT);
                boolean podeConfirmar = !repId.isEmpty()
                    && (sitNorm.contains("pago") || sitNorm.contains("confirmacao")
                        || sitNorm.contains("enviado"));
                if (podeConfirmar && prefs.getBoolean("repasse_recebido_" + repId, false))
                    cardTxt(lc, "✓ Recebimento confirmado por você", 15, true, verde());
                else if (podeConfirmar)
                    btnOutline("Confirmar que recebi este repasse",
                        v -> confirmarRecebimentoRepasse(repasse));
            }
        }
        btnOutline("Atualizar", v -> { valores = null; erroTela = ""; rerender(); });
        spacer(8);
        secao("👛", "Meu dinheiro (pessoal)");
        menuItem("👛", "Abrir Meu bolso", "Particulares e custos da moto — só neste aparelho", "#9333EA", v -> render(S_PESSOAL));
    }

    // ================= T16 Chat =================
    String horaMsg(String q) {
        if (q == null || q.length() < 16) return q == null ? "" : q;
        String data = q.substring(0, 10), hora = q.substring(11, 16);
        String hoje = new java.text.SimpleDateFormat("yyyy-MM-dd", Locale.ROOT)
            .format(new java.util.Date());
        if (data.equals(hoje)) return "hoje " + hora;
        String[] pp = data.split("-");
        return pp.length == 3 ? pp[2] + "/" + pp[1] + " " + hora : q.replace("T", " ");
    }
    void telaChat() {
        cabecalho("💬", "Chat", corrida != null ? "Conversa da corrida atual e com a central." : "Conversa com a central da loja.", "#0891B2");
        // conversa aberta se atualiza sozinha (mensagem nova entra sem tocar)
        ui.postDelayed(() -> {
            if (screen.equals(S_CHAT) && loggedIn() && !chatAtualizando) {
                chatAtualizando = true;
                carregarMensagens();
                ui.postDelayed(() -> chatAtualizando = false, 3000);
            }
        }, 8000);
        bannerVale();
        if (valeAtivo()) btnPrimary("💸 Pedir vale à loja", v -> render(S_VALE_PEDIR));
        if (mensagens == null) {
            if (!carregando) carregarMensagens();
            if (!erroTela.isEmpty()) errorState(erroTela, () -> { erroTela = ""; carregarMensagens(); });
            else loadingState("Carregando mensagens…");
            return;
        }
        if (!erroTela.isEmpty() && mensagens.length() == 0) { errorState(erroTela, () -> { mensagens = null; erroTela = ""; rerender(); }); return; }
        if (mensagens.length() == 0) emptyState("Nenhuma mensagem ainda. Escreva abaixo.");
        for (int i = 0; i < mensagens.length(); i++) {
            JSONObject m = mensagens.optJSONObject(i);
            if (m == null) continue;
            String autor = Api.first(m, "autor", "remetente", "de", "origem").toLowerCase(Locale.ROOT);
            boolean minha = autor.contains("entregador") || autor.contains("motoboy") || autor.equals("eu") || m.optBoolean("minha", false);
            LinearLayout c = new LinearLayout(this); c.setOrientation(LinearLayout.VERTICAL);
            GradientDrawable bgd = new GradientDrawable();
            bgd.setColor(minha ? misturar(surface(), Color.parseColor("#16A34A"), dark() ? 0.5f : 0.18f) : surface());
            bgd.setCornerRadius(dp(18)); bgd.setStroke(dp(1), border());
            c.setBackground(bgd); c.setPadding(dp(16), dp(12), dp(16), dp(12));
            c.setElevation(dp(1));
            LinearLayout.LayoutParams mlp = new LinearLayout.LayoutParams(-1, -2);
            if (minha) mlp.leftMargin = dp(48); else mlp.rightMargin = dp(48);
            mlp.bottomMargin = dp(10); c.setLayoutParams(mlp); content.addView(c);
            String tipoMsg = Api.first(m, "tipo", "kind").toLowerCase(Locale.ROOT);
            if (tipoMsg.contains("vale")) {
                JSONObject vMsg = Api.obj(m, "vale", "vale_pendente");
                cardTxt(c, "💸 Vale", 14, true, amarelo());
                cardTxt(c, Api.mascararTexto(this,
                    Api.first(m, "texto", "mensagem", "conteudo")), 17, false, textColor());
                if (vMsg != null) {
                    final JSONObject vv = vMsg;
                    btnOutline("Ver vale", x -> { registrarVale(vv, false); render(S_VALE); });
                } else if (valeAtual != null) {
                    btnOutline("Ver meu vale", x -> render(S_VALE));
                }
                continue;
            }
            boolean naoLida = !minha && (m.isNull("lida_em")
                || m.optString("lida_em", "").isEmpty()
                || m.optString("lida_em", "").equals("null"));
            cardTxt(c, (minha ? "🛵 Você" : (autor.contains("cliente") ? "👤 Cliente" : "🏪 Central"))
                + (naoLida ? "  ● nova" : ""), 14, true,
                naoLida ? vermelhoBtn() : minha ? verde() : azul());
            cardTxt(c, Api.mascararTexto(this,
                Api.first(m, "texto", "mensagem", "conteudo")), 17, false, textColor());
            String q = Api.first(m, "created_at", "data", "quando", "criado_em");
            String lida = m.optString("lida_em", "");
            String rodape = horaMsg(q)
                + (minha && !lida.isEmpty() && !lida.equals("null") ? " · ✓✓ lida" : "");
            if (!rodape.trim().isEmpty()) cardTxt(c, rodape, 13, false, muted());
        }
        label("Respostas rápidas");
        String[] rapidas = {"Cheguei na loja", "Estou a caminho", "Cheguei no endereço", "Cliente não atende"};
        LinearLayout grade = new LinearLayout(this); grade.setOrientation(LinearLayout.VERTICAL);
        content.addView(grade);
        for (int i = 0; i < rapidas.length; i += 2) {
            LinearLayout linha = new LinearLayout(this);
            linha.setOrientation(LinearLayout.HORIZONTAL);
            for (int j = i; j < Math.min(i + 2, rapidas.length); j++) {
                final String r = rapidas[j];
                Button b = new Button(this);
                b.setTextSize(15);
                estilizarBotao(b, "💬 " + r, false);
                LinearLayout.LayoutParams blp = new LinearLayout.LayoutParams(0, dp(52), 1);
                blp.setMargins(dp(4), dp(4), dp(4), dp(4)); b.setLayoutParams(blp);
                b.setOnClickListener(v -> enviarMensagem(r));
                linha.addView(b);
            }
            grade.addView(linha);
        }
        label("Sua mensagem");
        EditText texto = inputText("Escreva aqui…", chatRascunho);
        texto.addTextChangedListener(new android.text.TextWatcher() {
            public void beforeTextChanged(CharSequence a, int b, int c, int d) {}
            public void onTextChanged(CharSequence a, int b, int c, int d) {
                chatRascunho = a.toString();
            }
            public void afterTextChanged(android.text.Editable a) {}
        });
        btnPrimary("Enviar", v -> {
            String t = texto.getText().toString().trim();
            if (!t.isEmpty()) { chatRascunho = ""; enviarMensagem(t); }
        });
        btnOutline("Atualizar conversa", v -> { mensagens = null; rerender(); });
    }
    void carregarMensagens() {
        carregando = true;
        JSONObject b = corrida != null ? idBody(corridaId(corrida)) : new JSONObject();
        call("mensagens", b, false, r -> {
            carregando = false;
            if (r.ok()) {
                prefs.edit().putInt("chat_nao_lidas_atual", 0)
                    .putInt("chat_nao_lidas_vistas", 0).apply();
                Notificacoes.cancelar(this, Notificacoes.CH_MENSAGEM);
                mensagens = Api.arr(Api.data(r.json), "mensagens", "items", "lista", "chat");
                if (mensagens == null) mensagens = new JSONArray();
                extrairVale(Api.data(r.json), false);
                for (int i = 0; i < mensagens.length(); i++) {
                    JSONObject m = mensagens.optJSONObject(i);
                    if (m != null && Api.first(m, "tipo", "kind").toLowerCase(Locale.ROOT).contains("vale")) {
                        JSONObject vMsg = Api.obj(m, "vale", "vale_pendente");
                        if (vMsg != null) registrarVale(vMsg, false);
                    }
                }
                erroTela = "";
            } else { mensagens = new JSONArray(); erroTela = r.message(); }
            if (screen.equals(S_CHAT)) rerender();
        });
    }
    void enviarMensagem(String texto) {
        JSONObject b = corrida != null ? idBody(corridaId(corrida)) : new JSONObject();
        try { b.put("texto", texto); b.put("mensagem", texto); b.put("event_id", UUID.randomUUID().toString()); }
        catch (Exception ignored) {}
        call("mensagens", b, true, r -> {
            if (r.ok()) { mensagens = null; if (screen.equals(S_CHAT)) rerender(); }
            else if (r.code == 0) { store.enqueue("mensagens", b); toast("Sem conexão: mensagem será enviada depois."); updateOfflineBar(); }
            else toast(r.message());
        });
    }

    // ================= T17 Ocorrência e ajuda =================
    void telaOcorrencia() {
        cabecalho("🆘", "Ocorrência e ajuda", "Avise a central sobre problemas na corrida.", "#DC2626");
        String[] tipos = {"Cliente ausente", "Endereço errado", "Acidente", "Moto quebrada", "Pedido com problema", "Outro"};
        final String[] escolhido = {prefs.getString("oc_tipo", tipos[0])};
        for (String t : tipos) {
            Button b = btnOutline((t.equals(escolhido[0]) ? "● " : "○ ") + t, v -> {
                prefs.edit().putString("oc_tipo", t).apply(); rerender();
            });
            if (t.equals(escolhido[0])) marcarSelecionado(b, "● " + t);
        }
        label("Conte o que aconteceu");
        EditText texto = inputText("Descreva em poucas palavras", "");
        btnOutline(ocorrenciaFotoB64.isEmpty() ? "📷 Anexar foto" : "✓ Foto anexada — trocar", v -> pickPhoto("ocorrencia"));
        if (!erroTela.isEmpty()) txt(erroTxt(), 17, true, vermelho());
        btnPrimary(carregando ? "Enviando…" : "Enviar ocorrência", v -> {
            carregando = true; rerender();
            JSONObject b = corrida != null ? idBody(corridaId(corrida)) : new JSONObject();
            try {
                b.put("tipo", escolhido[0]); b.put("texto", texto.getText().toString().trim());
                b.put("descricao", texto.getText().toString().trim());
                b.put("event_id", UUID.randomUUID().toString()); b.put("occurred_at", nowIso());
                if (!ocorrenciaFotoB64.isEmpty()) b.put("foto_base64", ocorrenciaFotoB64);
            } catch (Exception ignored) {}
            putLocation(b);
            call("ocorrencia", b, true, r -> {
                carregando = false;
                if (r.ok()) { ocorrenciaFotoB64 = ""; aviso = "Ocorrência enviada. A central foi avisada."; render(corrida != null ? stageScreen() : S_INICIO); }
                else if (r.code == 0) { store.enqueue("ocorrencia", b); aviso = "Sem conexão: ocorrência registrada e será enviada depois."; render(corrida != null ? stageScreen() : S_INICIO); }
                else { erroTela = r.message(); rerender(); }
            });
        });
        spacer(8);
        LinearLayout e = card();
        cardTxt(e, "🚨 Emergência", 20, true, vermelho());
        cardTxt(e, "Em acidente ou perigo, ligue primeiro. Depois avise a central.", 16, false, textColor());
        btn("Ligar 190 — Polícia", vermelhoBtn(), v -> ligar("190"));
        btn("Ligar 192 — SAMU", vermelhoBtn(), v -> ligar("192"));
        btnOutline("Voltar", v -> render(corrida != null ? stageScreen() : S_INICIO));
    }

    /** Linha de interruptor de um tipo de notificação (Perfil → Notificações).
     *  Salva na hora, sem botão de salvar e sem recarregar a tela (não perde
     *  o que o entregador digitou no perfil acima). */
    Switch linhaNotificacao(String canal, String titulo, String descricao) {
        LinearLayout c = card();
        LinearLayout row = new LinearLayout(this);
        row.setOrientation(LinearLayout.HORIZONTAL);
        row.setGravity(Gravity.CENTER_VERTICAL);
        c.addView(row);
        LinearLayout textos = new LinearLayout(this);
        textos.setOrientation(LinearLayout.VERTICAL);
        row.addView(textos, new LinearLayout.LayoutParams(0, -2, 1));
        cardTxt(textos, titulo, 18, true, textColor());
        cardTxt(textos, descricao, 15, false, muted());
        Switch sw = new Switch(this);
        sw.setContentDescription(titulo);
        sw.setMinHeight(dp(56)); sw.setMinWidth(dp(56));
        ColorStateList tint = new ColorStateList(
            new int[][]{{android.R.attr.state_checked}, {}},
            new int[]{accent(), muted()});
        sw.setThumbTintList(tint); sw.setTrackTintList(tint);
        sw.setChecked(notifAtiva(canal));
        sw.setOnCheckedChangeListener((b, ligada) -> definirNotif(canal, ligada));
        row.addView(sw);
        row.setOnClickListener(v -> sw.setChecked(!sw.isChecked()));
        return sw;
    }

    // ---------- senha padrão + biometria (Pix, excluir conta) ----------
    // O Painel exige a senha da conta p/ trocar a chave Pix. Quem entrou
    // pelo código de acesso pode nem ter senha definida — o app NÃO trava
    // pedindo uma senha que não foi colocada:
    //  - senha padrão configurada (Perfil → Segurança, criptografada no
    //    aparelho): usa direto, sem pedir nada (nunca p/ abrir o app);
    //  - biometria ligada e disponível: digital/rosto substitui digitar;
    //  - sem nada configurado: pede uma vez, com opção de guardar como
    //    padrão — ou "Agora não", e o resto salva sem a parte do Pix.
    interface SenhaCb { void run(String senha); }
    void confirmarComSenha(String titulo, String motivo,
                           SenhaCb comSenha, Runnable semSenha) {
        String padrao = Seguranca.lerSenhaPadrao(this);
        if (!padrao.isEmpty()
                && Seguranca.biometriaLigada(this)
                && Seguranca.biometriaDisponivel(this)) {
            Seguranca.pedirBiometria(this, titulo,
                "Confirme com digital ou rosto — ou toque em Usar senha.",
                new Seguranca.Resultado() {
                    public void sucesso() { comSenha.run(padrao); }
                    public void falhou(String m) {
                        pedirSenhaManual(titulo, motivo, comSenha, semSenha);
                    }
                });
            return;
        }
        if (!padrao.isEmpty()) { comSenha.run(padrao); return; }
        pedirSenhaManual(titulo, motivo, comSenha, semSenha);
    }
    void pedirSenhaManual(String titulo, String motivo,
                          SenhaCb comSenha, Runnable semSenha) {
        LinearLayout caixa = new LinearLayout(this);
        caixa.setOrientation(LinearLayout.VERTICAL);
        caixa.setPadding(dp(20), dp(8), dp(20), 0);
        TextView msg = new TextView(this);
        msg.setText(motivo + "\n\nSe você entrou pelo código de acesso e não "
            + "tem senha, toque em “Agora não” — nada fica travado. "
            + "P/ criar uma senha, fale com a central.");
        msg.setTextSize(16); msg.setTextColor(textColor());
        caixa.addView(msg);
        EditText campo = new EditText(this);
        campo.setHint("Senha da sua conta");
        campo.setInputType(InputType.TYPE_CLASS_TEXT
            | InputType.TYPE_TEXT_VARIATION_PASSWORD);
        estilizarCampoDialog(campo);
        LinearLayout.LayoutParams clp = new LinearLayout.LayoutParams(-1, -2);
        clp.topMargin = dp(12); campo.setLayoutParams(clp);
        caixa.addView(campo);
        CheckBox guardar = new CheckBox(this);
        guardar.setText("Guardar como senha padrão neste aparelho "
            + "(criptografada; não pede p/ abrir o app)");
        guardar.setTextSize(15); guardar.setTextColor(textColor());
        guardar.setButtonTintList(ColorStateList.valueOf(accent()));
        guardar.setChecked(true);
        caixa.addView(guardar);
        mostrarDialogo(new AlertDialog.Builder(this)
            .setTitle(titulo)
            .setView(caixa)
            .setPositiveButton("Confirmar", (d, w) -> {
                String senha = campo.getText().toString();
                if (senha.isEmpty()) { semSenha.run(); return; }
                if (guardar.isChecked())
                    Seguranca.guardarSenhaPadrao(this, senha);
                comSenha.run(senha);
            })
            .setNegativeButton("Agora não", (d, w) -> semSenha.run()));
    }

    /** Seção recolhível do Perfil: cabeçalho colorido + corpo que abre/
     *  fecha sem redesenhar a tela (não perde o que foi digitado).
     *  Devolve o corpo; quem chama monta dentro dele trocando `content`. */
    LinearLayout secaoRecolhivel(String id, String emoji, String titulo,
                                 String subtitulo, String corHex,
                                 boolean abertaPadrao) {
        int cor = Color.parseColor(corHex);
        boolean aberta = prefs.getBoolean("perfil_secao_" + id, abertaPadrao);
        LinearLayout cab = new LinearLayout(this);
        cab.setOrientation(LinearLayout.HORIZONTAL);
        cab.setGravity(Gravity.CENTER_VERTICAL);
        cab.setPadding(dp(16), dp(13), dp(14), dp(13));
        cab.setBackground(degradeSuave(cor, 18));
        cab.setElevation(dp(1)); cab.setClickable(true);
        LinearLayout.LayoutParams lp = new LinearLayout.LayoutParams(-1, -2);
        lp.bottomMargin = dp(10); cab.setLayoutParams(lp); content.addView(cab);
        TextView ic = new TextView(this);
        ic.setText(emoji); ic.setTextSize(23); ic.setGravity(Gravity.CENTER);
        GradientDrawable cg = new GradientDrawable();
        cg.setShape(GradientDrawable.OVAL);
        cg.setColor(misturar(surface(), cor, dark() ? 0.45f : 0.20f));
        ic.setBackground(cg);
        LinearLayout.LayoutParams ilp = new LinearLayout.LayoutParams(dp(50), dp(50));
        ilp.rightMargin = dp(12); ic.setLayoutParams(ilp); cab.addView(ic);
        LinearLayout col = new LinearLayout(this);
        col.setOrientation(LinearLayout.VERTICAL);
        col.setLayoutParams(new LinearLayout.LayoutParams(0, -2, 1)); cab.addView(col);
        tvEm(col, titulo, 18, true, textColor());
        if (subtitulo != null && !subtitulo.isEmpty())
            tvEm(col, subtitulo, 14, false, muted());
        TextView seta = tvEm(cab, aberta ? "⌃" : "⌄", 26, true, muted());
        LinearLayout corpo = new LinearLayout(this);
        corpo.setOrientation(LinearLayout.VERTICAL);
        corpo.setPadding(dp(2), dp(2), dp(2), dp(6));
        corpo.setVisibility(aberta ? View.VISIBLE : View.GONE);
        LinearLayout.LayoutParams blp = new LinearLayout.LayoutParams(-1, -2);
        blp.bottomMargin = dp(12); corpo.setLayoutParams(blp);
        content.addView(corpo);
        cab.setOnClickListener(v -> {
            boolean mostrar = corpo.getVisibility() != View.VISIBLE;
            corpo.setVisibility(mostrar ? View.VISIBLE : View.GONE);
            seta.setText(mostrar ? "⌃" : "⌄");
            prefs.edit().putBoolean("perfil_secao_" + id, mostrar).apply();
        });
        return corpo;
    }
    /** Monta uma seção do Perfil: helpers que usam `content` passam a
     *  montar dentro do corpo recolhível. */
    interface MontadorSecao { void montar(); }
    void montarSecao(String id, String emoji, String titulo, String subtitulo,
                     String corHex, boolean abertaPadrao, MontadorSecao m) {
        LinearLayout corpo = secaoRecolhivel(id, emoji, titulo, subtitulo,
            corHex, abertaPadrao);
        LinearLayout antes = content;
        content = corpo;
        try { m.montar(); } finally { content = antes; }
    }

    // ================= T18 Perfil e configurações =================
    /** Salva perfil (+Pix). Pix mudou = Painel exige a senha da conta:
     *  usa senha padrão/biometria sem travar; sem confirmação, salva o
     *  resto SEM os campos do Pix e avisa — nunca perde o que digitou. */
    void salvarPerfilPix(EditText nome, EditText cel, EditText email,
                         EditText placa, EditText modelo, EditText titular,
                         EditText doc, EditText tipoChave, EditText chave,
                         EditText banco) {
        JSONObject base = body("nome", nome.getText().toString().trim(),
            "celular", cel.getText().toString().trim(),
            "email", email.getText().toString().trim(),
            "placa", placa.getText().toString().trim(),
            "modelo", modelo.getText().toString().trim(),
            "banco", banco.getText().toString().trim());
        String chaveNova = chave.getText().toString().trim();
        boolean pixMudou = !chaveNova.equals(Api.first(perfil, "pix_chave", "chave_pix"))
            || !tipoChave.getText().toString().trim()
                .equals(Api.first(perfil, "pix_tipo", "tipo_chave"))
            || !titular.getText().toString().trim()
                .equals(Api.first(perfil, "pix_titular", "titular"))
            || !doc.getText().toString().trim()
                .equals(Api.first(perfil, "pix_documento", "documento_pix"));
        if (!pixMudou) {
            enviarPerfil(base, false, "");
            return;
        }
        confirmarComSenha("Confirmar troca do Pix",
            "P/ trocar a chave Pix, o Painel pede a senha da sua conta.",
            senha -> {
                JSONObject b = new JSONObject();
                try {
                    java.util.Iterator<String> it = base.keys();
                    while (it.hasNext()) { String k = it.next(); b.put(k, base.opt(k)); }
                    b.put("pix_titular", titular.getText().toString().trim());
                    b.put("pix_documento", doc.getText().toString().trim());
                    b.put("pix_tipo", tipoChave.getText().toString().trim());
                    b.put("pix_chave", chaveNova);
                    b.put("chave_pix", chaveNova);
                    b.put("senha", senha);
                    b.put("senha_atual", senha);
                } catch (Exception ignored) {}
                enviarPerfil(b, true, "");
            },
            () -> enviarPerfil(base, false,
                "Perfil salvo. A chave Pix NÃO foi alterada porque falta "
                    + "confirmar a senha — configure em Perfil → Segurança "
                    + "e salve de novo."));
    }
    void enviarPerfil(JSONObject b, boolean comPix, String avisoSemPix) {
        carregando = true; rerender();
        call("perfil", b, true, r -> {
            carregando = false;
            if (r.ok()) {
                perfil = normalizarPerfil(r.json); savePerfil();
                erroTela = "";
                aviso = avisoSemPix.isEmpty()
                    ? (comPix ? "Perfil e Pix salvos." : "Perfil salvo.")
                    : avisoSemPix;
            } else if (comPix && r.code == 403
                    && r.message().toLowerCase(Locale.ROOT).contains("senha")) {
                // senha padrão errada/não existe: não trava nem perde o
                // resto — salva sem o Pix e aponta onde corrigir.
                JSONObject semPix = new JSONObject();
                try {
                    java.util.Iterator<String> it = b.keys();
                    while (it.hasNext()) {
                        String k = it.next();
                        if (!k.startsWith("pix_") && !k.equals("chave_pix")
                                && !k.equals("senha") && !k.equals("senha_atual"))
                            semPix.put(k, b.opt(k));
                    }
                } catch (Exception ignored) {}
                prefs.edit().putBoolean("perfil_secao_seguranca", true).apply();
                enviarPerfil(semPix, false,
                    "Perfil salvo, mas o Pix não mudou: a senha não confere. "
                        + "Confira a senha padrão em Perfil → Segurança "
                        + "(ou peça uma senha à central) e salve de novo.");
                return;
            } else erroTela = r.message();
            rerender();
        });
    }

    // ---------- Perfil: card da loja (logo + mapa fixo) ----------
    // Pedido do Edgar: foto do perfil = logo da loja, bem no centro;
    // fundo do card na cor dominante do logo (logo azul = fundo azul,
    // logo vermelho = fundo vermelho) com o mapa esmorecido da região
    // da loja por cima dessa cor. Imagem fixa: sem toque/zoom/arraste.
    // Sem logo = inicial do entregador e cor primária; sem coordenadas
    // ou offline = fundo de mapa desenhado, nunca vazio/quebrado.
    FrameLayout perfilHero; View perfilFundo; ImageView perfilLogoImg;
    TextView perfilInicial, perfilMapaCredito;
    int perfilCorCard = 0;
    Bitmap perfilLogoBmp = null, perfilMapaBmp = null;
    String perfilLogoChave = "", perfilMapaChave = "";
    final Map<String, Long> perfilTentativas = new HashMap<>();
    final Map<String, Boolean> perfilBuscando = new HashMap<>();

    String logoUrlLoja() {
        String u = Api.first(config, "empresa_logo_url", "logo_url", "empresa_logo");
        return u == null ? "" : u.trim();
    }
    /** Coordenadas da loja vindas da config; null = sem mapa real. */
    double[] coordsLoja() {
        if (config == null) return null;
        double lat = config.optDouble("loja_latitude", Double.NaN);
        double lon = config.optDouble("loja_longitude", Double.NaN);
        if (Double.isNaN(lat) || Double.isNaN(lon)
                || lat < -90 || lat > 90 || lon < -180 || lon > 180
                || (lat == 0 && lon == 0)) return null;
        return new double[]{lat, lon};
    }
    static String chaveCurta(String s) {
        try {
            byte[] h = java.security.MessageDigest.getInstance("SHA-256")
                .digest(s.getBytes("UTF-8"));
            StringBuilder sb = new StringBuilder();
            for (int i = 0; i < 8; i++) sb.append(String.format(Locale.US, "%02x", h[i]));
            return sb.toString();
        } catch (Exception e) { return String.valueOf(s.hashCode()); }
    }
    /** Cor dominante do logo: balde de matiz mais presente (saturado),
     *  média ponderada dele. Logo cinza/preto: média dos pixels não
     *  brancos. Nada aproveitável: 0 (quem chama usa a cor primária). */
    static int corDominanteLogo(Bitmap bmp) {
        if (bmp == null) return 0;
        try {
            Bitmap mini = Bitmap.createScaledBitmap(bmp, 64, 64, true);
            double[] peso = new double[12];
            double[] sr = new double[12], sg = new double[12], sb = new double[12];
            double pesoCinza = 0, gr = 0, gg = 0, gb = 0;
            float[] hsv = new float[3];
            for (int y = 0; y < 64; y++) for (int x = 0; x < 64; x++) {
                int px = mini.getPixel(x, y);
                if (Color.alpha(px) < 128) continue;
                Color.colorToHSV(px, hsv);
                if (hsv[1] >= 0.25f && hsv[2] >= 0.12f) {
                    int balde = Math.min(11, (int) (hsv[0] / 30f));
                    double w = hsv[1] * (0.35 + hsv[2]);
                    peso[balde] += w;
                    sr[balde] += Color.red(px) * w;
                    sg[balde] += Color.green(px) * w;
                    sb[balde] += Color.blue(px) * w;
                } else if (hsv[2] < 0.92f) {
                    pesoCinza += 1;
                    gr += Color.red(px); gg += Color.green(px); gb += Color.blue(px);
                }
            }
            if (mini != bmp) mini.recycle();
            int melhor = -1;
            for (int i = 0; i < 12; i++)
                if (peso[i] > 0 && (melhor < 0 || peso[i] > peso[melhor])) melhor = i;
            if (melhor >= 0 && peso[melhor] >= 20)
                return Color.rgb((int) Math.round(sr[melhor] / peso[melhor]),
                    (int) Math.round(sg[melhor] / peso[melhor]),
                    (int) Math.round(sb[melhor] / peso[melhor]));
            if (pesoCinza >= 200)
                return Color.rgb((int) Math.round(gr / pesoCinza),
                    (int) Math.round(gg / pesoCinza),
                    (int) Math.round(gb / pesoCinza));
        } catch (Exception ignored) {}
        return 0;
    }
    /** Cor do card: dominante do logo (ou primária), escurecida só o
     *  bastante p/ o texto branco ler por cima do mapa. */
    int corCardPerfil(int dominante) {
        int base = dominante != 0 ? dominante : brandRaw();
        return escurecerAte(base, Color.WHITE, 3.0);
    }
    void aplicarCorCard(int cor) {
        perfilCorCard = cor;
        if (perfilHero != null && perfilHero.getBackground() instanceof GradientDrawable)
            ((GradientDrawable) perfilHero.getBackground()).setColor(cor);
        if (perfilFundo != null) perfilFundo.invalidate();
    }
    byte[] baixarBytes(String url, int maxBytes) {
        java.net.HttpURLConnection con = null;
        try {
            con = (java.net.HttpURLConnection) new java.net.URL(url).openConnection();
            con.setConnectTimeout(8000); con.setReadTimeout(12000);
            con.setRequestProperty("User-Agent",
                "MasterEntregas/" + versaoApp() + " (Painel Master; app do entregador)");
            if (con.getResponseCode() != 200) return null;
            InputStream in = con.getInputStream();
            ByteArrayOutputStream out = new ByteArrayOutputStream();
            byte[] buf = new byte[8192]; int n;
            while ((n = in.read(buf)) > 0) {
                out.write(buf, 0, n);
                if (out.size() > maxBytes) { in.close(); return null; }
            }
            in.close();
            return out.toByteArray();
        } catch (Exception e) { return null; }
        finally { if (con != null) con.disconnect(); }
    }
    static Bitmap decodificarLimitado(byte[] bytes, int maxLado) {
        if (bytes == null || bytes.length == 0) return null;
        try {
            BitmapFactory.Options o = new BitmapFactory.Options();
            o.inJustDecodeBounds = true;
            BitmapFactory.decodeByteArray(bytes, 0, bytes.length, o);
            int amostra = 1;
            while (Math.max(o.outWidth, o.outHeight) / amostra > maxLado) amostra *= 2;
            BitmapFactory.Options o2 = new BitmapFactory.Options();
            o2.inSampleSize = amostra;
            return BitmapFactory.decodeByteArray(bytes, 0, bytes.length, o2);
        } catch (Exception e) { return null; }
    }
    byte[] lerArquivoCache(File f) {
        try {
            if (!f.isFile() || f.length() == 0 || f.length() > 4_000_000) return null;
            java.io.FileInputStream in = new java.io.FileInputStream(f);
            ByteArrayOutputStream out = new ByteArrayOutputStream();
            byte[] buf = new byte[8192]; int n;
            while ((n = in.read(buf)) > 0) out.write(buf, 0, n);
            in.close();
            return out.toByteArray();
        } catch (Exception e) { return null; }
    }
    void gravarArquivoCache(File f, byte[] bytes) {
        try {
            java.io.FileOutputStream out = new java.io.FileOutputStream(f);
            out.write(bytes); out.close();
        } catch (Exception ignored) {}
    }
    /** Tenta de novo só depois de 5 min (falha/offline não vira loop). */
    boolean podeTentarPerfil(String chave) {
        if (Boolean.TRUE.equals(perfilBuscando.get(chave))) return false;
        Long ultima = perfilTentativas.get(chave);
        return ultima == null || System.currentTimeMillis() - ultima > 5L * 60 * 1000;
    }
    /** Logo da loja: cache no aparelho primeiro; rede em segundo plano
     *  atualiza o card no lugar (sem redesenhar a tela e perder o que
     *  o entregador estiver digitando nas seções). */
    void carregarLogoLoja(final String url) {
        if (url.isEmpty()) { perfilLogoBmp = null; return; }
        final String chave = "logo:" + chaveCurta(url);
        if (!chave.equals(perfilLogoChave)) { perfilLogoChave = chave; perfilLogoBmp = null; }
        if (perfilLogoBmp != null) return;
        final File cache = new File(getFilesDir(), "perfil-logo-" + chaveCurta(url) + ".img");
        Bitmap doCache = decodificarLimitado(lerArquivoCache(cache), 512);
        if (doCache != null) { perfilLogoBmp = doCache; return; }
        if (!podeTentarPerfil(chave)) return;
        perfilBuscando.put(chave, true);
        perfilTentativas.put(chave, System.currentTimeMillis());
        exec.execute(() -> {
            byte[] bytes = null;
            String u = url.trim();
            if (u.startsWith("data:image/")) {
                int virgula = u.indexOf(',');
                if (virgula > 0) try {
                    bytes = Base64.decode(u.substring(virgula + 1), Base64.DEFAULT);
                } catch (Exception ignored) {}
            } else if (u.startsWith("https://") || u.startsWith("http://")) {
                bytes = baixarBytes(u, 3_000_000);
            }
            Bitmap bmp = decodificarLimitado(bytes, 512);
            if (bmp != null && bytes != null) gravarArquivoCache(cache, bytes);
            final Bitmap resultado = bmp;
            ui.post(() -> {
                perfilBuscando.remove(chave);
                if (resultado == null || !chave.equals(perfilLogoChave)) return;
                perfilLogoBmp = resultado;
                int dominante = corDominanteLogo(resultado);
                if (dominante != 0) {
                    prefs.edit().putInt("perfil_cor_" + chaveCurta(url), dominante).apply();
                    aplicarCorCard(corCardPerfil(dominante));
                }
                if (perfilLogoImg != null) {
                    perfilLogoImg.setImageBitmap(resultado);
                    perfilLogoImg.setVisibility(View.VISIBLE);
                }
                if (perfilInicial != null) perfilInicial.setVisibility(View.GONE);
            });
        });
    }
    /** Mapa fixo da região da loja: tiles OSM (zoom 15) compostos numa
     *  imagem só, centrada na loja, guardada no aparelho. Parcial não
     *  entra no cache (tenta completar depois); nada = reserva desenhada. */
    void carregarMapaLoja(final double[] coords) {
        if (coords == null) { perfilMapaBmp = null; perfilMapaChave = ""; return; }
        final String chave = "mapa:" + String.format(Locale.US, "%.5f,%.5f,15",
            coords[0], coords[1]);
        if (!chave.equals(perfilMapaChave)) { perfilMapaChave = chave; perfilMapaBmp = null; }
        if (perfilMapaBmp != null) return;
        final File cache = new File(getFilesDir(),
            "perfil-mapa-" + chaveCurta(chave) + ".png");
        Bitmap doCache = decodificarLimitado(lerArquivoCache(cache), 1024);
        if (doCache != null) { perfilMapaBmp = doCache; return; }
        if (!podeTentarPerfil(chave)) return;
        perfilBuscando.put(chave, true);
        perfilTentativas.put(chave, System.currentTimeMillis());
        exec.execute(() -> {
            Bitmap composto = null; boolean completo = false;
            try {
                int z = 15, lado = 256, largura = 768, altura = 512;
                double n = Math.pow(2, z);
                double latRad = Math.toRadians(coords[0]);
                double mundoX = (coords[1] + 180) / 360.0 * n * lado;
                double mundoY = (1 - Math.log(Math.tan(latRad)
                    + 1 / Math.cos(latRad)) / Math.PI) / 2 * n * lado;
                double esq = mundoX - largura / 2.0, topo = mundoY - altura / 2.0;
                Bitmap bmp = Bitmap.createBitmap(largura, altura, Bitmap.Config.ARGB_8888);
                Canvas cv = new Canvas(bmp);
                Paint p = new Paint(Paint.FILTER_BITMAP_FLAG);
                int achados = 0, pedidos = 0;
                for (int ty = (int) Math.floor(topo / lado);
                        ty <= (int) Math.floor((topo + altura - 1) / lado); ty++) {
                    if (ty < 0 || ty >= n) continue;
                    for (int tx = (int) Math.floor(esq / lado);
                            tx <= (int) Math.floor((esq + largura - 1) / lado); tx++) {
                        pedidos++;
                        int txWrap = (int) ((tx % n + n) % n);
                        byte[] tile = baixarBytes("https://tile.openstreetmap.org/"
                            + z + "/" + txWrap + "/" + ty + ".png", 600_000);
                        Bitmap tb = decodificarLimitado(tile, 256);
                        if (tb != null) {
                            cv.drawBitmap(tb, (float) (tx * lado - esq),
                                (float) (ty * lado - topo), p);
                            achados++;
                        }
                    }
                }
                if (achados > 0) { composto = bmp; completo = achados == pedidos; }
            } catch (Exception ignored) {}
            if (composto != null && completo) {
                ByteArrayOutputStream out = new ByteArrayOutputStream();
                composto.compress(Bitmap.CompressFormat.PNG, 100, out);
                gravarArquivoCache(cache, out.toByteArray());
            }
            final Bitmap resultado = composto;
            ui.post(() -> {
                perfilBuscando.remove(chave);
                if (resultado == null || !chave.equals(perfilMapaChave)) return;
                perfilMapaBmp = resultado;
                if (perfilFundo != null) perfilFundo.invalidate();
                if (perfilMapaCredito != null) perfilMapaCredito.setVisibility(View.VISIBLE);
            });
        });
    }
    /** Fundo do card: cor do logo por baixo, mapa esmorecido por cima
     *  (ou ruas desenhadas de reserva), véu embaixo p/ ler o texto.
     *  Só desenho — não recebe toque. */
    View fundoCardPerfil() {
        View v = new View(this) {
            @Override protected void onDraw(Canvas cv) {
                int w = getWidth(), h = getHeight();
                if (w == 0 || h == 0) return;
                Paint p = new Paint(Paint.ANTI_ALIAS_FLAG);
                p.setColor(perfilCorCard);
                cv.drawRect(0, 0, w, h, p);
                if (perfilMapaBmp != null) {
                    // centro-corte do mapa p/ cobrir o card inteiro
                    float escala = Math.max((float) w / perfilMapaBmp.getWidth(),
                        (float) h / perfilMapaBmp.getHeight());
                    float dw = perfilMapaBmp.getWidth() * escala;
                    float dh = perfilMapaBmp.getHeight() * escala;
                    ColorMatrix cm = new ColorMatrix();
                    cm.setSaturation(0.30f); // esmorecido/desbotado
                    Paint mp = new Paint(Paint.FILTER_BITMAP_FLAG);
                    mp.setAlpha(125);
                    mp.setColorFilter(new ColorMatrixColorFilter(cm));
                    cv.drawBitmap(perfilMapaBmp, null,
                        new RectF((w - dw) / 2, (h - dh) / 2,
                            (w + dw) / 2, (h + dh) / 2), mp);
                    // banho da cor do logo por cima do mapa
                    p.setColor(Color.argb(64, Color.red(perfilCorCard),
                        Color.green(perfilCorCard), Color.blue(perfilCorCard)));
                    cv.drawRect(0, 0, w, h, p);
                } else {
                    // reserva: quarteirões e ruas desenhados sobre a cor
                    p.setColor(Color.argb(30, 255, 255, 255));
                    for (int i = 0; i < 5; i++) for (int j = 0; j < 3; j++)
                        cv.drawRoundRect(w * (0.02f + i * 0.2f), h * (0.05f + j * 0.33f),
                            w * (0.17f + i * 0.2f), h * (0.27f + j * 0.33f),
                            dp(8), dp(8), p);
                    p.setColor(Color.argb(52, 255, 255, 255));
                    p.setStrokeWidth(dp(9)); p.setStrokeCap(Paint.Cap.ROUND);
                    p.setStyle(Paint.Style.STROKE);
                    cv.drawLine(0, h * 0.74f, w, h * 0.28f, p);
                    cv.drawLine(w * 0.20f, h, w * 0.52f, 0, p);
                    cv.drawLine(0, h * 0.16f, w, h * 0.58f, p);
                    p.setStrokeWidth(dp(4));
                    cv.drawLine(w * 0.74f, h, w * 0.92f, 0, p);
                    cv.drawLine(0, h * 0.92f, w * 0.66f, h * 0.40f, p);
                    p.setStyle(Paint.Style.FILL);
                }
                // véu escuro embaixo: nome/loja/estado legíveis
                Paint veu = new Paint();
                veu.setShader(new LinearGradient(0, h * 0.42f, 0, h,
                    Color.TRANSPARENT, Color.argb(120, 0, 0, 0), Shader.TileMode.CLAMP));
                cv.drawRect(0, 0, w, h, veu);
            }
        };
        v.setClickable(false); v.setFocusable(false);
        v.setImportantForAccessibility(View.IMPORTANT_FOR_ACCESSIBILITY_NO);
        return v;
    }
    TextView textoCardPerfil(LinearLayout pai, String t, float sp, boolean bold, int cor) {
        TextView v = tvEm(pai, t, sp, bold, cor);
        v.setGravity(Gravity.CENTER);
        v.setShadowLayer(dp(2), 0, dp(1), Color.argb(165, 0, 0, 0));
        return v;
    }
    /** Card do Perfil: logo da loja na foto circular bem no centro,
     *  nome/loja/estado embaixo, tudo sobre o mapa fixo esmorecido. */
    void heroPerfil() {
        String urlLogo = logoUrlLoja();
        carregarLogoLoja(urlLogo);
        carregarMapaLoja(coordsLoja());
        int dominante = perfilLogoBmp != null ? corDominanteLogo(perfilLogoBmp) : 0;
        if (dominante == 0 && !urlLogo.isEmpty())
            dominante = prefs.getInt("perfil_cor_" + chaveCurta(urlLogo), 0);
        perfilCorCard = corCardPerfil(dominante);

        FrameLayout hero = new FrameLayout(this);
        GradientDrawable hg = new GradientDrawable();
        hg.setColor(perfilCorCard); hg.setCornerRadius(dp(22));
        hero.setBackground(hg); hero.setElevation(dp(3));
        hero.setClipToOutline(true);
        hero.setOutlineProvider(new ViewOutlineProvider() {
            @Override public void getOutline(View view, Outline outline) {
                outline.setRoundRect(0, 0, view.getWidth(), view.getHeight(), dp(22));
            }
        });
        LinearLayout.LayoutParams hlp = new LinearLayout.LayoutParams(-1, -2);
        hlp.bottomMargin = dp(14); hero.setLayoutParams(hlp);
        content.addView(hero);
        perfilHero = hero;

        perfilFundo = fundoCardPerfil();
        hero.addView(perfilFundo, new FrameLayout.LayoutParams(-1, -1));

        LinearLayout col = new LinearLayout(this);
        col.setOrientation(LinearLayout.VERTICAL);
        col.setGravity(Gravity.CENTER_HORIZONTAL);
        col.setPadding(dp(18), dp(20), dp(18), dp(18));
        hero.addView(col, new FrameLayout.LayoutParams(-1, -2));

        // foto circular no centro: logo da loja ou inicial
        FrameLayout avatar = new FrameLayout(this);
        GradientDrawable ag = new GradientDrawable();
        ag.setShape(GradientDrawable.OVAL);
        ag.setColor(Color.WHITE);
        ag.setStroke(dp(3), Color.WHITE);
        avatar.setBackground(ag);
        avatar.setElevation(dp(4));
        LinearLayout.LayoutParams alp = new LinearLayout.LayoutParams(dp(96), dp(96));
        alp.gravity = Gravity.CENTER_HORIZONTAL;
        alp.bottomMargin = dp(12);
        avatar.setLayoutParams(alp);
        col.addView(avatar);
        perfilLogoImg = new ImageView(this);
        perfilLogoImg.setScaleType(ImageView.ScaleType.FIT_CENTER);
        perfilLogoImg.setPadding(dp(7), dp(7), dp(7), dp(7));
        perfilLogoImg.setClickable(false); perfilLogoImg.setFocusable(false);
        perfilLogoImg.setContentDescription("Logo de " + brandName());
        perfilLogoImg.setClipToOutline(true);
        perfilLogoImg.setOutlineProvider(new ViewOutlineProvider() {
            @Override public void getOutline(View view, Outline outline) {
                outline.setOval(0, 0, view.getWidth(), view.getHeight());
            }
        });
        if (perfilLogoBmp != null) perfilLogoImg.setImageBitmap(perfilLogoBmp);
        else perfilLogoImg.setVisibility(View.GONE);
        avatar.addView(perfilLogoImg, new FrameLayout.LayoutParams(-1, -1));
        String nomeU = nomePerfil();
        perfilInicial = new TextView(this);
        perfilInicial.setText(nomeU.isEmpty() ? "🛵"
            : nomeU.substring(0, 1).toUpperCase(Locale.ROOT));
        perfilInicial.setTextSize(38);
        perfilInicial.setTypeface(null, Typeface.BOLD);
        perfilInicial.setTextColor(escurecerAte(brandRaw(), Color.WHITE, 4.5));
        perfilInicial.setGravity(Gravity.CENTER);
        if (perfilLogoBmp != null) perfilInicial.setVisibility(View.GONE);
        avatar.addView(perfilInicial, new FrameLayout.LayoutParams(-1, -1));

        textoCardPerfil(col, nomeU.isEmpty() ? "Entregador" : nomeU,
            23, true, Color.WHITE);
        textoCardPerfil(col, "Entregando para " + brandName(), 15, false,
            Color.argb(235, 255, 255, 255));
        String nota = Api.first(perfil, "avaliacao", "nota", "media");
        String sit = Api.first(perfil, "situacao_cadastro", "situacao", "status");
        textoCardPerfil(col, (online ? "🟢 Online" : "⚪ Offline")
            + (nota.isEmpty() ? "" : "   ⭐ " + nota)
            + (sit.isEmpty() ? "" : "   ·   " + sit),
            14.5f, true, Color.WHITE);

        // crédito do mapa (licença OSM), discreto no canto
        perfilMapaCredito = new TextView(this);
        perfilMapaCredito.setText("© OpenStreetMap");
        perfilMapaCredito.setTextSize(9);
        perfilMapaCredito.setTextColor(Color.argb(190, 255, 255, 255));
        perfilMapaCredito.setShadowLayer(dp(1), 0, dp(1), Color.argb(160, 0, 0, 0));
        perfilMapaCredito.setClickable(false); perfilMapaCredito.setFocusable(false);
        if (perfilMapaBmp == null) perfilMapaCredito.setVisibility(View.GONE);
        FrameLayout.LayoutParams clp = new FrameLayout.LayoutParams(-2, -2);
        clp.gravity = Gravity.BOTTOM | Gravity.END;
        clp.rightMargin = dp(10); clp.bottomMargin = dp(6);
        hero.addView(perfilMapaCredito, clp);
    }

    void telaPerfil() {
        atualizarConfigSePreciso(false);
        heroPerfil();
        linhaAtalhos(new Object[][]{
            {"💰", "Ganhos", Color.parseColor("#16A34A"), (View.OnClickListener) v -> render(S_GANHOS)},
            {"👛", "Meu bolso", Color.parseColor("#9333EA"), (View.OnClickListener) v -> render(S_PESSOAL)},
            {"🧾", "Histórico", Color.parseColor("#EA580C"), (View.OnClickListener) v -> render(S_HISTORICO)}});

        botaoOlhinho();
        // atualização do app sempre visível aqui (mesmo após "Depois")
        bannerAtualizacaoApp(true);
        if (!erroTela.isEmpty()) txt(erroTxt(), 16, true, vermelho());

        // campos criados uma vez; as seções só escondem/mostram o corpo
        final EditText[] campos = new EditText[10];
        montarSecao("dados", "👤", "Meus dados", "Nome, contato e moto",
            "#2563EB", true, () -> {
                label("Nome"); campos[0] = inputText("Seu nome", nomePerfil());
                label("Celular"); campos[1] = input("Celular",
                    Api.first(perfil, "celular", "telefone"), InputType.TYPE_CLASS_PHONE);
                label("E-mail"); campos[2] = input("E-mail", Api.first(perfil, "email"),
                    InputType.TYPE_CLASS_TEXT | InputType.TYPE_TEXT_VARIATION_EMAIL_ADDRESS);
                label("Placa da moto"); campos[3] = inputText("Placa",
                    Api.first(perfil, "placa").isEmpty()
                        ? prefs.getString("vei_placa", "") : Api.first(perfil, "placa"));
                label("Modelo / cor"); campos[4] = inputText("Modelo e cor",
                    Api.first(perfil, "modelo", "veiculo_modelo").isEmpty()
                        ? prefs.getString("vei_modelo", "")
                        : Api.first(perfil, "modelo", "veiculo_modelo"));
                btnPrimary(carregando ? "Salvando…" : "Salvar meus dados", v ->
                    salvarPerfilPix(campos[0], campos[1], campos[2], campos[3],
                        campos[4], campos[5], campos[6], campos[7], campos[8],
                        campos[9]));
            });
        montarSecao("pix", "◆", "Recebimento (Pix)",
            Api.first(perfil, "pix_chave", "chave_pix").isEmpty()
                ? "Cadastre sua chave p/ a loja te pagar"
                : "Chave cadastrada — toque p/ ver/trocar",
            "#0D9488", Api.first(perfil, "pix_chave", "chave_pix").isEmpty(), () -> {
                sub("A chave Pix precisa ser do próprio entregador. "
                    + "Trocar pode exigir aprovação da loja.");
                label("Titular"); campos[5] = inputText("Nome do titular",
                    Api.first(perfil, "pix_titular", "titular"));
                label("CPF ou CNPJ do titular"); campos[6] = inputText("CPF/CNPJ",
                    Api.first(perfil, "pix_documento", "documento_pix"));
                label("Tipo da chave (cpf, celular, email, aleatoria)");
                campos[7] = inputText("Tipo", Api.first(perfil, "pix_tipo", "tipo_chave"));
                label("Chave Pix"); campos[8] = inputText("Sua chave Pix",
                    Api.first(perfil, "pix_chave", "chave_pix"));
                label("Banco (opcional)"); campos[9] = inputText("Banco",
                    Api.first(perfil, "banco"));
                btnPrimary(carregando ? "Salvando…" : "Salvar perfil e Pix", v ->
                    salvarPerfilPix(campos[0], campos[1], campos[2], campos[3],
                        campos[4], campos[5], campos[6], campos[7], campos[8],
                        campos[9]));
                renderChavePropria(true);
            });
        montarSecao("seguranca", "🔐", "Segurança",
            Seguranca.temSenhaPadrao(this)
                ? "Senha padrão guardada neste aparelho"
                : "Senha padrão e biometria (digital/rosto)",
            "#7C3AED", false, () -> {
                sub("A senha padrão é a senha da sua conta, usada só quando "
                    + "o Painel pede confirmação (trocar o Pix, excluir a "
                    + "conta). Não pede p/ abrir o app e fica criptografada "
                    + "neste aparelho — a loja não recebe nada além da "
                    + "confirmação na hora de salvar.");
                LinearLayout st = card();
                linhaInfo(st, "🔑", "Senha padrão",
                    Seguranca.temSenhaPadrao(this)
                        ? "Configurada neste aparelho"
                        : "Não configurada — o app pede na hora, sem travar",
                    "#7C3AED");
                linhaInfo(st, "🫆", "Biometria (digital/rosto)",
                    Seguranca.biometriaDisponivel(this)
                        ? (Seguranca.biometriaLigada(this)
                            ? "Ligada — substitui digitar a senha"
                            : "Desligada")
                        : "Não disponível neste aparelho",
                    "#7C3AED");
                label("Senha da conta (p/ guardar como padrão)");
                EditText senhaPadrao = input("Sua senha", "",
                    InputType.TYPE_CLASS_TEXT | InputType.TYPE_TEXT_VARIATION_PASSWORD);
                rowBtns("Guardar senha padrão", v -> {
                        String s = senhaPadrao.getText().toString();
                        if (s.isEmpty()) {
                            toast("Digite a senha da sua conta primeiro.");
                            return;
                        }
                        if (Seguranca.guardarSenhaPadrao(this, s)) {
                            aviso = "Senha padrão guardada neste aparelho.";
                            erroTela = "";
                        } else erroTela = "Não consegui guardar a senha "
                            + "neste aparelho.";
                        render(S_PERFIL);
                    },
                    "Apagar senha padrão", v -> {
                        Seguranca.apagarSenhaPadrao(this);
                        aviso = "Senha padrão apagada deste aparelho.";
                        render(S_PERFIL);
                    });
                sub("Entrou pelo código de acesso e não tem senha? Peça à "
                    + "central p/ criar uma — sem ela, trocar o Pix fica "
                    + "pendente, mas o resto do perfil salva normal.");
                if (Seguranca.biometriaDisponivel(this)) {
                    LinearLayout c = card();
                    LinearLayout row = new LinearLayout(this);
                    row.setOrientation(LinearLayout.HORIZONTAL);
                    row.setGravity(Gravity.CENTER_VERTICAL);
                    c.addView(row);
                    LinearLayout textos = new LinearLayout(this);
                    textos.setOrientation(LinearLayout.VERTICAL);
                    row.addView(textos, new LinearLayout.LayoutParams(0, -2, 1));
                    cardTxt(textos, "🫆 Usar biometria", 17, true, textColor());
                    cardTxt(textos, "Digital/rosto confirma no lugar de "
                        + "digitar a senha.", 14.5f, false, muted());
                    Switch sw = new Switch(this);
                    sw.setContentDescription("Usar biometria");
                    sw.setMinHeight(dp(56)); sw.setMinWidth(dp(56));
                    ColorStateList tint = new ColorStateList(
                        new int[][]{{android.R.attr.state_checked}, {}},
                        new int[]{accent(), muted()});
                    sw.setThumbTintList(tint); sw.setTrackTintList(tint);
                    sw.setChecked(Seguranca.biometriaLigada(this));
                    sw.setOnCheckedChangeListener((b, ligada) ->
                        Seguranca.definirBiometria(this, ligada));
                    row.addView(sw);
                    row.setOnClickListener(v -> sw.setChecked(!sw.isChecked()));
                    btnOutline("Testar biometria", v ->
                        Seguranca.pedirBiometria(this, "Testar biometria",
                            "Confirme com digital ou rosto.",
                            new Seguranca.Resultado() {
                                public void sucesso() {
                                    toast("✅ Biometria funcionando.");
                                }
                                public void falhou(String m) {
                                    toast("Biometria não confirmada: " + m);
                                }
                            }));
                }
            });
        montarSecao("notificacoes", "🔔", "Notificações",
            "Corrida, mensagem, vale e avisos", "#D97706", false, () -> {
                sub("Ligue ou desligue cada tipo. Vale na hora e fica salvo "
                    + "neste aparelho: desligado não toca, não vibra e não "
                    + "aparece na bandeja — mas a tela dentro do app continua "
                    + "mostrando quando você abrir.");
                Switch[] interruptores = {
                    linhaNotificacao(CH_CORRIDA, "🔔 Nova corrida",
                        "Toque urgente quando a loja pede corrida. Se desligar, você pode perder corrida nova."),
                    linhaNotificacao(CH_MENSAGEM, "💬 Mensagem da loja",
                        "Chat e alerta da loja, com toque suave."),
                    linhaNotificacao(CH_VALE, "💸 Vale e pagamentos",
                        "Vale gerado/pago, repasse e pagamento confirmado."),
                    linhaNotificacao(CH_AVISO, "📣 Avisos da central",
                        "Cancelamento de corrida e outros avisos da central."),
                };
                rowBtns("Ligar todas", v -> { for (Switch sw : interruptores) sw.setChecked(true); },
                        "Desligar todas", v -> { for (Switch sw : interruptores) sw.setChecked(false); });
                sub("A notificação “Rastreamento ativo” aparece enquanto você "
                    + "está online e o Android não deixa desligar por aqui — "
                    + "fique offline p/ ela parar.");
                rowBtns("🔔 Ouvir nova corrida", v -> tocarSom("som_corrida"),
                        "💬 Ouvir mensagem", v -> tocarSom("som_mensagem"));
                btnOutline("Abrir configurações de notificações do Android", v -> {
                    try {
                        Intent i = new Intent(Settings.ACTION_APP_NOTIFICATION_SETTINGS);
                        i.putExtra(Settings.EXTRA_APP_PACKAGE, getPackageName());
                        startActivity(i);
                    } catch (Exception e) {
                        try {
                            startActivity(new Intent(
                                Settings.ACTION_APPLICATION_DETAILS_SETTINGS,
                                Uri.parse("package:" + getPackageName())));
                        } catch (Exception e2) {
                            toast("Não consegui abrir as configurações.");
                        }
                    }
                });
            });
        montarSecao("aparencia", "🎨", "Aparência e navegação",
            "Tema e app de mapas", "#EA580C", false, () -> {
                String tema = prefs.getString("tema", "sistema");
                rowBtns(("claro".equals(tema) ? "● " : "○ ") + "Tema claro",
                        v -> { prefs.edit().putString("tema", "claro").apply(); buildShell(); render(S_PERFIL); },
                        ("escuro".equals(tema) ? "● " : "○ ") + "Tema escuro",
                        v -> { prefs.edit().putString("tema", "escuro").apply(); buildShell(); render(S_PERFIL); });
                btnOutline(("sistema".equals(tema) ? "● " : "○ ") + "Tema do celular",
                    v -> { prefs.edit().putString("tema", "sistema").apply(); buildShell(); render(S_PERFIL); });
                String nav = prefs.getString("navegacao", "perguntar");
                rowBtns(("maps".equals(nav) ? "● " : "○ ") + "Navegar no Maps",
                        v -> { prefs.edit().putString("navegacao", "maps").apply(); rerender(); },
                        ("waze".equals(nav) ? "● " : "○ ") + "Navegar no Waze",
                        v -> { prefs.edit().putString("navegacao", "waze").apply(); rerender(); });
                btnOutline(("perguntar".equals(nav) ? "● " : "○ ") + "Perguntar ao navegar",
                    v -> { prefs.edit().putString("navegacao", "perguntar").apply(); rerender(); });
            });
        montarSecao("loja", "🏦", "Pagamentos e atalhos da loja",
            "Maquininha, vale, documentos e permissões", "#0891B2", false, () -> {
                LinearLayout mq = card();
                String mqCod = maquininhaCodigo(), mqEmp = maquininhaEmpresa();
                linhaInfo(mq, "💳", "Maquininha de cartão",
                    mqCod.isEmpty() && mqEmp.isEmpty()
                        ? "Não informada pela loja ainda"
                        : (mqEmp.isEmpty() ? "" : mqEmp + " · ")
                            + (mqCod.isEmpty() ? "" : "código " + mqCod),
                    "#2563EB");
                List<Pagamentos.Opcao> provedores = Pagamentos.daConfig(config);
                if (provedores.isEmpty())
                    sub("Outras empresas de pagamento (link, maquininha etc.) "
                        + "só aparecem aqui e na cobrança quando a loja "
                        + "conectar a conta dela no Painel. Nada fica ativo "
                        + "só pelo app.");
                else for (Pagamentos.Opcao op : provedores) {
                    LinearLayout pc = card();
                    cardTxt(pc, op.nome
                        + (op.nome.equals(op.tipoLabel()) ? "" : " · " + op.tipoLabel()),
                        17, true, textColor());
                    cardTxt(pc, op.statusLabel(), 15, false,
                        op.pago() ? verde() : op.indisponivel() ? vermelho() : muted());
                }
                menuItem("👛", "Meu bolso", "Gerenciador pessoal, só neste aparelho",
                    "#9333EA", v -> render(S_PESSOAL));
                menuItem("💸", "Vale", "Pedir, aceitar e comprovante",
                    "#0891B2", v -> render(S_VALE));
                menuItem("🪪", "Meus documentos", "Documentos e veículo enviados",
                    "#EA580C", v -> render(S_DOCS));
                menuItem("🛡️", "Permissões do aparelho",
                    "Localização, notificações, câmera e bateria",
                    "#059669", v -> render(S_PERMISSOES));
            });
        montarSecao("conta", "⚙️", "Conta e aplicativo",
            "Atualização, privacidade, sair", "#475569", false, () -> {
                menuItem("⬆", "Verificar atualização do app",
                    "Você está na versão " + versaoApp(), "#2563EB",
                    v -> verificarAtualizacaoManual());
                menuItem("🔒", "Privacidade e termos",
                    "O que vai para a loja e o que fica com você", "#475569",
                    v -> { privacidadeVolta = S_PERFIL; render(S_PRIVACIDADE); });
                if (!apkIdentificado())
                    btnOutline("Trocar endereço da loja", v -> render(S_SERVIDOR));
                btnOutline("Sair da conta", v -> confirm("Sair?",
                    online ? "Você está online. Ao sair, para de receber corridas."
                        : "Você precisará entrar de novo.",
                    "Sair", this::sair));
                btn("Excluir minha conta", vermelhoBtn(), v ->
                    confirm("Excluir conta?",
                        "Isso apaga seu cadastro de entregador nesta loja. "
                            + "Não dá para desfazer pelo app. Seu Meu bolso "
                            + "continua neste aparelho.",
                        "Excluir", () -> confirmarComSenha("Excluir conta",
                            "P/ excluir, o Painel pede a senha da sua conta.",
                            senha -> {
                                JSONObject b = body("senha", senha,
                                    "password", senha, "confirmar", true);
                                call("excluir_conta", b, true, r -> {
                                    if (r.ok()) {
                                        Seguranca.apagarSenhaPadrao(this);
                                        entrarModoPessoal(
                                            "Conta excluída nesta loja.");
                                    } else toast(r.message());
                                });
                            },
                            () -> toast("Conta não excluída: falta confirmar "
                                + "a senha. Sem senha, fale com a central."))));
            });
        TextView ver = sub("Master Entregas · versão " + versaoApp()
            + " · Desenvolvido por " + desenvolvedor());
        ver.setGravity(Gravity.CENTER);
    }

    // ================= Política de privacidade (texto completo no app) =================
    // Mesmo texto de docs/POLITICA-DE-PRIVACIDADE.md do Painel, na parte
    // do entregador. Se a loja publicar política própria (privacidade_url
    // na config), o botão no fim abre a dela — vale junto com esta.
    void secaoPrivacidade(String titulo, String texto) {
        LinearLayout c = card();
        cardTxt(c, titulo, 18.5f, true, textColor());
        cardTxt(c, texto, 16.5f, false, muted());
    }
    void telaPrivacidade() {
        cabecalho("🔒", "Privacidade", "Atualizado em 13/12/2026. Sem juridiquês: o que vai para a loja e o que fica só com você.", "#475569");
        secaoPrivacidade("Quem cuida dos seus dados",
            "Quem manda nos dados é a loja para quem você entrega. O Painel roda no "
            + "servidor dessa loja: cadastro, entregas, mensagens e pagamentos ficam lá, "
            + "não num servidor do desenvolvedor do programa. Este app não manda nada "
            + "para o desenvolvedor — ele só conversa com o Painel da sua loja.");
        secaoPrivacidade("O que vai para o Painel da loja",
            "• Cadastro: nome, CPF, data de nascimento, celular, e-mail, endereço, "
            + "senha (guardada embaralhada, ninguém vê a original) e o aceite dos termos.\n"
            + "• Documentos e moto: as fotos que a loja pede (selfie, CNH, documento da "
            + "moto) e placa, modelo, cor e ano — para a loja conferir quem você é antes "
            + "de liberar as corridas.\n"
            + "• Sua chave Pix de recebimento (titular, CPF/CNPJ, tipo, chave e banco), "
            + "para a loja te pagar repasse e vale.\n"
            + "• O trabalho: online/offline, corridas aceitas e recusadas (com o motivo), "
            + "horários de cada etapa, ocorrências (com foto, se anexar) e a comprovação "
            + "da entrega (código, foto e/ou assinatura, conforme a loja exigir).\n"
            + "• Ganhos, vales e repasses, com as confirmações de recebimento. Quem "
            + "calcula e fecha esses valores é o Painel da loja, não o app.\n"
            + "• Registros de entrada na conta, para a loja investigar uso indevido. "
            + "Código de acesso e sessão ficam guardados só de forma embaralhada.");
        secaoPrivacidade("Localização: só com você online",
            "Sua localização só é enviada enquanto você está online — o tempo todo "
            + "online, com ou sem corrida. Ficou offline, para na hora: nada é enviado, "
            + "nem em segundo plano.\n\n"
            + "Online, vai a posição do GPS, precisão, velocidade, direção, bateria e "
            + "horário — de minuto em minuto sem corrida, mais seguido indo para a coleta "
            + "ou em rota. É assim que a loja sabe quem está perto, acompanha a entrega "
            + "e avisa o cliente. A notificação “Rastreamento ativo” mostra quando isso "
            + "está acontecendo.\n\n"
            + "Sem internet, mas ainda online, as posições ficam no aparelho e sobem "
            + "quando a conexão voltar. O histórico de posições é apagado depois do "
            + "prazo configurado pela loja (o padrão é 30 dias). O cliente no link de "
            + "rastreio vê só o andamento, seu primeiro nome e uma posição aproximada "
            + "quando a entrega dele é a próxima — sem seu telefone, placa ou nome completo.");
        secaoPrivacidade("Meu bolso: fica só com você",
            "Ganhos particulares, custos, combustível, meta e gráficos do Meu bolso "
            + "ficam só neste aparelho. Não vão para a loja nem para o Painel — nem "
            + "valores, nem anotações, nem o consumo da sua moto.\n\n"
            + "Só saem daqui se você exportar/compartilhar o backup (por exemplo, salvar "
            + "no seu Google Drive), ou pelo backup automático do Android na sua conta "
            + "Google, se ele estiver ligado — e esse backup leva só o Meu bolso, sem "
            + "sua sessão nem senha. Se você vincular sua conta Google no "
            + "backup, o login acontece na janela do Google (o app nunca vê "
            + "sua senha do Google) e o acesso fica guardado criptografado "
            + "só neste aparelho, só p/ a pasta oculta do app no seu Drive — "
            + "dá p/ desvincular quando quiser.\n\n"
            + "Se apagar o app sem backup, esses lançamentos se perdem: a loja não tem "
            + "cópia para devolver. A corrida da empresa entra sozinha no Meu bolso como "
            + "“a receber”, só como cópia local para você controlar.");
        secaoPrivacidade("Mensagens",
            "As mensagens com a central ficam gravadas no Painel da loja, ligadas à sua "
            + "conta e à corrida. O pedido de vale também vai por ali. É o canal de "
            + "trabalho com a central, não é conversa privada — a loja pode ler. A "
            + "conversa com o cliente só existe durante a corrida e também fica registrada.\n\n"
            + "Não mande por essas mensagens o que não é do trabalho: senha de banco, "
            + "documento de outra pessoa, esse tipo de coisa.");
        secaoPrivacidade("Pagamentos e Pix",
            "Na entrega, o app mostra como cobrar (dinheiro e troco, Pix da loja com "
            + "QR e copia-e-cola, cartão na maquininha ou link) e informa ao Painel a "
            + "forma, o valor recebido e sua confirmação de que o Pix caiu.\n\n"
            + "O app não guarda número de cartão do cliente nem senha de banco de "
            + "ninguém, e não guarda chave secreta de empresa de pagamento: quem cria a "
            + "cobrança é o Painel da loja, com a conta dela — o app só mostra o QR/"
            + "código. Quem confirma que o pagamento caiu é o Painel/banco da loja; sua "
            + "confirmação manual fica registrada como “confirmado pelo entregador”.\n\n"
            + "Sua chave Pix do Perfil aparece para a loja te pagar e na sua tela para "
            + "copiar/mostrar o QR. Ela não é mostrada para os clientes.");
        secaoPrivacidade("Dados do cliente na corrida",
            "Durante a corrida aparecem nome, endereço, telefone, itens e valor a "
            + "cobrar. É dado da loja, emprestado para a entrega: use só para entregar. "
            + "Não copie para a agenda, não chame o cliente depois para assunto "
            + "particular e não passe esses dados para ninguém.");
        secaoPrivacidade("O que NÃO é coletado",
            "• Nada do Meu bolso.\n"
            + "• Localização com você offline.\n"
            + "• Contatos, galeria, arquivos ou outros apps. A câmera só abre quando "
            + "você toca para tirar selfie, documento, ocorrência ou comprovação — e só "
            + "essa foto é enviada.\n"
            + "• Áudio ou tela. O app não ouve você.\n"
            + "• Publicidade e rastreamento de marketing. Seus dados não são vendidos.");
        secaoPrivacidade("Por quanto tempo fica guardado",
            "Posições: apagadas após o prazo da loja (padrão de 30 dias). Cadastro, "
            + "documentos, entregas, mensagens e valores: enquanto sua conta existir e "
            + "pelo tempo que a loja precisar para fechar contas e cumprir obrigações. "
            + "Meu bolso: no seu aparelho, até você apagar.");
        secaoPrivacidade("Seus direitos e contato",
            "Pela LGPD, você pode pedir à loja: saber quais dados seus ela tem e pedir "
            + "cópia, corrigir dado errado (nome, telefone e Pix você corrige no Perfil), "
            + "apagar o que não é mais necessário e saber com quem foi compartilhado. "
            + "Se não resolver com a loja, dá para reclamar na ANPD.\n\n"
            + "Para pedir, fale com a central pelos canais que você já usa (mensagem no "
            + "app, telefone ou WhatsApp da loja). A loja pode confirmar sua identidade "
            + "antes — é para não entregar seu cadastro para outra pessoa.");
        secaoPrivacidade("Excluir sua conta",
            "Em Perfil → “Excluir minha conta” (pede a senha e não pode haver corrida "
            + "ativa). Seu cadastro é apagado/anonimizado na loja: nome, telefone, CPF, "
            + "e-mail, endereço, documentos, fotos de ocorrência, chave Pix e acessos "
            + "somem. Entregas e valores já fechados podem continuar de forma "
            + "anonimizada (“Entregador excluído”), para a loja fechar a contabilidade. "
            + "O Meu bolso continua no aparelho, porque nunca foi da loja.");
        secaoPrivacidade("Cuide do seu acesso",
            "A senha padrão (Perfil → Segurança) fica criptografada neste "
            + "aparelho e só é usada quando o Painel pede confirmação, como "
            + "trocar a chave Pix — nunca p/ abrir o app. A biometria "
            + "(digital/rosto) é conferida pelo próprio Android; o app não "
            + "recebe nem guarda sua digital ou seu rosto.\n\n"
            + "Use bloqueio de tela, não passe seu código de acesso para outra pessoa e "
            + "avise a central se perder o celular, para ela revogar seu acesso. Ao "
            + "tocar em “Navegar”, o app abre o Google Maps ou o Waze que você escolheu, "
            + "com o endereço da entrega — a partir daí vale a política deles.");
        String url = Api.first(config, "privacidade_url", "termos_url", "politica_url");
        if (!url.isEmpty()) btnOutline("Política da loja (link publicado)", v -> {
            try { startActivity(new Intent(Intent.ACTION_VIEW, Uri.parse(url))); }
            catch (Exception e) { toast("Não consegui abrir o link da loja."); }
        });
        btnPrimary("Voltar", v -> render(privacidadeVolta));
    }

    // ================= Meu bolso (gerenciador pessoal, só neste aparelho) =================
    // Dados em PessoalDb (SQLite pessoal.db). NADA daqui vai p/ a loja/Painel:
    // nenhuma rota da Api lê deste banco. Sai só por backup que o próprio
    // entregador exportar (arquivo/Drive) ou backup automático do Android.
    interface IntCb { void run(int i); }
    void chipRow(String[] rotulos, int selecionado, IntCb cb) {
        LinearLayout row = new LinearLayout(this); row.setOrientation(LinearLayout.HORIZONTAL);
        LinearLayout.LayoutParams lp = new LinearLayout.LayoutParams(-1, -2);
        lp.bottomMargin = dp(12); row.setLayoutParams(lp);
        content.addView(row);
        for (int i = 0; i < rotulos.length; i++) {
            final int idx = i;
            Button b = new Button(this); b.setTextSize(14.5f);
            b.setPadding(dp(4), 0, dp(4), 0);
            boolean sel = i == selecionado;
            estilizarBotao(b, rotulos[i], sel);
            b.setMinHeight(dp(48));
            LinearLayout.LayoutParams blp = new LinearLayout.LayoutParams(0, dp(48), 1);
            if (i > 0) blp.leftMargin = dp(6);
            b.setLayoutParams(blp);
            b.setOnClickListener(v -> cb.run(idx));
            row.addView(b);
        }
    }
    LinearLayout miniCard(LinearLayout row, String titulo, String valor, int corValor, String detalhe) {
        LinearLayout c = new LinearLayout(this); c.setOrientation(LinearLayout.VERTICAL);
        GradientDrawable g = new GradientDrawable(); g.setColor(surface());
        g.setCornerRadius(dp(16)); g.setStroke(dp(1), border());
        c.setBackground(g); c.setPadding(dp(14), dp(12), dp(14), dp(12)); c.setElevation(dp(1));
        LinearLayout.LayoutParams lp = new LinearLayout.LayoutParams(0, -2, 1);
        if (row.getChildCount() > 0) lp.leftMargin = dp(10);
        c.setLayoutParams(lp); row.addView(c);
        cardTxt(c, titulo, 13.5f, true, muted());
        cardTxt(c, valor, 21, true, corValor);
        if (detalhe != null && !detalhe.isEmpty()) cardTxt(c, detalhe, 13.5f, false, muted());
        return c;
    }
    LinearLayout linhaCards() {
        LinearLayout row = new LinearLayout(this); row.setOrientation(LinearLayout.HORIZONTAL);
        LinearLayout.LayoutParams lp = new LinearLayout.LayoutParams(-1, -2);
        lp.bottomMargin = dp(12); row.setLayoutParams(lp);
        content.addView(row); return row;
    }
    static String centParaTexto(long cent) {
        return cent <= 0 ? "" : String.format(Locale.US, "%.2f", cent / 100.0).replace('.', ',');
    }
    static double parseDecimal(String s) {
        if (s == null || s.trim().isEmpty()) return Double.NaN;
        try {
            String v = s.trim().replace("R$", "").trim();
            if (v.contains(",") && v.contains(".")) v = v.replace(".", "").replace(",", ".");
            else if (v.contains(",")) v = v.replace(",", ".");
            return Double.parseDouble(v);
        } catch (Exception e) { return Double.NaN; }
    }
    static String fmtNum(double v, int casas) {
        return String.format(Locale.forLanguageTag("pt-BR"), "%." + casas + "f", v);
    }
    String tipoLabel(String tipo) {
        if (PessoalDb.TIPO_PARTICULAR.equals(tipo)) return "Particular";
        if (PessoalDb.TIPO_CUSTO.equals(tipo)) return "Custo";
        return "Ganho da empresa";
    }
    void abrirForm(String tipo, long id) {
        pessoalEditId = id;
        if (id > 0) {
            PessoalDb.Lanc l = pessoal.porId(id);
            if (l != null) {
                formTipo = l.tipo; formCategoria = l.categoria == null ? "" : l.categoria;
                formValor = centParaTexto(l.valorCent);
                formData = PessoalDb.dataBr(l.data);
                formDescricao = l.descricao == null ? "" : l.descricao;
                formKm = l.km > 0 ? fmtNum(l.km, 1) : "";
                formRecebido = l.recebido;
                render(S_PESSOAL_FORM); return;
            }
        }
        formTipo = tipo;
        formCategoria = categoriasDoTipo(tipo)[0];
        formValor = PessoalDb.TIPO_GANHO.equals(tipo)
            ? centParaTexto(configCent("ganho_padrao_cent")) : "";
        formData = PessoalDb.dataBr(PessoalDb.hoje());
        formDescricao = ""; formKm = "";
        formRecebido = !PessoalDb.TIPO_GANHO.equals(tipo);
        render(S_PESSOAL_FORM);
    }
    String[] categoriasDoTipo(String tipo) {
        if (PessoalDb.TIPO_CUSTO.equals(tipo)) return PessoalDb.CATEGORIAS_CUSTO;
        if (PessoalDb.TIPO_PARTICULAR.equals(tipo)) return PessoalDb.CATEGORIAS_PARTICULAR;
        return PessoalDb.CATEGORIAS_GANHO;
    }
    long configCent(String chave) {
        try { return Long.parseLong(pessoal.config(chave, "0")); } catch (Exception e) { return 0; }
    }
    void itemLancCard(PessoalDb.Lanc l) {
        LinearLayout c = card();
        boolean custo = PessoalDb.TIPO_CUSTO.equals(l.tipo);
        String titulo = l.descricao != null && !l.descricao.trim().isEmpty()
            ? l.descricao : (l.categoria == null ? tipoLabel(l.tipo) : l.categoria);
        linhaInfo(c, custo ? "🧾" : PessoalDb.TIPO_PARTICULAR.equals(l.tipo) ? "🛵" : "💰",
            tipoLabel(l.tipo), titulo, custo ? "#DC2626" : "#16A34A");
        String situacao = l.recebido ? (custo ? "pago" : "recebido")
            : (custo ? "a pagar" : "a receber");
        cardTxt(c, PessoalDb.dataBr(l.data) + " · " + tipoLabel(l.tipo)
            + (l.categoria != null && !l.categoria.isEmpty() ? " · " + l.categoria : "")
            + (l.km > 0 ? " · " + fmtNum(l.km, 1) + " km" : "")
            + " · " + situacao, 14, false, l.recebido ? muted() : amarelo());
        cardTxt(c, (custo ? "− " : "+ ") + Api.brl(l.valorCent), 19, true,
            custo ? vermelho() : verde());
        c.setOnClickListener(v -> dialogLanc(l));
    }
    void dialogLanc(PessoalDb.Lanc l) {
        boolean custo = PessoalDb.TIPO_CUSTO.equals(l.tipo);
        String[] opts = {
            l.recebido ? (custo ? "Marcar como a pagar" : "Marcar como a receber")
                       : (custo ? "Marcar como pago" : "Marcar como recebido"),
            "Editar", "Excluir"};
        new AlertDialog.Builder(this)
            .setTitle((custo ? "− " : "+ ") + Api.brl(l.valorCent) + " · " + tipoLabel(l.tipo))
            .setItems(opts, (d, w) -> {
                if (w == 0) { pessoal.marcarRecebido(l.id, !l.recebido); rerender(); }
                else if (w == 1) abrirForm(l.tipo, l.id);
                else confirm("Excluir lançamento?", "Isso apaga só do seu aparelho.",
                    "Excluir", () -> { pessoal.excluir(l.id); rerender(); });
            }).show();
    }

    void telaPessoal() {
        cabecalho("👛", "Meu bolso", "Ganhos, particulares, custos e combustível — só neste aparelho.", "#9333EA");
        botaoOlhinho();
        LinearLayout priv = card();
        cardTxt(priv, "🔒 Só neste aparelho", 17, true, verde());
        cardTxt(priv, "Estes dados NÃO são enviados à loja nem ao Painel. "
            + "Eles só saem daqui se você exportar um backup.", 15.5f, false, textColor());
        if (semVinculo()) {
            LinearLayout sv = card();
            cardTxt(sv, "Sem vínculo com empresa", 18, true, amarelo());
            cardTxt(sv, "Você não está mais vinculado a uma loja, então as telas dela saíram. "
                + "Seu controle financeiro pessoal e suas corridas particulares continuam aqui, "
                + "só neste aparelho.", 16, false, textColor());
            btnPrimary("🛵 Anotar corrida particular", v -> abrirForm(PessoalDb.TIPO_PARTICULAR, 0));
            btnOutline("Vincular a uma empresa", v -> render(S_LOGIN));
        } else if (!loggedIn()) btnOutline("← Voltar para entrar", v -> render(S_LOGIN));
        if (!semVinculo()) bannerVale();

        JSONObject hoje = pessoal.resumo("hoje"), semana = pessoal.resumo("semana"),
            mes = pessoal.resumo("mes");
        LinearLayout r1 = linhaCards();
        long lucroHoje = hoje.optLong("ganho") + hoje.optLong("particular") - hoje.optLong("custo");
        miniCard(r1, "Sobrou hoje", Api.brl(lucroHoje), corSaldo(lucroHoje),
            hoje.optInt("entregas") + " entrega(s) anotada(s)");
        miniCard(r1, "A receber", Api.brl(hoje.optLong("a_receber")), amarelo(),
            hoje.optLong("a_pagar") > 0
                ? "a pagar " + Api.brl(hoje.optLong("a_pagar")) : "nada a pagar");
        LinearLayout r2 = linhaCards();
        long lucroSem = semana.optLong("ganho") + semana.optLong("particular") - semana.optLong("custo");
        long lucroMes = mes.optLong("ganho") + mes.optLong("particular") - mes.optLong("custo");
        miniCard(r2, "Semana (sobrou)", Api.brl(lucroSem), corSaldo(lucroSem),
            "ganhou " + Api.brl(semana.optLong("ganho") + semana.optLong("particular")));
        miniCard(r2, "Mês (sobrou)", Api.brl(lucroMes), corSaldo(lucroMes),
            "ganhou " + Api.brl(mes.optLong("ganho") + mes.optLong("particular"))
                + " · gastou " + Api.brl(mes.optLong("custo")));

        // meta do mês
        long meta = configCent("meta_mes_cent");
        if (meta > 0) {
            LinearLayout mc = card();
            long ganhouMes = mes.optLong("ganho") + mes.optLong("particular");
            int pct = (int) Math.min(100, ganhouMes * 100 / Math.max(1, meta));
            cardTxt(mc, "🎯 Meta do mês: " + Api.brl(ganhouMes) + " de " + Api.brl(meta)
                + (valoresOcultos() ? "" : " (" + pct + "%)"), 16, true, textColor());
            ProgressBar pb = new ProgressBar(this, null, android.R.attr.progressBarStyleHorizontal);
            pb.setMax(1000); pb.setProgress(pct * 10);
            pb.setProgressTintList(ColorStateList.valueOf(verdeBtn()));
            pb.setProgressBackgroundTintList(ColorStateList.valueOf(surfaceMuted()));
            LinearLayout.LayoutParams plp = new LinearLayout.LayoutParams(-1, dp(14));
            plp.topMargin = dp(6); pb.setLayoutParams(plp); mc.addView(pb);
            if (ganhouMes < meta)
                cardTxt(mc, "Faltam " + Api.brl(meta - ganhouMes) + " p/ bater a meta.",
                    14.5f, false, muted());
        }

        secao("✏️", "Anotar agora");
        linhaAtalhos(new Object[][]{
            {"💰", "Ganho", Color.parseColor("#16A34A"), (View.OnClickListener) v -> abrirForm(semVinculo() ? PessoalDb.TIPO_PARTICULAR : PessoalDb.TIPO_GANHO, 0)},
            {"🛵", "Particular", Color.parseColor("#2563EB"), (View.OnClickListener) v -> abrirForm(PessoalDb.TIPO_PARTICULAR, 0)},
            {"🧾", "Custo", Color.parseColor("#DC2626"), (View.OnClickListener) v -> abrirForm(PessoalDb.TIPO_CUSTO, 0)}});
        linhaAtalhos(new Object[][]{
            {"⛽", "Combustível", Color.parseColor("#D97706"), (View.OnClickListener) v -> { abastEditId = 0; render(S_COMBUSTIVEL); }},
            {"📋", "Lançamentos", Color.parseColor("#9333EA"), (View.OnClickListener) v -> render(S_PESSOAL_LISTA)},
            {"💾", "Backup", Color.parseColor("#0891B2"), (View.OnClickListener) v -> render(S_BACKUP)}});

        // período dos gráficos/resumo
        String[] periodos = {"hoje", "semana", "mes", "tudo"};
        String[] rotulosP = {"Hoje", "Semana", "Mês", "Tudo"};
        int selP = 2;
        for (int i = 0; i < periodos.length; i++) if (periodos[i].equals(pessoalPeriodo)) selP = i;
        secao("📊", "Resumo do período");
        chipRow(rotulosP, selP, i -> { pessoalPeriodo = periodos[i]; rerender(); });
        JSONObject per = pessoal.resumo(pessoalPeriodo);
        long receitas = per.optLong("ganho") + per.optLong("particular");
        long custos = per.optLong("custo");
        int entregas = per.optInt("entregas");
        LinearLayout rc = card();
        linhaInfo(rc, "💰", "Ganhou", Api.brl(receitas) + "  ·  empresa "
            + Api.brl(per.optLong("ganho")) + " · particular " + Api.brl(per.optLong("particular")), "#16A34A");
        linhaInfo(rc, "🧾", "Gastou", Api.brl(custos), "#DC2626");
        linhaInfo(rc, "👛", "Sobrou", Api.brl(receitas - custos),
            valoresOcultos() ? "#475569" : receitas - custos >= 0 ? "#16A34A" : "#DC2626");
        if (entregas > 0)
            cardTxt(rc, entregas + " entrega(s) · média " + Api.brl(receitas / entregas)
                + " por entrega", 15.5f, false, textColor());
        if (per.optDouble("km") > 0)
            cardTxt(rc, "Km anotados: " + fmtNum(per.optDouble("km"), 1) + " km",
                15.5f, false, textColor());
        double[] consumo = pessoal.consumoResumo();
        if (consumo[0] > 0)
            cardTxt(rc, "⛽ Consumo médio " + fmtNum(consumo[0], 1) + " km/litro · custo "
                + Api.brl(Math.round(consumo[2])) + " por km", 15.5f, false, textColor());

        if (pessoal.totalLancamentos() == 0) {
            emptyState(semVinculo()
                ? "Nada anotado ainda. Anote uma corrida particular ou um custo "
                    + "(ex.: combustível) e os gráficos aparecem aqui."
                : "Nada anotado ainda. Anote um ganho, uma entrega particular "
                    + "ou um custo (ex.: combustível) e os gráficos aparecem aqui. "
                    + "Quando concluir uma corrida da loja com valor informado, "
                    + "o ganho entra aqui sozinho, como \"a receber\".");
        } else {
            // gráfico de barras: últimos 7 dias
            secao("📈", "Últimos 7 dias");
            LinearLayout gc = card();
            String[] rot = new String[7];
            long[][] serie = pessoal.serieDias(7, rot);
            Graficos.Barras barras = new Graficos.Barras(this, serie, rot,
                verde(), vermelho(), textColor(), muted(), border());
            barras.setLayoutParams(new LinearLayout.LayoutParams(-1, dp(205)));
            gc.addView(barras);
            cardTxt(gc, "Verde: ganhou · Vermelho: gastou. Toque num dia p/ ver os valores.",
                13.5f, false, muted());
            // rosca de custos do período
            java.util.List<Object[]> porCat = pessoal.custosPorCategoria(pessoalPeriodo);
            if (!porCat.isEmpty()) {
                secao("🍩", "Para onde foi o dinheiro");
                LinearLayout dc = card();
                int n = Math.min(porCat.size(), 6);
                String[] nomes = new String[n]; long[] vals = new long[n];
                for (int i = 0; i < n; i++) {
                    nomes[i] = String.valueOf(porCat.get(i)[0]);
                    vals[i] = (Long) porCat.get(i)[1];
                }
                int[] cores = {vermelho(), amarelo(), azul(), accent(), verde(), muted()};
                Graficos.Rosca rosca = new Graficos.Rosca(this, nomes, vals, cores,
                    textColor(), muted(), border());
                rosca.setLayoutParams(new LinearLayout.LayoutParams(-1, dp(195)));
                dc.addView(rosca);
                cardTxt(dc, "Toque numa fatia ou na legenda p/ ver o valor.",
                    13.5f, false, muted());
            }
            // linha do saldo acumulado (14 dias)
            secao("💰", "Seu saldo acumulado");
            LinearLayout lc = card();
            Graficos.Linha linha = new Graficos.Linha(this, pessoal.saldoAcumulado(14),
                azul(), textColor(), muted(), border());
            linha.setLayoutParams(new LinearLayout.LayoutParams(-1, dp(185)));
            lc.addView(linha);
            cardTxt(lc, "Ganhos menos custos, dia a dia. Toque p/ ver o saldo de um dia.",
                13.5f, false, muted());
            // últimos lançamentos
            secao("🧾", "Últimos lançamentos");
            for (PessoalDb.Lanc l : pessoal.listar("", 5)) itemLancCard(l);
            btnOutline("Ver todos os lançamentos", v -> render(S_PESSOAL_LISTA));
        }

        // ajustes pessoais
        secao("⚙️", "Ajustes do Meu bolso");
        label("Meta de ganhos do mês (R$, opcional)");
        EditText metaIn = input("Ex.: 3000,00", centParaTexto(meta),
            InputType.TYPE_CLASS_NUMBER | InputType.TYPE_NUMBER_FLAG_DECIMAL);
        olhinhoCampo(metaIn);
        EditText padraoIn = null;
        if (!semVinculo()) {
            label("Ganho padrão por entrega da empresa (R$, opcional)");
            padraoIn = input("Ex.: 8,00", centParaTexto(configCent("ganho_padrao_cent")),
                InputType.TYPE_CLASS_NUMBER | InputType.TYPE_NUMBER_FLAG_DECIMAL);
            olhinhoCampo(padraoIn);
        }
        final EditText padraoFinal = padraoIn;
        btnOutline("Salvar ajustes", v -> {
            long m = parseReais(metaIn.getText().toString());
            pessoal.salvarConfig("meta_mes_cent", String.valueOf(m == Long.MIN_VALUE ? 0 : Math.max(0, m)));
            if (padraoFinal != null) {
                long g = parseReais(padraoFinal.getText().toString());
                pessoal.salvarConfig("ganho_padrao_cent", String.valueOf(g == Long.MIN_VALUE ? 0 : Math.max(0, g)));
            }
            toast("Ajustes salvos neste aparelho."); rerender();
        });
        sub("Estes ajustes também ficam só neste aparelho e entram no backup.");
    }

    void telaPessoalForm() {
        boolean editando = pessoalEditId > 0;
        cabecalho("✏️", editando ? "Editar lançamento" : "Anotar no Meu bolso", "Ganho, particular, custo ou combustível.", "#9333EA");
        // sem vínculo, lançamento novo é particular/custo (editar antigo mantém o tipo)
        boolean soPessoal = semVinculo() && !editando;
        if (soPessoal && PessoalDb.TIPO_GANHO.equals(formTipo)) formTipo = PessoalDb.TIPO_PARTICULAR;
        String[] tipos = soPessoal
            ? new String[]{PessoalDb.TIPO_PARTICULAR, PessoalDb.TIPO_CUSTO}
            : new String[]{PessoalDb.TIPO_GANHO, PessoalDb.TIPO_PARTICULAR, PessoalDb.TIPO_CUSTO};
        String[] rotulos = soPessoal
            ? new String[]{"Particular", "Custo"}
            : new String[]{"Ganho empresa", "Particular", "Custo"};
        int sel = 0;
        for (int i = 0; i < tipos.length; i++) if (tipos[i].equals(formTipo)) sel = i;
        label("Tipo");
        final EditText[] campos = new EditText[4];
        final CheckBox[] recebidoBox = new CheckBox[1];
        chipRow(rotulos, sel, i -> {
            capturarForm(campos, recebidoBox);
            formTipo = tipos[i];
            formCategoria = categoriasDoTipo(formTipo)[0];
            rerender();
        });
        label("Categoria");
        String[] cats = categoriasDoTipo(formTipo);
        int selCat = 0;
        for (int i = 0; i < cats.length; i++) if (cats[i].equals(formCategoria)) selCat = i;
        // categorias em linhas de 2 (nomes longos cabem no celular)
        for (int inicio = 0; inicio < cats.length; inicio += 2) {
            int fim = Math.min(cats.length, inicio + 2);
            String[] parte = new String[fim - inicio];
            System.arraycopy(cats, inicio, parte, 0, fim - inicio);
            final int base = inicio;
            chipRow(parte, selCat >= inicio && selCat < fim ? selCat - inicio : -1, i -> {
                capturarForm(campos, recebidoBox);
                formCategoria = cats[base + i];
                rerender();
            });
        }
        boolean custo = PessoalDb.TIPO_CUSTO.equals(formTipo);
        label("Valor (R$)");
        campos[0] = input("Ex.: 25,00", formValor,
            InputType.TYPE_CLASS_NUMBER | InputType.TYPE_NUMBER_FLAG_DECIMAL);
        campos[0].setTextSize(22); olhinhoCampo(campos[0]);
        label("Data");
        campos[1] = inputText("DD/MM/AAAA", formData);
        label(custo ? "Descrição (ex.: troca de óleo)"
            : PessoalDb.TIPO_PARTICULAR.equals(formTipo)
                ? "Cliente / descrição (ex.: entrega p/ Maria)"
                : "Descrição (ex.: entrega pedido 123)");
        campos[2] = inputText("Opcional", formDescricao);
        label("Km rodados (opcional)");
        campos[3] = input("Ex.: 12,5", formKm,
            InputType.TYPE_CLASS_NUMBER | InputType.TYPE_NUMBER_FLAG_DECIMAL);
        CheckBox recebido = new CheckBox(this);
        recebido.setText(custo ? "Já paguei" : "Já recebi");
        recebido.setChecked(formRecebido);
        recebido.setTextSize(17); recebido.setTextColor(textColor());
        recebido.setButtonTintList(ColorStateList.valueOf(accent()));
        recebido.setMinHeight(dp(52));
        content.addView(recebido);
        recebidoBox[0] = recebido;
        if (!erroTela.isEmpty()) txt(erroTxt(), 17, true, vermelho());
        btnPrimary(editando ? "Salvar alterações" : "Salvar no Meu bolso", v -> {
            capturarForm(campos, recebidoBox);
            long valor = parseReais(formValor);
            if (valor == Long.MIN_VALUE || valor <= 0) {
                erroTela = "Informe um valor maior que zero."; rerender(); return;
            }
            String data = PessoalDb.parseData(formData);
            if (data == null) {
                erroTela = "Data inválida. Use DD/MM/AAAA."; rerender(); return;
            }
            double km = parseDecimal(formKm);
            PessoalDb.Lanc l = new PessoalDb.Lanc();
            l.id = pessoalEditId; l.tipo = formTipo; l.categoria = formCategoria;
            l.descricao = formDescricao.trim(); l.valorCent = valor; l.data = data;
            l.km = Double.isNaN(km) || km < 0 ? 0 : km; l.recebido = formRecebido;
            if (editando) {
                PessoalDb.Lanc antigo = pessoal.porId(pessoalEditId);
                if (antigo != null) l.ref = antigo.ref; // mantém vínculo (ex.: vale/corrida)
            }
            pessoal.salvar(l);
            pessoalEditId = 0; erroTela = "";
            aviso = "Salvo no Meu bolso (só neste aparelho).";
            render(S_PESSOAL);
        });
        if (editando) btn("Excluir lançamento", vermelhoBtn(), v ->
            confirm("Excluir lançamento?", "Isso apaga só do seu aparelho.", "Excluir",
                () -> { pessoal.excluir(pessoalEditId); pessoalEditId = 0; render(S_PESSOAL); }));
        btnOutline("Voltar", v -> render(S_PESSOAL));
    }
    void capturarForm(EditText[] campos, CheckBox[] recebidoBox) {
        if (campos[0] != null) formValor = campos[0].getText().toString();
        if (campos[1] != null) formData = campos[1].getText().toString();
        if (campos[2] != null) formDescricao = campos[2].getText().toString();
        if (campos[3] != null) formKm = campos[3].getText().toString();
        if (recebidoBox[0] != null) formRecebido = recebidoBox[0].isChecked();
    }

    void telaPessoalLista() {
        cabecalho("🧾", "Lançamentos", "Toque num lançamento para marcar, editar ou excluir.", "#9333EA");
        String[] filtros = {"", PessoalDb.TIPO_GANHO, PessoalDb.TIPO_PARTICULAR,
            PessoalDb.TIPO_CUSTO, "a_receber"};
        String[] rotulos = {"Todos", "Empresa", "Particular", "Custos", "A receber"};
        int sel = 0;
        for (int i = 0; i < filtros.length; i++)
            if (filtros[i].equals(pessoalFiltroLista)) sel = i;
        chipRow(rotulos, sel, i -> { pessoalFiltroLista = filtros[i]; rerender(); });
        if (semVinculo())
            rowBtns("＋ Particular", v -> abrirForm(PessoalDb.TIPO_PARTICULAR, 0),
                "＋ Custo", v -> abrirForm(PessoalDb.TIPO_CUSTO, 0));
        else {
            rowBtns("＋ Ganho", v -> abrirForm(PessoalDb.TIPO_GANHO, 0),
                "＋ Particular", v -> abrirForm(PessoalDb.TIPO_PARTICULAR, 0));
            btnOutline("＋ Custo", v -> abrirForm(PessoalDb.TIPO_CUSTO, 0));
        }
        java.util.List<PessoalDb.Lanc> lista = pessoal.listar(pessoalFiltroLista, 200);
        if (lista.isEmpty()) {
            emptyState("Nenhum lançamento aqui ainda.");
        } else {
            long total = 0;
            for (PessoalDb.Lanc l : lista)
                total += PessoalDb.TIPO_CUSTO.equals(l.tipo) ? -l.valorCent : l.valorCent;
            txt(lista.size() + " lançamento(s) · saldo da lista " + Api.brl(total),
                16, true, corSaldo(total));
            for (PessoalDb.Lanc l : lista) itemLancCard(l);
        }
        btnOutline("Voltar ao Meu bolso", v -> render(S_PESSOAL));
    }

    void telaCombustivel() {
        cabecalho("⛽", "Combustível e consumo", "Anote cada abastecimento com o km do painel. Consumo entre tanques cheios.", "#D97706");
        double[] consumo = pessoal.consumoResumo();
        LinearLayout r = linhaCards();
        miniCard(r, "Consumo médio",
            consumo[0] > 0 ? fmtNum(consumo[0], 1) + " km/l" : "—",
            consumo[0] > 0 ? verde() : muted(),
            consumo[1] > 0 ? "último tanque " + fmtNum(consumo[1], 1) + " km/l"
                : "complete o tanque 2x p/ medir");
        miniCard(r, "Custo por km",
            consumo[2] > 0 ? Api.brl(Math.round(consumo[2])) : "—",
            consumo[2] > 0 ? amarelo() : muted(),
            consumo[4] > 0 ? "litro a " + Api.brl(Math.round(consumo[4])) : "");
        LinearLayout r2 = linhaCards();
        miniCard(r2, "Gasto no mês", Api.brl(Math.round(consumo[3])), vermelho(),
            "só abastecimentos anotados");
        double kmMes = pessoal.resumo("mes").optDouble("km");
        miniCard(r2, "Km anotados no mês", kmMes > 0 ? fmtNum(kmMes, 0) + " km" : "—",
            textColor(), consumo[2] > 0 && kmMes > 0
                ? "custo estimado " + Api.brl(Math.round(consumo[2] * kmMes)) : "");

        txt(abastEditId > 0 ? "Editar abastecimento" : "Novo abastecimento", 20, true, textColor());
        if (abData.isEmpty()) abData = PessoalDb.dataBr(PessoalDb.hoje());
        label("Data");
        EditText data = inputText("DD/MM/AAAA", abData);
        label("Km no painel (odômetro)");
        EditText odo = input("Ex.: 45230", abOdometro,
            InputType.TYPE_CLASS_NUMBER | InputType.TYPE_NUMBER_FLAG_DECIMAL);
        label("Litros colocados");
        EditText litros = input("Ex.: 8,5", abLitros,
            InputType.TYPE_CLASS_NUMBER | InputType.TYPE_NUMBER_FLAG_DECIMAL);
        label("Valor total pago (R$)");
        EditText valor = input("Ex.: 50,00", abValor,
            InputType.TYPE_CLASS_NUMBER | InputType.TYPE_NUMBER_FLAG_DECIMAL);
        olhinhoCampo(valor);
        CheckBox cheio = new CheckBox(this);
        cheio.setText("Completei o tanque");
        cheio.setChecked(abTanqueCheio);
        cheio.setTextSize(17); cheio.setTextColor(textColor());
        cheio.setButtonTintList(ColorStateList.valueOf(accent()));
        cheio.setMinHeight(dp(52));
        content.addView(cheio);
        label("Posto / observação (opcional)");
        EditText obs = inputText("Opcional", abObs);
        if (!erroTela.isEmpty()) txt(erroTxt(), 17, true, vermelho());
        btnPrimary("Salvar abastecimento", v -> {
            String d = PessoalDb.parseData(data.getText().toString());
            double o = parseDecimal(odo.getText().toString());
            double li = parseDecimal(litros.getText().toString());
            long va = parseReais(valor.getText().toString());
            if (d == null || Double.isNaN(o) || o <= 0 || Double.isNaN(li) || li <= 0
                    || va == Long.MIN_VALUE || va <= 0) {
                erroTela = "Preencha data, km do painel, litros e valor pago.";
                abData = data.getText().toString(); abOdometro = odo.getText().toString();
                abLitros = litros.getText().toString(); abValor = valor.getText().toString();
                abObs = obs.getText().toString(); abTanqueCheio = cheio.isChecked();
                rerender(); return;
            }
            PessoalDb.Abast a = new PessoalDb.Abast();
            a.id = abastEditId; a.data = d; a.odometroKm = o; a.litros = li;
            a.valorCent = va; a.tanqueCheio = cheio.isChecked();
            a.obs = obs.getText().toString().trim();
            long abastId = pessoal.salvarAbast(a);
            // abastecimento também é custo do bolso (uma vez só, pelo ref)
            PessoalDb.Lanc custo = new PessoalDb.Lanc();
            custo.tipo = PessoalDb.TIPO_CUSTO; custo.categoria = "Combustível";
            custo.descricao = "Abastecimento " + fmtNum(li, 1) + " L"
                + (a.obs.isEmpty() ? "" : " · " + a.obs);
            custo.valorCent = va; custo.data = d; custo.recebido = true;
            custo.ref = "abast:id:" + abastId;
            pessoal.upsertPorRef(custo);
            abastEditId = 0; abData = ""; abOdometro = ""; abLitros = "";
            abValor = ""; abObs = ""; abTanqueCheio = true; erroTela = "";
            aviso = "Abastecimento salvo. Litro saiu a "
                + Api.brl(Math.round(va / li)) + ".";
            rerender();
        });
        if (abastEditId > 0) btnOutline("Cancelar edição", v -> {
            abastEditId = 0; abData = ""; abOdometro = ""; abLitros = "";
            abValor = ""; abObs = ""; rerender();
        });

        // calculadora rápida
        secao("🧮", "Calculadora de consumo");
        sub("Sem anotar: informe km rodados e litros gastos.");
        label("Km rodados");
        EditText calcKm = input("Ex.: 220", "",
            InputType.TYPE_CLASS_NUMBER | InputType.TYPE_NUMBER_FLAG_DECIMAL);
        label("Litros gastos");
        EditText calcLitros = input("Ex.: 8", "",
            InputType.TYPE_CLASS_NUMBER | InputType.TYPE_NUMBER_FLAG_DECIMAL);
        label("Preço do litro (R$, opcional)");
        EditText calcPreco = input("Ex.: 5,89", consumo[4] > 0
            ? centParaTexto(Math.round(consumo[4])) : "",
            InputType.TYPE_CLASS_NUMBER | InputType.TYPE_NUMBER_FLAG_DECIMAL);
        olhinhoCampo(calcPreco);
        if (!calcResultado.isEmpty()) {
            LinearLayout cc = card();
            cardTxt(cc, Api.mascararTexto(this, calcResultado), 18, true, verde());
        }
        btnOutline("Calcular km/litro e custo por km", v -> {
            double km = parseDecimal(calcKm.getText().toString());
            double li = parseDecimal(calcLitros.getText().toString());
            long preco = parseReais(calcPreco.getText().toString());
            if (Double.isNaN(km) || km <= 0 || Double.isNaN(li) || li <= 0) {
                calcResultado = "Informe km rodados e litros gastos.";
            } else {
                double kml = km / li;
                calcResultado = "Consumo: " + fmtNum(kml, 1) + " km/litro";
                if (preco != Long.MIN_VALUE && preco > 0)
                    calcResultado += "\nCusto: " + Api.brl(Math.round(preco / kml))
                        + " por km · viagem de " + fmtNum(km, 0) + " km = "
                        + Api.brl(Math.round(preco * li));
            }
            rerender();
        });

        java.util.List<PessoalDb.Abast> lista = pessoal.abastecimentos();
        if (!lista.isEmpty()) {
            secao("⛽", "Histórico de abastecimentos");
            for (int i = lista.size() - 1; i >= 0; i--) {
                PessoalDb.Abast a = lista.get(i);
                LinearLayout c = card();
                cardTxt(c, PessoalDb.dataBr(a.data) + " · " + fmtNum(a.litros, 2) + " L · "
                    + Api.brl(a.valorCent), 17, true, textColor());
                cardTxt(c, "Painel " + fmtNum(a.odometroKm, 0) + " km"
                    + (a.tanqueCheio ? " · tanque cheio" : " · parcial")
                    + " · litro " + Api.brl(Math.round(a.valorCent / a.litros))
                    + (a.obs != null && !a.obs.isEmpty() ? "\n" + a.obs : ""),
                    14.5f, false, muted());
                if (a.kmPorLitro > 0)
                    cardTxt(c, "⛽ Neste tanque: " + fmtNum(a.kmPorLitro, 1) + " km/litro",
                        16, true, verde());
                final PessoalDb.Abast alvo = a;
                c.setOnClickListener(v -> new AlertDialog.Builder(this)
                    .setTitle("Abastecimento de " + PessoalDb.dataBr(alvo.data))
                    .setItems(new String[]{"Editar", "Excluir"}, (d, w) -> {
                        if (w == 0) {
                            abastEditId = alvo.id; abData = PessoalDb.dataBr(alvo.data);
                            abOdometro = fmtNum(alvo.odometroKm, 0);
                            abLitros = fmtNum(alvo.litros, 2);
                            abValor = centParaTexto(alvo.valorCent);
                            abObs = alvo.obs == null ? "" : alvo.obs;
                            abTanqueCheio = alvo.tanqueCheio;
                            rerender();
                        } else confirm("Excluir abastecimento?",
                            "Apaga do aparelho e o custo de combustível ligado a ele.",
                            "Excluir", () -> {
                                pessoal.excluirAbast(alvo.id);
                                pessoal.excluirPorRef("abast:id:" + alvo.id);
                                rerender();
                            });
                    }).show());
            }
        }
        btnOutline("Voltar ao Meu bolso", v -> render(S_PESSOAL));
    }

    // ---------- backup do Meu bolso ----------
    void telaBackupPessoal() {
        cabecalho("💾", "Backup do Meu bolso", "Seus lançamentos: " + pessoal.totalLancamentos() + ". Guarde uma cópia para não perder.", "#2563EB");
        // ---- conta Google vinculada (OAuth no navegador + Drive) ----
        LinearLayout g = card();
        cardTxt(g, "☁️ Conta Google e Drive", 18, true, textColor());
        if (BackupGoogle.vinculado(this)) {
            String quem = BackupGoogle.email(this);
            if (quem.isEmpty()) quem = BackupGoogle.nome(this);
            cardTxt(g, "✅ Vinculada" + (quem.isEmpty() ? "" : ": " + quem),
                16.5f, true, verde());
            cardTxt(g, "O backup fica na pasta oculta do app no seu Drive "
                + "(só este app enxerga). O acesso fica guardado só neste "
                + "aparelho, criptografado — nada vai p/ a loja.",
                15, false, muted());
        } else {
            cardTxt(g, "Vincule sua conta Google p/ salvar e restaurar o "
                + "Meu bolso direto no seu Drive, sem escolher arquivo. "
                + "Abre a janela do Google p/ você entrar e autorizar.",
                15.5f, false, textColor());
            if (!BackupGoogle.configurado(this))
                cardTxt(g, "⚠️ Falta o Client ID do Google (cadastro do "
                    + "desenvolvedor). Configure abaixo ou peça à central — "
                    + "enquanto isso, exportar/importar arquivo funciona igual.",
                    15, false, amarelo());
        }
        if (!erroTela.isEmpty()) txt(erroTxt(), 16, true, vermelho());
        if (BackupGoogle.vinculado(this)) {
            btnPrimary(carregando ? "Salvando no Drive…" : "☁️ Salvar no Google Drive agora",
                v -> salvarDriveGoogle());
            btnOutline("⬇ Restaurar do Google Drive", v -> restaurarDriveGoogle());
            btnOutline("Desvincular conta Google", v -> confirm(
                "Desvincular conta Google?",
                "O app perde o acesso ao Drive neste aparelho. O backup que "
                    + "já está no seu Drive continua lá.",
                "Desvincular", () -> {
                    carregando = true; rerender();
                    exec.execute(() -> {
                        BackupGoogle.desvincular(this);
                        ui.post(() -> {
                            carregando = false;
                            aviso = "Conta Google desvinculada.";
                            render(S_BACKUP);
                        });
                    });
                }));
        } else {
            btnPrimary("🔐 Vincular conta Google", v -> vincularGoogle());
        }
        // Client ID configurável (desenvolvedor/central); fica no aparelho
        label("Client ID do Google (configuração)");
        EditText gid = inputText("ex.: 1234567890-abc.apps.googleusercontent.com",
            BackupGoogle.clientId(this));
        gid.setTextSize(14);
        btnOutline("Salvar Client ID", v -> {
            BackupGoogle.definirClientId(this, gid.getText().toString());
            aviso = BackupGoogle.configurado(this)
                ? "Client ID salvo. Agora toque em Vincular conta Google."
                : "Client ID apagado.";
            render(S_BACKUP);
        });
        LinearLayout g2 = card();
        cardTxt(g2, "📁 Sem vincular: arquivo no Drive", 17, true, textColor());
        cardTxt(g2, "Toque em \"Exportar backup\" e escolha a pasta do Google Drive "
            + "no seletor do Android — o arquivo fica na sua conta Google. "
            + "P/ restaurar, \"Importar backup\" e escolha o mesmo arquivo no Drive.",
            15.5f, false, textColor());
        cardTxt(g2, "Além disso, o backup automático do Android (se ligado nos "
            + "Ajustes do celular, na sua conta Google) guarda só os dados do "
            + "Meu bolso — sua sessão da loja nunca entra no backup.",
            15.5f, false, muted());
        btnPrimary("⬆ Exportar backup (Drive / arquivo)", v -> exportarBackup("json"));
        btnOutline("⬇ Importar backup (Drive / arquivo)", v -> importarBackup());
        rowBtns("Enviar cópia", v -> compartilharBackup(),
            "Exportar planilha (CSV)", v -> exportarBackup("csv"));
        btnOutline("Abrir Ajustes do Android (backup da conta Google)", v -> {
            try { startActivity(new Intent(Settings.ACTION_SETTINGS)); }
            catch (Exception e) { toast("Abra Ajustes > Sistema > Backup no celular."); }
        });
        LinearLayout avisoCard = card();
        cardTxt(avisoCard, "⚠️ O arquivo de backup tem seus valores pessoais. "
            + "Guarde na sua conta e não envie p/ outras pessoas.", 15, false, amarelo());
        btnOutline("Voltar ao Meu bolso", v -> render(S_PESSOAL));
    }
    /** Abre a janela do Google (navegador/Custom Tab) p/ login+autorização. */
    void vincularGoogle() {
        if (!BackupGoogle.configurado(this)) {
            erroTela = "Falta o Client ID do Google. Configure no campo "
                + "abaixo ou peça à central/desenvolvedor.";
            rerender();
            return;
        }
        try {
            String url = BackupGoogle.urlAutorizacao(this);
            Intent i = new Intent(Intent.ACTION_VIEW, Uri.parse(url));
            // Custom Tab quando o navegador suporta (sem biblioteca):
            // extras padrão do protocolo; sem suporte, abre o navegador.
            i.putExtra("android.support.customtabs.extra.SESSION",
                (android.os.Bundle) null);
            i.putExtra("android.support.customtabs.extra.TITLE_VISIBILITY", 1);
            startActivity(i);
            toast("Entre na sua conta Google e autorize o backup.");
        } catch (Exception e) {
            erroTela = "Não consegui abrir a janela do Google neste aparelho.";
            rerender();
        }
    }
    /** Retorno do navegador: troca o código por tokens e volta ao backup. */
    void concluirVinculoGoogle(Uri retorno) {
        carregando = true;
        exec.execute(() -> {
            String erro = null;
            try { BackupGoogle.concluirLogin(this, retorno); }
            catch (Exception e) { erro = e.getMessage(); }
            String erroFinal = erro;
            ui.post(() -> {
                carregando = false;
                if (erroFinal != null) {
                    erroTela = erroFinal;
                } else {
                    erroTela = "";
                    aviso = "Conta Google vinculada"
                        + (BackupGoogle.email(this).isEmpty() ? "."
                            : ": " + BackupGoogle.email(this) + ".");
                }
                render(S_BACKUP);
            });
        });
    }
    void salvarDriveGoogle() {
        if (carregando) return;
        carregando = true; erroTela = ""; rerender();
        exec.execute(() -> {
            String erro = null;
            try {
                BackupGoogle.salvarBackup(this,
                    pessoal.exportarJson().toString(2));
            } catch (Exception e) { erro = e.getMessage(); }
            String erroFinal = erro;
            ui.post(() -> {
                carregando = false;
                if (erroFinal != null) erroTela = erroFinal;
                else aviso = "Backup salvo no seu Google Drive.";
                render(S_BACKUP);
            });
        });
    }
    void restaurarDriveGoogle() {
        if (carregando) return;
        carregando = true; erroTela = ""; rerender();
        exec.execute(() -> {
            String erro = null; JSONObject json = null;
            try {
                String texto = BackupGoogle.lerBackup(this);
                if (texto == null || texto.trim().isEmpty())
                    throw new Exception("Ainda não há backup no seu Drive. "
                        + "Salve um primeiro.");
                int ini = texto.indexOf('{');
                if (ini > 0) texto = texto.substring(ini);
                json = new JSONObject(texto);
                if (!json.has("lancamentos"))
                    throw new Exception("O backup do Drive não é do Meu bolso.");
            } catch (Exception e) { erro = e.getMessage(); }
            String erroFinal = erro;
            JSONObject jsonFinal = json;
            ui.post(() -> {
                carregando = false;
                if (erroFinal != null) { erroTela = erroFinal; render(S_BACKUP); }
                else {
                    importPendente = jsonFinal;
                    int qtd = jsonFinal.optJSONArray("lancamentos") == null ? 0
                        : jsonFinal.optJSONArray("lancamentos").length();
                    render(S_BACKUP);
                    confirmarImportacao(qtd);
                }
            });
        });
    }
    void exportarBackup(String tipo) {
        exportTipoPendente = tipo;
        try {
            Intent i = new Intent(Intent.ACTION_CREATE_DOCUMENT);
            i.addCategory(Intent.CATEGORY_OPENABLE);
            i.setType("csv".equals(tipo) ? "text/csv" : "application/json");
            String data = PessoalDb.hoje().replace("-", "");
            i.putExtra(Intent.EXTRA_TITLE, "csv".equals(tipo)
                ? "meu-bolso-" + data + ".csv"
                : "master-entregas-meu-bolso-" + data + ".json");
            startActivityForResult(i, 2001);
        } catch (Exception e) {
            toast("Não consegui abrir o seletor de arquivos. Use \"Enviar cópia\".");
        }
    }
    void importarBackup() {
        try {
            Intent i = new Intent(Intent.ACTION_OPEN_DOCUMENT);
            i.addCategory(Intent.CATEGORY_OPENABLE);
            i.setType("*/*");
            i.putExtra(Intent.EXTRA_MIME_TYPES,
                new String[]{"application/json", "text/plain", "text/json"});
            startActivityForResult(i, 2002);
        } catch (Exception e) {
            toast("Não consegui abrir o seletor de arquivos neste aparelho.");
        }
    }
    void compartilharBackup() {
        try {
            String json = pessoal.exportarJson().toString(2);
            Intent i = new Intent(Intent.ACTION_SEND);
            i.setType("text/plain");
            i.putExtra(Intent.EXTRA_SUBJECT, "Backup Meu bolso — Master Entregas");
            i.putExtra(Intent.EXTRA_TEXT, json);
            startActivity(Intent.createChooser(i, "Enviar cópia do backup"));
        } catch (Exception e) { toast("Não consegui preparar a cópia."); }
    }
    void resultadoBackup(int req, int res, Intent data) {
        if (res != RESULT_OK || data == null || data.getData() == null) return;
        Uri uri = data.getData();
        exec.execute(() -> {
            try {
                if (req == 2001) {
                    String conteudo = "csv".equals(exportTipoPendente)
                        ? pessoal.exportarCsv() : pessoal.exportarJson().toString(2);
                    OutputStream out = getContentResolver().openOutputStream(uri, "wt");
                    if (out == null) throw new Exception("sem saída");
                    out.write(conteudo.getBytes("UTF-8"));
                    out.close();
                    ui.post(() -> toast("Backup salvo. Guarde bem esse arquivo."));
                } else {
                    InputStream in = getContentResolver().openInputStream(uri);
                    if (in == null) throw new Exception("sem entrada");
                    ByteArrayOutputStream buf = new ByteArrayOutputStream();
                    byte[] tmp = new byte[8192]; int n;
                    while ((n = in.read(tmp)) > 0) buf.write(tmp, 0, n);
                    in.close();
                    String texto = buf.toString("UTF-8").trim();
                    int ini = texto.indexOf('{');
                    if (ini > 0) texto = texto.substring(ini);
                    JSONObject json = new JSONObject(texto);
                    if (!json.has("lancamentos"))
                        throw new Exception("não é backup do Meu bolso");
                    importPendente = json;
                    int qtd = json.optJSONArray("lancamentos") == null ? 0
                        : json.optJSONArray("lancamentos").length();
                    ui.post(() -> confirmarImportacao(qtd));
                }
            } catch (Exception e) {
                ui.post(() -> toast(req == 2001
                    ? "Não consegui salvar o backup nesse lugar. Tente outra pasta."
                    : "Esse arquivo não parece um backup do Meu bolso."));
            }
        });
    }
    void confirmarImportacao(int qtd) {
        mostrarDialogo(new AlertDialog.Builder(this)
            .setTitle("Importar backup?")
            .setMessage("O arquivo tem " + qtd + " lançamento(s). \"Juntar\" soma ao que "
                + "já existe sem duplicar. \"Substituir tudo\" apaga o Meu bolso atual "
                + "deste aparelho e fica só o do arquivo.")
            .setPositiveButton("Juntar", (d, w) -> executarImportacao(false))
            .setNeutralButton("Substituir tudo", (d, w) ->
                confirm("Substituir tudo?", "Os dados atuais do Meu bolso neste "
                    + "aparelho serão apagados.", "Substituir",
                    () -> executarImportacao(true)))
            .setNegativeButton("Cancelar", (d, w) -> importPendente = null));
    }
    void executarImportacao(boolean substituir) {
        if (importPendente == null) return;
        try {
            int[] r = pessoal.importarJson(importPendente, substituir);
            importPendente = null;
            aviso = "Backup importado: " + r[0] + " lançamento(s) e "
                + r[1] + " abastecimento(s).";
            render(S_PESSOAL);
        } catch (Exception e) {
            toast("Não consegui importar esse backup.");
        }
    }


    // ================= Vale (adiantamento) =================
    // Contrato esperado do Painel (cliente tolerante enquanto a API nasce):
    //  Pedido: pelas mensagens — POST mensagens {tipo:"vale_pedido",
    //    valor_centavos, motivo, texto legível, event_id}. Se a config trouxer
    //    vale_ativo=true, o app também chama POST vale_pedir com os mesmos dados.
    //  Vale gerado no Financeiro chega por qualquer uma destas vias:
    //    valores {vales:[vale], vale_pendente:vale}, fila {vale|vale_pendente|vales},
    //    alertas {tipo:"vale_gerado", vale:{...}}, mensagens item {tipo:"vale", vale:{...}}.
    //  vale = {id, valor_centavos, situacao: solicitado|gerado|aguardando_aceite|
    //    aceito|pago|recusado|cancelado, desconto_centavos, parcelas, forma_pagamento,
    //    gerado_em, pago_em, motivo, comprovante:{codigo, forma, pago_em, texto, url},
    //    saldo_apos_centavos}
    //  Resposta: POST vale_responder {vale_id, acao:"aceitar"|"recusar", motivo?, event_id}
    //    (reserva: vale_aceitar/vale_recusar; sem rota, mensagem tipo vale_resposta).
    //  Aceito/pago entra no Meu bolso: +vale recebido e desconto como "a pagar",
    //  atualizando a receber/a pagar. Recusado/cancelado tira o que estava pendente.
    boolean valeAtivo() {
        return config == null || config.optBoolean("vale_ativo", true);
    }
    String valeId(JSONObject v) {
        return v == null ? "" : Api.first(v, "id", "vale_id", "codigo_vale");
    }
    long valeValorCent(JSONObject v) {
        long c = Api.centavos(v, "valor_centavos", "valor", "valor_vale", "quantia");
        return c == Long.MIN_VALUE ? 0 : c;
    }
    String valeStatus(JSONObject v) {
        String s = Api.first(v, "situacao", "status", "estado").toLowerCase(Locale.ROOT)
            .replace(" ", "_");
        if (s.isEmpty() && Api.obj(v, "comprovante") != null) s = "pago";
        return s;
    }
    boolean valePrecisaAceite(JSONObject v) {
        String s = valeStatus(v);
        return s.equals("gerado") || s.equals("aguardando_aceite")
            || s.equals("pendente_aceite") || s.equals("disponivel")
            || s.equals("aguardando_confirmacao");
    }
    boolean valePago(JSONObject v) {
        String s = valeStatus(v);
        return s.equals("pago") || s.equals("finalizado") || s.equals("concluido")
            || Api.obj(v, "comprovante") != null;
    }
    boolean valeEncerrado(JSONObject v) {
        String s = valeStatus(v);
        return s.equals("recusado") || s.equals("cancelado") || s.equals("expirado");
    }
    /** Guarda o vale mais relevante, avisa uma vez por mudança e sincroniza o bolso. */
    void registrarVale(JSONObject v, boolean abrirSePrecisar) {
        if (v == null || valeId(v).isEmpty() || valeValorCent(v) <= 0) return;
        String chave = valeId(v) + ":" + valeStatus(v);
        boolean novo = !chave.equals(prefs.getString("vale_visto", ""));
        valeAtual = v;
        prefs.edit().putString("vale_json", v.toString())
            .putString("vale_visto", chave).apply();
        sincronizarValePessoal(v);
        if (novo && valePrecisaAceite(v)) {
            notifyVale("Vale gerado pela loja",
                "Vale de " + Api.brl(valeValorCent(v)) + " aguardando seu aceite.");
            if (abrirSePrecisar && loggedIn() && corrida == null
                    && (screen.equals(S_INICIO) || screen.equals(S_GANHOS)
                        || screen.equals(S_CHAT) || screen.equals(S_PERFIL)))
                render(S_VALE);
            else if (screen.equals(S_INICIO) || screen.equals(S_CHAT)
                    || screen.equals(S_GANHOS) || screen.equals(S_PESSOAL)) rerender();
        } else if (novo && valePago(v)) {
            notifyVale("Vale pago", "Comprovante do vale de "
                + Api.brl(valeValorCent(v)) + " disponível no app.");
            if (screen.equals(S_VALE) || screen.equals(S_GANHOS)
                    || screen.equals(S_PESSOAL)) rerender();
        }
    }
    /** Procura vale em qualquer resposta (valores/fila/alerta/mensagem). */
    void extrairVale(JSONObject fonte, boolean abrirSePrecisar) {
        if (fonte == null) return;
        JSONObject v = Api.obj(fonte, "vale_pendente", "vale");
        if (v != null) { registrarVale(v, abrirSePrecisar); return; }
        JSONArray lista = Api.arr(fonte, "vales", "adiantamentos");
        if (lista == null) return;
        valesLista = lista;
        JSONObject escolhido = null;
        for (int i = 0; i < lista.length(); i++) {
            JSONObject item = lista.optJSONObject(i);
            if (item == null) continue;
            JSONObject dentro = Api.obj(item, "vale");
            if (dentro != null) item = dentro;
            if (valePrecisaAceite(item)) { escolhido = item; break; }
            if (escolhido == null) escolhido = item;
            sincronizarValePessoal(item);
        }
        if (escolhido != null) registrarVale(escolhido, abrirSePrecisar);
    }
    /** Vale no Meu bolso: recebido entra, desconto fica "a pagar" até descontar. */
    void sincronizarValePessoal(JSONObject v) {
        try {
            String id = valeId(v);
            long valor = valeValorCent(v);
            if (id.isEmpty() || valor <= 0) return;
            String refRecebido = "vale:" + id + ":recebido";
            String refDesconto = "vale:" + id + ":desconto";
            if (valeEncerrado(v)) {
                pessoal.excluirPorRef(refRecebido);
                pessoal.excluirPorRef(refDesconto);
                return;
            }
            boolean pago = valePago(v);
            boolean aceito = valeStatus(v).equals("aceito")
                || valeStatus(v).equals("aprovado") || pago;
            if (!aceito) return; // solicitado/gerado ainda não mexe no bolso
            long desconto = Api.centavos(v, "desconto_centavos", "desconto",
                "valor_desconto", "descontar_centavos");
            if (desconto == Long.MIN_VALUE || desconto <= 0) desconto = valor;
            String data = Api.first(v, "pago_em", "gerado_em", "created_at", "data");
            String dataIso = data.length() >= 10 ? PessoalDb.parseData(data.substring(0, 10)) : null;
            if (dataIso == null) dataIso = PessoalDb.hoje();
            PessoalDb.Lanc recebido = new PessoalDb.Lanc();
            recebido.tipo = PessoalDb.TIPO_GANHO;
            recebido.categoria = "Vale (adiantamento)";
            recebido.descricao = "Vale da loja" + (pago ? " recebido" : " aceito — aguardando pagamento");
            recebido.valorCent = valor; recebido.data = dataIso;
            PessoalDb.Lanc jaRecebido = pessoal.porRef(refRecebido);
            recebido.recebido = pago || (jaRecebido != null && jaRecebido.recebido);
            recebido.ref = refRecebido;
            pessoal.upsertPorRef(recebido);
            PessoalDb.Lanc desc = new PessoalDb.Lanc();
            desc.tipo = PessoalDb.TIPO_CUSTO;
            desc.categoria = "Desconto do vale";
            desc.descricao = "Desconto do vale nos próximos repasses";
            desc.valorCent = desconto; desc.data = dataIso;
            PessoalDb.Lanc jaDesconto = pessoal.porRef(refDesconto);
            desc.recebido = jaDesconto != null && jaDesconto.recebido; // já descontado não volta
            desc.ref = refDesconto;
            pessoal.upsertPorRef(desc);
        } catch (Exception ignored) {}
    }
    void bannerVale() {
        if (valeAtual == null || !valePrecisaAceite(valeAtual)) return;
        LinearLayout c = card();
        cardTxt(c, "💸 Vale de " + Api.brl(valeValorCent(valeAtual))
            + " aguardando seu aceite", 19, true, amarelo());
        cardTxt(c, "A loja gerou seu vale. Aceite p/ finalizar e receber, "
            + "ou recuse se não quiser.", 15.5f, false, textColor());
        btnPrimary("Ver vale e aceitar / recusar", v -> render(S_VALE));
    }
    // ---- Atualização do APK pelo próprio app ----
    // Aviso discreto quando o módulo tem versão nova; baixa do
    // Painel (já identificado com a loja) e instala por cima:
    // mesmo pacote/assinatura = dados, login e Meu bolso ficam.
    int apkVersionCodeAtual() {
        try { return getPackageManager().getPackageInfo(getPackageName(), 0).versionCode; }
        catch (Exception e) { return 0; }
    }
    /** "3.2.20" -> 3002020 (mesma derivação do build/módulo). */
    static int versaoParaCodigo(String versao) {
        if (versao == null) return 0;
        String[] partes = versao.trim().replaceAll("[^0-9.]", "").split("\\.");
        int[] n = {0, 0, 0};
        for (int i = 0; i < Math.min(3, partes.length); i++) {
            try { n[i] = Integer.parseInt(partes[i]); } catch (Exception ignored) {}
        }
        return n[0] * 1000000 + n[1] * 1000 + n[2];
    }
    /** Código da versão nova, venha como vier: campo de código, nome da
     *  versão do APK ou versão do módulo (APK = versão do módulo). Antes o
     *  app exigia disponivel=true + apk_version_code exatos e ignorava o
     *  resto — versão nova sem metadado completo nunca avisava. */
    int codigoAtualizacao(JSONObject a) {
        if (a == null) return 0;
        int codigo = Math.max(a.optInt("apk_version_code", 0),
            Math.max(a.optInt("versionCode", 0), a.optInt("version_code", 0)));
        if (codigo <= 0) {
            String v = Api.first(a, "apk_versao", "versionName", "versao", "version");
            if (v.isEmpty()) v = Api.first(a, "modulo_versao", "versao_modulo");
            codigo = versaoParaCodigo(v);
        }
        return codigo;
    }
    String versaoAtualizacao(JSONObject a) {
        String v = a == null ? ""
            : Api.first(a, "apk_versao", "versionName", "versao", "version",
                "modulo_versao", "versao_modulo");
        return v;
    }
    JSONObject objetoAtualizacao() {
        JSONObject a = Api.obj(config, "atualizacao_app", "atualizacao", "app_update");
        if (a != null) return a;
        // config antiga em cache pode ter a atualização na raiz aninhada
        JSONObject interna = Api.obj(config, "config", "configuracao");
        return interna == null ? null
            : Api.obj(interna, "atualizacao_app", "atualizacao", "app_update");
    }
    int codigoAtualizacaoDisponivel() {
        int codigo = codigoAtualizacao(objetoAtualizacao());
        return codigo > apkVersionCodeAtual() ? codigo : 0;
    }
    JSONObject apkAtualizacao() { return apkAtualizacao(false); }
    /** ignorarDepois=true no Perfil: lá o aviso fica sempre visível. */
    JSONObject apkAtualizacao(boolean ignorarDepois) {
        JSONObject a = objetoAtualizacao();
        int novo = codigoAtualizacao(a);
        if (a == null || novo <= apkVersionCodeAtual()) return null;
        // disponivel=false só bloqueia se não houver versão maior provada;
        // havendo código/versão maior que o instalado, avisa mesmo assim.
        if (!ignorarDepois
                && prefs.getInt("apk_update_dismissed_code", 0) == novo
                && System.currentTimeMillis() - prefs.getLong("apk_update_dismissed_at", 0)
                    < 24L * 60 * 60 * 1000) return null;
        return a;
    }
    void bannerAtualizacaoApp() { bannerAtualizacaoApp(false); }
    void bannerAtualizacaoApp(boolean noPerfil) {
        JSONObject a = apkAtualizacao(noPerfil);
        if (a == null) return;
        String versao = versaoAtualizacao(a);
        LinearLayout c = card();
        cardTxt(c, "⬆ Nova versão do app" + (versao.isEmpty() ? "" : ": " + versao)
            + " (você está na " + versaoApp() + ")", 16, true, accent());
        cardTxt(c, "Atualize sem perder seus dados nem o login.", 14.5f, false, muted());
        if (noPerfil) {
            btnPrimary("⬆ Atualizar agora", v -> baixarAtualizacaoApp());
        } else {
            rowBtns("Atualizar agora", v -> baixarAtualizacaoApp(),
                "Depois", v -> {
                    prefs.edit().putInt("apk_update_dismissed_code", codigoAtualizacao(a))
                        .putLong("apk_update_dismissed_at", System.currentTimeMillis()).apply();
                    rerender();
                });
        }
    }
    /** Botão manual no Perfil: força conferir a config agora. */
    void verificarAtualizacaoManual() {
        toast("Conferindo se há versão nova…");
        int antes = codigoAtualizacaoDisponivel();
        fetchConfig(() -> {
            if (codigoAtualizacaoDisponivel() > 0) {
                prefs.edit().remove("apk_update_dismissed_code").apply();
                aviso = "Tem versão nova do app. Toque em Atualizar agora.";
            } else aviso = "Você já está na versão mais nova (" + versaoApp() + ").";
            if (screen.equals(S_PERFIL) || screen.equals(S_INICIO)) rerender();
            else toast(aviso);
            aviso = "";
        });
    }
    void baixarAtualizacaoApp() {
        if (!getPackageManager().canRequestPackageInstalls()) {
            toast("Permita instalar apps por aqui e toque em Atualizar de novo.");
            try {
                startActivity(new Intent(Settings.ACTION_MANAGE_UNKNOWN_APP_SOURCES,
                    Uri.parse("package:" + getPackageName())));
            } catch (Exception e) { toast("Não consegui abrir a permissão de instalação."); }
            return;
        }
        ProgressBar barra = new ProgressBar(this, null, android.R.attr.progressBarStyleHorizontal);
        barra.setMax(100);
        AlertDialog dlg = new AlertDialog.Builder(this)
            .setTitle("Baixando atualização…").setView(barra).setCancelable(false).create();
        dlg.show();
        exec.execute(() -> {
            String erro = null;
            try {
                java.net.HttpURLConnection con = (java.net.HttpURLConnection)
                    new java.net.URL(api.url("baixar_apk")).openConnection();
                con.setConnectTimeout(20000); con.setReadTimeout(60000);
                if (con.getResponseCode() != 200) throw new Exception("download recusado");
                long total = con.getContentLengthLong();
                File destino = new File(getCacheDir(), "update.apk");
                InputStream in = con.getInputStream();
                java.io.FileOutputStream out = new java.io.FileOutputStream(destino);
                byte[] buf = new byte[16384]; long lido = 0; int n;
                while ((n = in.read(buf)) > 0) {
                    out.write(buf, 0, n); lido += n;
                    if (total > 0) {
                        int pct = (int) (lido * 100 / total);
                        ui.post(() -> barra.setProgress(pct));
                    }
                }
                out.close(); in.close(); con.disconnect();
                // Confere pacote, versão maior e mesma assinatura
                // antes de entregar ao instalador do Android.
                android.content.pm.PackageInfo novo = getPackageManager()
                    .getPackageArchiveInfo(destino.getAbsolutePath(),
                        PackageManager.GET_SIGNING_CERTIFICATES);
                android.content.pm.PackageInfo atual = getPackageManager()
                    .getPackageInfo(getPackageName(), PackageManager.GET_SIGNING_CERTIFICATES);
                if (novo == null || !getPackageName().equals(novo.packageName)
                        || novo.versionCode <= atual.versionCode)
                    throw new Exception("arquivo de atualização inválido");
                String assNovo = assinaturaApk(novo), assAtual = assinaturaApk(atual);
                if (assNovo.isEmpty() || !assNovo.equals(assAtual))
                    throw new Exception("assinatura diferente da instalada");
            } catch (Exception e) { erro = e.getMessage(); }
            String erroFinal = erro;
            ui.post(() -> {
                dlg.dismiss();
                if (erroFinal != null) {
                    toast("Não consegui baixar a atualização. Tente de novo com internet boa.");
                    return;
                }
                Uri uri = Uri.parse("content://br.com.painelmaster.entregador.apk/update.apk");
                Intent i = new Intent(Intent.ACTION_VIEW);
                i.setDataAndType(uri, "application/vnd.android.package-archive");
                i.addFlags(Intent.FLAG_GRANT_READ_URI_PERMISSION | Intent.FLAG_ACTIVITY_NEW_TASK);
                try { startActivity(i); }
                catch (Exception e) { toast("Não consegui abrir o instalador."); }
            });
        });
    }
    String assinaturaApk(android.content.pm.PackageInfo info) {
        try {
            android.content.pm.Signature[] sigs = info.signingInfo == null ? null
                : info.signingInfo.getApkContentsSigners();
            if (sigs == null || sigs.length == 0) return "";
            byte[] hash = java.security.MessageDigest.getInstance("SHA-256")
                .digest(sigs[0].toByteArray());
            StringBuilder sb = new StringBuilder();
            for (byte b : hash) sb.append(String.format(Locale.US, "%02x", b));
            return sb.toString();
        } catch (Exception e) { return ""; }
    }
    /** visivel=true só p/ copiar/enviar (ação explícita do entregador);
     *  na tela respeita o olhinho. */
    String comprovanteValeTexto(JSONObject v, boolean visivel) {
        JSONObject comp = Api.obj(v, "comprovante", "recibo");
        StringBuilder sb = new StringBuilder();
        sb.append("Comprovante de vale — ").append(brandName()).append('\n');
        sb.append("Valor: ").append(visivel
            ? Api.brlVisivel(valeValorCent(v)) : Api.brl(valeValorCent(v))).append('\n');
        String codigo = comp != null ? Api.first(comp, "codigo", "codigo_comprovante",
            "autenticacao", "id_transacao") : Api.first(v, "codigo_comprovante", "comprovante_codigo");
        if (!codigo.isEmpty()) sb.append("Código: ").append(codigo).append('\n');
        String forma = comp != null ? Api.first(comp, "forma", "forma_pagamento", "metodo") : "";
        if (forma.isEmpty()) forma = Api.first(v, "forma_pagamento", "forma", "metodo_pagamento");
        if (!forma.isEmpty()) sb.append("Forma: ").append(formaLabel(forma.toLowerCase(Locale.ROOT))).append('\n');
        String quando = comp != null ? Api.first(comp, "pago_em", "data", "quando") : "";
        if (quando.isEmpty()) quando = Api.first(v, "pago_em", "data_pagamento");
        if (!quando.isEmpty()) sb.append("Pago em: ").append(quando.replace("T", " ")).append('\n');
        long desconto = Api.centavos(v, "desconto_centavos", "desconto", "valor_desconto");
        if (desconto != Long.MIN_VALUE && desconto > 0)
            sb.append("Desconto nos próximos repasses: ").append(visivel
                ? Api.brlVisivel(desconto) : Api.brl(desconto)).append('\n');
        String parcelas = Api.first(v, "parcelas", "qtd_parcelas");
        if (!parcelas.isEmpty() && !parcelas.equals("1"))
            sb.append("Parcelas do desconto: ").append(parcelas).append('\n');
        if (comp != null) {
            String texto = Api.first(comp, "texto", "descricao", "mensagem");
            if (!texto.isEmpty()) sb.append(visivel
                ? texto : Api.mascararTexto(this, texto)).append('\n');
        }
        return sb.toString().trim();
    }
    void telaVale() {
        cabecalho("💸", "Vale", "Pedido, aceite e comprovante do vale da loja.", "#0891B2");
        JSONObject v = valeAtual;
        if (v == null) {
            emptyState("Nenhum vale por aqui. Você pode pedir um vale à loja "
                + "pelas mensagens.");
            if (valeAtivo()) btnPrimary("Pedir vale pelas mensagens", x -> render(S_VALE_PEDIR));
            btnOutline("Voltar", x -> render(loggedIn() ? S_GANHOS : S_LOGIN));
            return;
        }
        String status = valeStatus(v);
        LinearLayout c = card();
        cardTxt(c, Api.brl(valeValorCent(v)), 34, true, textColor());
        String rotulo = valePrecisaAceite(v) ? "⏳ Aguardando seu aceite"
            : valePago(v) ? "✅ Pago"
            : status.equals("solicitado") || status.equals("pedido")
                ? "📨 Pedido enviado — aguardando a loja gerar"
            : status.equals("aceito") || status.equals("aprovado")
                ? "✅ Aceito — aguardando pagamento da loja"
            : valeEncerrado(v) ? "Vale encerrado (" + status + ")"
            : "Situação: " + (status.isEmpty() ? "em andamento" : status);
        cardTxt(c, rotulo, 18, true,
            valePago(v) ? verde() : valePrecisaAceite(v) ? amarelo() : textColor());
        String motivo = Api.first(v, "motivo", "observacao", "descricao");
        if (!motivo.isEmpty()) cardTxt(c, "Motivo: " + motivo, 16, false, muted());
        String formaVale = Api.first(v, "forma_pagamento", "forma");
        if (formaVale.equalsIgnoreCase("pix")) {
            String chaveVale = Api.first(v, "pix_chave", "chave_pix");
            cardTxt(c, "💠 Pagamento por Pix"
                + (chaveVale.isEmpty() ? "" : " p/ " + chaveVale)
                + (Api.first(v, "pix_titular").isEmpty() ? ""
                    : " (" + Api.first(v, "pix_titular") + ")"),
                16, true, textColor());
        } else if (!formaVale.isEmpty()) {
            cardTxt(c, "💵 Pagamento em dinheiro (saldo em mãos)", 16, true, textColor());
        }
        String respostaLoja = Api.first(v, "resposta_texto", "resposta");
        if (!respostaLoja.isEmpty())
            cardTxt(c, "🏪 Resposta da loja: " + respostaLoja, 16, true, azul());
        long desconto = Api.centavos(v, "desconto_centavos", "desconto", "valor_desconto");
        if (desconto != Long.MIN_VALUE && desconto > 0)
            cardTxt(c, "Desconto nos próximos repasses: " + Api.brl(desconto),
                16, false, textColor());
        String parcelas = Api.first(v, "parcelas", "qtd_parcelas");
        if (!parcelas.isEmpty())
            cardTxt(c, "Parcelas do desconto: " + parcelas, 16, false, textColor());
        String gerado = Api.first(v, "gerado_em", "created_at", "data");
        if (!gerado.isEmpty())
            cardTxt(c, "Gerado em: " + gerado.replace("T", " "), 15, false, muted());
        long saldoApos = Api.centavos(v, "saldo_apos_centavos", "saldo_apos", "saldo_depois");
        if (saldoApos != Long.MIN_VALUE)
            cardTxt(c, "Seu saldo na loja após o vale: " + Api.brl(saldoApos),
                16, true, textColor());

        if (valePrecisaAceite(v)) {
            sub(Api.first(v, "forma_pagamento", "forma").equalsIgnoreCase("pix")
                ? "Confira se o Pix caiu na sua conta. Aceitando, você confirma "
                    + "o recebimento e a loja finaliza o vale."
                : "Confira o valor e o desconto. Aceitando, a loja finaliza o vale "
                    + "e o comprovante de pagamento aparece aqui.");
            btnGrande("✓ Aceitar vale de " + Api.brl(valeValorCent(v)), verdeBtn(),
                x -> responderVale(true));
            btn("Recusar vale", vermelhoBtn(), x -> {
                EditText motivoIn = new EditText(this);
                motivoIn.setHint("Motivo (opcional)");
                estilizarCampoDialog(motivoIn);
                mostrarDialogo(new AlertDialog.Builder(this).setTitle("Recusar este vale?")
                    .setMessage("A loja será avisada pelas mensagens.")
                    .setView(motivoIn)
                    .setPositiveButton("Recusar", (d, w) ->
                        responderValeMotivo(false, motivoIn.getText().toString().trim()))
                    .setNegativeButton("Voltar", null));
            });
        }
        if (valePago(v)) {
            LinearLayout comp = card();
            cardTxt(comp, "🧾 Comprovante de pagamento", 19, true, verde());
            TextView texto = cardTxt(comp, comprovanteValeTexto(v, false), 16, false, textColor());
            texto.setTextIsSelectable(true);
            String url = "";
            JSONObject compObj = Api.obj(v, "comprovante", "recibo");
            if (compObj != null) url = Api.first(compObj, "url", "link", "arquivo_url");
            if (url.isEmpty()) url = Api.first(v, "comprovante_url", "url_comprovante");
            final String urlFinal = url;
            rowBtns("Copiar comprovante", x -> {
                ClipboardManager cm = (ClipboardManager) getSystemService(CLIPBOARD_SERVICE);
                if (cm != null) cm.setPrimaryClip(
                    ClipData.newPlainText("Comprovante de vale", comprovanteValeTexto(v, true)));
                toast("Comprovante copiado.");
            }, "Enviar comprovante", x -> {
                Intent i = new Intent(Intent.ACTION_SEND);
                i.setType("text/plain");
                i.putExtra(Intent.EXTRA_SUBJECT, "Comprovante de vale");
                i.putExtra(Intent.EXTRA_TEXT, comprovanteValeTexto(v, true));
                try { startActivity(Intent.createChooser(i, "Enviar comprovante")); }
                catch (Exception e) { toast("Não consegui abrir o compartilhamento."); }
            });
            if (!urlFinal.isEmpty()) btnOutline("Abrir comprovante da loja", x -> {
                try { startActivity(new Intent(Intent.ACTION_VIEW, Uri.parse(urlFinal))); }
                catch (Exception e) { toast("Não consegui abrir o comprovante."); }
            });
        }
        // como o vale é pago (Pix/provedor vindo do Painel) + sua chave
        List<Pagamentos.Opcao> opcoesVale = Pagamentos.deFonte(v);
        for (Pagamentos.Opcao op : opcoesVale) {
            Pagamentos.completarPix(op, valeValorCent(v),
                Api.first(config, "cidade", "cidade_loja"));
            renderOpcaoPagamento(op, false);
        }
        if (!valeEncerrado(v)) renderChavePropria(false);
        if (valePago(v)) {
            if (prefs.getBoolean("vale_recebido_" + valeId(v), false)) {
                LinearLayout okCard = card();
                cardTxt(okCard, "✓ Recebimento do vale confirmado por você", 17, true, verde());
            } else {
                btnGreen("Confirmar que recebi o vale", x -> confirmarRecebimentoVale(v));
                sub("Confira se o valor caiu na sua conta antes de confirmar.");
            }
        }
        // impacto no gerenciador pessoal / saldos associados
        JSONObject res = pessoal.resumo("tudo");
        LinearLayout mb = card();
        cardTxt(mb, "💰 No seu Meu bolso", 17, true, textColor());
        if (valePago(v))
            cardTxt(mb, "Vale anotado como recebido e o desconto como \"a pagar\". "
                + "Quando a loja descontar no repasse, marque o desconto como pago "
                + "nos lançamentos.", 15.5f, false, textColor());
        else if (status.equals("aceito") || status.equals("aprovado"))
            cardTxt(mb, "Vale anotado como \"a receber\" até o pagamento cair.",
                15.5f, false, textColor());
        else
            cardTxt(mb, "Quando o vale for aceito e pago, ele entra aqui "
                + "automaticamente, atualizando seus saldos.", 15.5f, false, textColor());
        cardTxt(mb, "A receber: " + Api.brl(res.optLong("a_receber"))
            + " · A pagar: " + Api.brl(res.optLong("a_pagar")), 16, true, amarelo());
        btnOutline("Abrir Meu bolso", x -> render(S_PESSOAL));
        rowBtns("💬 Mensagens", x -> render(S_CHAT),
            "Atualizar", x -> { carregarValores(); toast("Atualizando…"); });
        if (valeAtivo()) btnOutline("Pedir outro vale", x -> render(S_VALE_PEDIR));
        btnOutline("Voltar", x -> render(S_GANHOS));
    }
    void responderVale(boolean aceitar) { responderValeMotivo(aceitar, ""); }
    void responderValeMotivo(boolean aceitar, String motivo) {
        if (valeAtual == null) return;
        final JSONObject v = valeAtual;
        JSONObject b = new JSONObject();
        try {
            b.put("vale_id", valeId(v));
            try { b.put("id", Long.parseLong(valeId(v))); } catch (Exception ignored) {}
            b.put("acao", aceitar ? "aceitar" : "recusar");
            b.put("aceito", aceitar);
            if (!motivo.isEmpty()) b.put("motivo", motivo);
            b.put("event_id", UUID.randomUUID().toString());
            b.put("occurred_at", nowIso());
        } catch (Exception ignored) {}
        carregando = true; toast(aceitar ? "Aceitando vale…" : "Recusando vale…");
        call("vale_responder", b, true, r -> {
            if (r.ok()) { aposResponderVale(r, aceitar, v); return; }
            if (r.code == 404 || r.code == 405 || r.code == 501) {
                // reserva 1: rota específica
                call(aceitar ? "vale_aceitar" : "vale_recusar", b, true, r2 -> {
                    if (r2.ok()) { aposResponderVale(r2, aceitar, v); return; }
                    if (r2.code == 404 || r2.code == 405 || r2.code == 501) {
                        // reserva 2: resposta pelas mensagens (loja finaliza por lá)
                        JSONObject msg = new JSONObject();
                        try {
                            msg.put("tipo", "vale_resposta");
                            msg.put("vale_id", valeId(v));
                            msg.put("acao", aceitar ? "aceitar" : "recusar");
                            msg.put("valor_centavos", valeValorCent(v));
                            if (!motivo.isEmpty()) msg.put("motivo", motivo);
                            msg.put("texto", (aceitar ? "✅ Aceito o vale de "
                                : "❌ Recuso o vale de ") + Api.brlVisivel(valeValorCent(v))
                                + (motivo.isEmpty() ? "." : ". Motivo: " + motivo));
                            msg.put("mensagem", msg.optString("texto"));
                            msg.put("event_id", UUID.randomUUID().toString());
                        } catch (Exception ignored) {}
                        call("mensagens", msg, true, r3 -> {
                            carregando = false;
                            if (r3.ok() || r3.code == 0) {
                                if (r3.code == 0) store.enqueue("mensagens", msg);
                                aviso = aceitar
                                    ? "Aceite enviado pelas mensagens. A loja finaliza e o comprovante aparece aqui."
                                    : "Recusa enviada pelas mensagens.";
                                // não finge finalização: status local só como enviado
                                try { v.put("situacao", aceitar ? "aceite_enviado" : "recusa_enviada"); }
                                catch (Exception ignored) {}
                                valeAtual = v;
                                prefs.edit().putString("vale_json", v.toString()).apply();
                                render(S_VALE);
                            } else { erroTela = r3.message(); rerender(); }
                        });
                    } else { carregando = false; erroTela = r2.message(); rerender(); }
                });
                return;
            }
            if (r.code == 0) {
                JSONObject msg = new JSONObject();
                try {
                    msg.put("tipo", "vale_resposta");
                    msg.put("vale_id", valeId(v));
                    msg.put("acao", aceitar ? "aceitar" : "recusar");
                    msg.put("valor_centavos", valeValorCent(v));
                    if (!motivo.isEmpty()) msg.put("motivo", motivo);
                    msg.put("texto", (aceitar ? "✅ Aceito o vale de "
                        : "❌ Recuso o vale de ") + Api.brlVisivel(valeValorCent(v))
                        + (motivo.isEmpty() ? "." : ". Motivo: " + motivo));
                    msg.put("mensagem", msg.optString("texto"));
                    msg.put("event_id", UUID.randomUUID().toString());
                } catch (Exception ignored) {}
                store.enqueue("mensagens", msg); updateOfflineBar();
                carregando = false;
                aviso = "Sem conexão: sua resposta foi registrada e será enviada em ordem.";
                rerender(); return;
            }
            carregando = false; erroTela = r.message(); rerender();
        });
    }
    void aposResponderVale(Api.Result r, boolean aceitar, JSONObject vAntigo) {
        carregando = false;
        JSONObject d = Api.data(r.json);
        JSONObject v = Api.obj(d, "vale", "vale_pendente");
        if (v == null && !valeId(d).isEmpty()) v = d;
        if (v == null) {
            // servidor confirmou sem devolver o vale: reflete a ação sem inventar pagamento
            v = vAntigo;
            try { v.put("situacao", aceitar ? "aceito" : "recusado"); } catch (Exception ignored) {}
        }
        valeAtual = v;
        prefs.edit().putString("vale_json", v.toString())
            .putString("vale_visto", valeId(v) + ":" + valeStatus(v)).apply();
        sincronizarValePessoal(v);
        aviso = aceitar
            ? (valePago(v) ? "Vale pago! Comprovante abaixo e valor já no seu Meu bolso."
                           : "Vale aceito. Quando a loja pagar, o comprovante aparece aqui.")
            : "Vale recusado. A loja foi avisada.";
        erroTela = "";
        carregarValores();
        render(S_VALE);
    }
    /** Entregador confirma que o vale caiu (rota vale_responder; reserva: mensagens). */
    void confirmarRecebimentoVale(final JSONObject v) {
        JSONObject b = new JSONObject();
        try {
            b.put("vale_id", valeId(v));
            try { b.put("id", Long.parseLong(valeId(v))); } catch (Exception ignored) {}
            b.put("acao", "confirmar_recebimento");
            b.put("valor_centavos", valeValorCent(v));
            b.put("event_id", UUID.randomUUID().toString());
            b.put("occurred_at", nowIso());
        } catch (Exception ignored) {}
        toast("Confirmando recebimento…");
        call("vale_responder", b, true, r -> {
            if (r.ok()) { marcarValeRecebido(v, "Recebimento do vale confirmado. Obrigado!"); return; }
            if (r.code == 404 || r.code == 405 || r.code == 501 || r.code == 0) {
                JSONObject msg = new JSONObject();
                String texto = "✅ Recebi o vale de " + Api.brlVisivel(valeValorCent(v)) + ".";
                try {
                    msg.put("tipo", "vale_recebimento_confirmado");
                    msg.put("vale_id", valeId(v));
                    msg.put("valor_centavos", valeValorCent(v));
                    msg.put("texto", texto); msg.put("mensagem", texto);
                    msg.put("event_id", UUID.randomUUID().toString());
                } catch (Exception ignored) {}
                if (r.code == 0) {
                    store.enqueue("mensagens", msg); updateOfflineBar();
                    marcarValeRecebido(v, "Sem conexão: confirmação registrada e será enviada em ordem.");
                    return;
                }
                call("mensagens", msg, true, r2 -> {
                    if (r2.ok() || r2.code == 0) {
                        if (r2.code == 0) { store.enqueue("mensagens", msg); updateOfflineBar(); }
                        marcarValeRecebido(v, "Recebimento do vale confirmado pelas mensagens.");
                    } else toast(r2.message());
                });
                return;
            }
            toast(r.message());
        });
    }
    void marcarValeRecebido(JSONObject v, String msg) {
        prefs.edit().putBoolean("vale_recebido_" + valeId(v), true).apply();
        try {
            PessoalDb.Lanc l = pessoal.porRef("vale:" + valeId(v) + ":recebido");
            if (l != null) pessoal.marcarRecebido(l.id, true);
        } catch (Exception ignored) {}
        aviso = msg;
        if (screen.equals(S_VALE) || screen.equals(S_GANHOS)) rerender(); else toast(msg);
    }
    /** Entregador confirma que um repasse caiu (rota confirmar_recebimento; reserva: mensagens). */
    void confirmarRecebimentoRepasse(final JSONObject repasse) {
        final String repId = Api.first(repasse, "id", "repasse_id", "pagamento_id");
        long valor = Api.centavos(repasse, "valor_centavos", "valor");
        JSONObject b = new JSONObject();
        try {
            b.put("tipo", "repasse");
            b.put("repasse_id", repId); b.put("pagamento_id", repId);
            if (valor != Long.MIN_VALUE) b.put("valor_centavos", valor);
            b.put("acao", "confirmar_recebimento");
            b.put("event_id", UUID.randomUUID().toString());
            b.put("occurred_at", nowIso());
        } catch (Exception ignored) {}
        toast("Confirmando recebimento…");
        call("confirmar_recebimento", b, true, r -> {
            if (r.ok()) { marcarRepasseRecebido(repId, "Recebimento do repasse confirmado."); return; }
            if (r.code == 404 || r.code == 405 || r.code == 501 || r.code == 0) {
                JSONObject msg = new JSONObject();
                String texto = "✅ Recebi o repasse"
                    + (valor != Long.MIN_VALUE ? " de " + Api.brlVisivel(valor) : "") + ".";
                try {
                    msg.put("tipo", "repasse_recebimento_confirmado");
                    msg.put("repasse_id", repId);
                    if (valor != Long.MIN_VALUE) msg.put("valor_centavos", valor);
                    msg.put("texto", texto); msg.put("mensagem", texto);
                    msg.put("event_id", UUID.randomUUID().toString());
                } catch (Exception ignored) {}
                if (r.code == 0) {
                    store.enqueue("mensagens", msg); updateOfflineBar();
                    marcarRepasseRecebido(repId,
                        "Sem conexão: confirmação registrada e será enviada em ordem.");
                    return;
                }
                call("mensagens", msg, true, r2 -> {
                    if (r2.ok() || r2.code == 0) {
                        if (r2.code == 0) { store.enqueue("mensagens", msg); updateOfflineBar(); }
                        marcarRepasseRecebido(repId,
                            "Recebimento do repasse confirmado pelas mensagens.");
                    } else toast(r2.message());
                });
                return;
            }
            toast(r.message());
        });
    }
    void marcarRepasseRecebido(String repId, String msg) {
        prefs.edit().putBoolean("repasse_recebido_" + repId, true).apply();
        aviso = msg;
        if (screen.equals(S_GANHOS)) rerender(); else toast(msg);
    }
    void telaValePedir() {
        cabecalho("💸", "Pedir vale", "Vai para a loja pelas mensagens. Você aceita aqui quando ela gerar.", "#0891B2");
        if (valores != null) {
            LinearLayout c = card();
            cardTxt(c, "Seu saldo na loja: " + Api.money(valores, "saldo_centavos", "saldo"),
                17, true, textColor());
            cardTxt(c, "Ganhos da semana: "
                + Api.money(valores, "semana_centavos", "semana", "ganhos_semana")
                + " · do mês: " + Api.money(valores, "mes_centavos", "mes", "ganhos_mes"),
                15.5f, false, muted());
        }
        JSONObject res = pessoal.resumo("tudo");
        if (res.optLong("a_receber") > 0)
            sub("No seu Meu bolso você tem " + Api.brl(res.optLong("a_receber"))
                + " a receber anotado.");
        label("Como você quer receber?");
        rowBtns(("dinheiro".equals(valePedidoForma) ? "● " : "○ ") + "💵 Dinheiro",
            v -> { valePedidoForma = "dinheiro"; rerender(); },
            ("pix".equals(valePedidoForma) ? "● " : "○ ") + "💠 Pix",
            v -> { valePedidoForma = "pix"; rerender(); });
        if ("pix".equals(valePedidoForma)) {
            String chavePix = Api.first(perfil, "pix_chave", "chave_pix");
            if (chavePix.isEmpty()) {
                sub("Você ainda não cadastrou sua chave Pix. Cadastre no Perfil "
                    + "p/ pedir vale por Pix.");
                btnOutline("Cadastrar chave Pix no Perfil", v -> render(S_PERFIL));
            } else {
                sub("A loja envia p/ sua chave Pix: " + chavePix
                    + ". Não mexe no dinheiro que já está com você.");
            }
        } else {
            sub("Dinheiro usa o saldo que já está com você (recebido + troco).");
        }
        label("Valor do vale (R$)");
        EditText valor = input("Ex.: 200,00", valePedidoValor,
            InputType.TYPE_CLASS_NUMBER | InputType.TYPE_NUMBER_FLAG_DECIMAL);
        valor.setTextSize(24); olhinhoCampo(valor);
        label("Motivo (opcional)");
        EditText motivo = inputText("Ex.: combustível e conserto da moto", valePedidoMotivo);
        if (!erroTela.isEmpty()) txt(erroTxt(), 17, true, vermelho());
        btnPrimary(carregando ? "Enviando pedido…" : "Enviar pedido de vale pelas mensagens",
            v -> {
                valePedidoValor = valor.getText().toString();
                valePedidoMotivo = motivo.getText().toString();
                long cent = parseReais(valePedidoValor);
                if (cent == Long.MIN_VALUE || cent <= 0) {
                    erroTela = "Informe o valor do vale."; rerender(); return;
                }
                if ("pix".equals(valePedidoForma)
                        && Api.first(perfil, "pix_chave", "chave_pix").isEmpty()) {
                    erroTela = "Cadastre sua chave Pix no Perfil p/ pedir vale por Pix.";
                    rerender(); return;
                }
                pedirVale(cent, motivo.getText().toString().trim());
            });
        sub("O vale é um adiantamento: o valor será descontado dos seus "
            + "próximos repasses, conforme a loja informar ao gerar.");
        btnOutline("Voltar às mensagens", v -> render(S_CHAT));
    }
    void pedirVale(long cent, String motivo) {
        carregando = true; erroTela = ""; rerender();
        JSONObject msg = new JSONObject();
        String texto = "💸 Pedido de vale"
            + ("pix".equals(valePedidoForma) ? " por Pix" : " em dinheiro")
            + ": " + Api.brlVisivel(cent)
            + (motivo.isEmpty() ? "" : " — " + motivo);
        try {
            msg.put("tipo", "vale_pedido");
            msg.put("forma_pagamento", valePedidoForma);
            msg.put("forma", valePedidoForma);
            msg.put("valor_centavos", cent);
            msg.put("motivo", motivo);
            msg.put("texto", texto);
            msg.put("mensagem", texto);
            msg.put("event_id", UUID.randomUUID().toString());
            msg.put("occurred_at", nowIso());
            if (corrida != null) {
                JSONObject idb = idBody(corridaId(corrida));
                msg.put("entrega_id", idb.opt("entrega_id"));
            }
        } catch (Exception ignored) {}
        boolean rotaVale = config != null && (config.optBoolean("vale_ativo", false)
            || config.optBoolean("vale_disponivel", false));
        if (rotaVale) {
            call("vale_pedir", msg, true, r -> {
                if (r.ok()) {
                    carregando = false;
                    extrairVale(Api.data(r.json), false);
                    valePedidoValor = ""; valePedidoMotivo = "";
                    aviso = "Pedido de vale enviado à loja.";
                    render(S_CHAT);
                } else enviarPedidoValeMensagem(msg);
            });
        } else enviarPedidoValeMensagem(msg);
    }
    void enviarPedidoValeMensagem(JSONObject msg) {
        call("mensagens", msg, true, r -> {
            carregando = false;
            if (r.ok()) {
                mensagens = null;
                valePedidoValor = ""; valePedidoMotivo = "";
                aviso = "Pedido de vale enviado pelas mensagens. "
                    + "Quando a loja gerar, você aceita aqui no app.";
                render(S_CHAT);
            } else if (r.code == 0) {
                store.enqueue("mensagens", msg); updateOfflineBar();
                aviso = "Sem conexão: pedido de vale registrado e será enviado em ordem.";
                render(S_CHAT);
            } else { erroTela = r.message(); rerender(); }
        });
    }

}
