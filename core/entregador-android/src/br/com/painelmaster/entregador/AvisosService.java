package br.com.painelmaster.entregador;

import android.app.AlarmManager;
import android.app.Notification;
import android.app.PendingIntent;
import android.app.Service;
import android.content.Context;
import android.content.Intent;
import android.content.SharedPreferences;
import android.content.pm.ServiceInfo;
import android.os.Build;
import android.os.IBinder;
import android.os.PowerManager;
import android.os.SystemClock;
import org.json.JSONArray;
import org.json.JSONObject;
import java.util.Locale;

/** Serviço em primeiro plano enquanto o entregador está ONLINE:
 *  consulta o Painel (rota avisos) a cada ~12s e notifica corrida,
 *  mensagem da loja, alerta e vale com som por tipo — com o app em
 *  segundo plano ou fechado (tela apagada inclusive).
 *
 *  Sem Firebase: é o máximo real sem conta/serviço externo. Limite
 *  honesto: se o entregador ficar OFFLINE, forçar a parada do app
 *  nos Ajustes, ou o fabricante matar o serviço de forma agressiva,
 *  o aviso só chega ao reabrir o app. Com Firebase (conta do dono
 *  da loja) daria p/ acordar o app mesmo parado.
 *
 *  Offline = parou de trabalhar: serviço para, sem consulta e sem
 *  notificação. Localização continua no LocationService. */
public class AvisosService extends Service {
    public static final String ACAO_OFFLINE = "br.com.painelmaster.entregador.OFFLINE";
    private Thread worker;
    private volatile boolean running = false;

    @Override public IBinder onBind(Intent i) { return null; }

    boolean podeAvisar() {
        SharedPreferences p = getSharedPreferences(Api.PREFS, MODE_PRIVATE);
        return p.getBoolean("online", false)
            && !p.getString("token", "").isEmpty()
            && !p.getBoolean("sem_vinculo", false);
    }

    @Override public int onStartCommand(Intent intent, int flags, int startId) {
        if (intent != null && ACAO_OFFLINE.equals(intent.getAction())) {
            ficarOffline();
            return START_NOT_STICKY;
        }
        Notificacoes.garantirCanais(this);
        try {
            if (Build.VERSION.SDK_INT >= 34) {
                startForeground(Notificacoes.ID_ONLINE, notificacaoOnline(),
                    ServiceInfo.FOREGROUND_SERVICE_TYPE_SPECIAL_USE);
            } else {
                startForeground(Notificacoes.ID_ONLINE, notificacaoOnline());
            }
        } catch (Exception e) {
            try { startForeground(Notificacoes.ID_ONLINE, notificacaoOnline()); }
            catch (Exception ignored) { stopSelf(); return START_NOT_STICKY; }
        }
        if (!podeAvisar()) { stopSelf(); return START_NOT_STICKY; }
        if (!running) {
            running = true;
            worker = new Thread(this::loop);
            worker.setDaemon(true);
            worker.start();
        }
        return START_STICKY;
    }

    private Notification notificacaoOnline() {
        Intent open = new Intent(this, MainActivity.class);
        open.setFlags(Intent.FLAG_ACTIVITY_NEW_TASK | Intent.FLAG_ACTIVITY_CLEAR_TOP);
        PendingIntent pi = PendingIntent.getActivity(this, 41, open,
            PendingIntent.FLAG_UPDATE_CURRENT | PendingIntent.FLAG_IMMUTABLE);
        Intent off = new Intent(this, AvisosService.class).setAction(ACAO_OFFLINE);
        PendingIntent piOff = PendingIntent.getService(this, 43, off,
            PendingIntent.FLAG_UPDATE_CURRENT | PendingIntent.FLAG_IMMUTABLE);
        String empresa = getSharedPreferences(Api.PREFS, MODE_PRIVATE)
            .getString("empresa_nome", "");
        Notification.Builder b = Build.VERSION.SDK_INT >= 26
            ? new Notification.Builder(this, Notificacoes.CH_ONLINE)
            : new Notification.Builder(this);
        return b.setContentTitle("🟢 Online — aguardando corridas")
            .setContentText(empresa.isEmpty()
                ? "Avisamos corrida e mensagem mesmo com o app fechado."
                : empresa + " · avisamos mesmo com o app fechado.")
            .setSmallIcon(android.R.drawable.ic_menu_mylocation)
            .setContentIntent(pi).setOngoing(true)
            .setPriority(Notification.PRIORITY_LOW)
            .addAction(android.R.drawable.ic_menu_close_clear_cancel,
                "Ficar offline", piOff)
            .build();
    }

    private void ficarOffline() {
        SharedPreferences p = getSharedPreferences(Api.PREFS, MODE_PRIVATE);
        p.edit().putBoolean("online", false).remove("notified_offer_id").apply();
        try {
            JSONObject b = new JSONObject();
            b.put("online", false); b.put("status", "offline");
            new Store(this).enqueue("status", b);
        } catch (Exception ignored) {}
        LocationService.stop(this);
        running = false;
        stopSelf();
    }

    private void loop() {
        PowerManager.WakeLock wl = null;
        try {
            PowerManager pm = (PowerManager) getSystemService(POWER_SERVICE);
            if (pm != null) wl = pm.newWakeLock(
                PowerManager.PARTIAL_WAKE_LOCK, "MasterEntregas:avisos");
        } catch (Exception ignored) {}
        while (running) {
            if (!podeAvisar()) { stopSelf(); break; }
            try {
                if (wl != null && !wl.isHeld()) wl.acquire(60000);
            } catch (Exception ignored) {}
            try { consultar(); } catch (Exception ignored) {}
            try { new Store(this).flush(new Api(this)); } catch (Exception ignored) {}
            try { Thread.sleep(12000); }
            catch (InterruptedException e) { break; }
        }
        try { if (wl != null && wl.isHeld()) wl.release(); }
        catch (Exception ignored) {}
    }

    private void consultar() {
        Api.ocultarValores(this); // olhinho vale também nas notificações
        Api api = new Api(this);
        Api.Result r = api.call("avisos", new JSONObject(), false);
        if (r.code == 401 || r.code == 403) {
            String m = r.message().toLowerCase(Locale.ROOT);
            if (r.code == 401 || m.contains("sessão expirada")
                    || m.contains("revog") || m.contains("desvincul")
                    || m.contains("inativ") || m.contains("bloquead")) {
                getSharedPreferences(Api.PREFS, MODE_PRIVATE).edit()
                    .putBoolean("sem_vinculo", true).putBoolean("online", false)
                    .remove("token").remove("corrida_ativa").remove("corrida_id")
                    .remove("vale_json").apply();
                new Store(this).clear();
                LocationService.stop(this);
                running = false;
                stopSelf();
            }
            return;
        }
        if (!r.ok()) return;
        JSONObject d = Api.data(r.json);
        SharedPreferences p = getSharedPreferences(Api.PREFS, MODE_PRIVATE);

        // Nova corrida: uma notificação por corrida.
        JSONObject oferta = Api.obj(d, "oferta");
        if (oferta != null) {
            String id = Api.first(oferta, "id", "entrega_id", "corrida_id");
            if (!id.isEmpty() && !id.equals(p.getString("notified_offer_id", ""))) {
                p.edit().putString("notified_offer_id", id)
                    .putString("oferta_json", oferta.toString()).apply();
                String coleta = Api.first(oferta, "coleta_bairro", "origem_bairro");
                String entrega = Api.first(oferta, "bairro", "entrega_bairro");
                String txt = "Toque para ver e aceitar."
                    + (entrega.isEmpty() ? "" : " Entrega: " + entrega + ".")
                    + (coleta.isEmpty() ? "" : " Coleta: " + coleta + ".");
                Notificacoes.corrida(this, txt);
            }
        }

        // Mensagens não lidas: avisa pela mais nova, uma vez cada.
        int naoLidas = d.optInt("mensagens_nao_lidas", 0);
        p.edit().putInt("chat_nao_lidas_atual", naoLidas).apply();
        JSONObject ultima = Api.obj(d, "ultima_mensagem");
        if (ultima != null && naoLidas > 0) {
            long mid = ultima.optLong("id", 0);
            if (mid > p.getLong("ultima_msg_notificada", 0)) {
                p.edit().putLong("ultima_msg_notificada", mid).apply();
                String autor = ultima.optString("autor", "");
                String tipo = ultima.optString("tipo", "");
                String texto = ultima.optString("texto", "Toque para ver.");
                if (tipo.contains("vale")) {
                    Notificacoes.vale(this, "💸 Vale", texto);
                } else {
                    Notificacoes.mensagem(this,
                        autor.contains("cliente")
                            ? "👤 Mensagem do cliente" : "🏪 Mensagem da loja",
                        texto);
                }
            }
        }

        // Alertas esperando confirmar/recusar/responder: um aviso cada.
        JSONArray alertas = Api.arr(d, "alertas");
        if (alertas != null) {
            String vistos = p.getString("alertas_notificados", "");
            for (int i = alertas.length() - 1; i >= 0; i--) {
                JSONObject a = alertas.optJSONObject(i);
                if (a == null) continue;
                String id = a.optString("id", "");
                if (id.isEmpty() || ("," + vistos + ",").contains("," + id + ","))
                    continue;
                vistos = vistos.isEmpty() ? id : vistos + "," + id;
                if (vistos.length() > 400)
                    vistos = vistos.substring(vistos.length() - 400);
                p.edit().putString("alertas_notificados", vistos)
                    .putString("alerta_pendente_json", a.toString()).apply();
                String de = a.optString("enviado_por_nome", "");
                Notificacoes.mostrar(this, Notificacoes.CH_MENSAGEM,
                    "🏪 Mensagem da loja" + (de.isEmpty() ? "" : " · " + de),
                    a.optString("texto", "Toque para responder."), "alertas");
            }
        }

        // Vale aguardando aceite: um aviso por vale.
        JSONObject vale = Api.obj(d, "vale_pendente_aceite");
        if (vale != null) {
            String id = Api.first(vale, "id");
            if (!id.isEmpty() && !id.equals(p.getString("vale_notificado_id", ""))) {
                p.edit().putString("vale_notificado_id", id)
                    .putString("vale_json", vale.toString()).apply();
                long cent = Api.centavos(vale, "valor_centavos", "valor");
                String forma = "pix".equals(vale.optString("forma_pagamento", ""))
                    ? " por Pix" : " em dinheiro";
                Notificacoes.vale(this, "💸 Vale aguardando seu aceite",
                    "Vale de " + Api.brl(cent) + forma
                        + ". Toque para aceitar e finalizar.");
            }
        }
    }

    @Override public void onTaskRemoved(Intent rootIntent) {
        // Arrastou o app p/ fechar estando online: tenta voltar em
        // ~5s p/ continuar avisando (fabricante pode impedir).
        if (podeAvisar()) {
            try {
                Intent i = new Intent(this, AvisosService.class);
                PendingIntent pi = PendingIntent.getService(this, 44, i,
                    PendingIntent.FLAG_UPDATE_CURRENT | PendingIntent.FLAG_IMMUTABLE);
                AlarmManager am = (AlarmManager) getSystemService(ALARM_SERVICE);
                if (am != null) am.setAndAllowWhileIdle(
                    AlarmManager.ELAPSED_REALTIME_WAKEUP,
                    SystemClock.elapsedRealtime() + 5000, pi);
            } catch (Exception ignored) {}
        }
        super.onTaskRemoved(rootIntent);
    }

    @Override public void onDestroy() {
        running = false;
        super.onDestroy();
    }

    public static void start(Context c) {
        SharedPreferences p = c.getSharedPreferences(Api.PREFS, Context.MODE_PRIVATE);
        if (!p.getBoolean("online", false) || p.getString("token", "").isEmpty()
                || p.getBoolean("sem_vinculo", false)) return;
        try {
            Intent i = new Intent(c, AvisosService.class);
            if (Build.VERSION.SDK_INT >= 26) c.startForegroundService(i);
            else c.startService(i);
        } catch (Exception ignored) {}
    }
    public static void stop(Context c) {
        try { c.stopService(new Intent(c, AvisosService.class)); }
        catch (Exception ignored) {}
    }
}
