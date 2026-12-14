package br.com.painelmaster.entregador;

import android.app.Notification;
import android.app.NotificationChannel;
import android.app.NotificationManager;
import android.app.PendingIntent;
import android.app.Service;
import android.content.Context;
import android.content.Intent;
import android.content.SharedPreferences;
import android.content.pm.PackageManager;
import android.location.Location;
import android.location.LocationListener;
import android.location.LocationManager;
import android.os.BatteryManager;
import android.os.Build;
import android.os.Bundle;
import android.os.IBinder;
import org.json.JSONObject;
import java.text.SimpleDateFormat;
import java.util.Date;
import java.util.Locale;
import java.util.TimeZone;
import java.util.UUID;

/** Serviço em primeiro plano "Rastreamento ativo".
 *  REGRA: localização só com o entregador ONLINE, o tempo todo enquanto
 *  online (não só com entrega a caminho). Offline = não coleta, não envia
 *  e o serviço para — mesmo com corrida ativa salva.
 *  Intervalos: online sem corrida 60s, indo à coleta 15s, em rota 7s.
 *  Sem internet (mas online): posição entra na fila e é reenviada em ordem. */
public class LocationService extends Service implements LocationListener {
    public static final String CHANNEL = "rastreamento";
    private LocationManager lm;
    private long lastSent = 0;
    private Thread worker;
    private volatile boolean running = false;

    @Override public IBinder onBind(Intent i) { return null; }

    boolean podeEnviar() {
        SharedPreferences p = getSharedPreferences(Api.PREFS, MODE_PRIVATE);
        return p.getBoolean("online", false)
            && !p.getString("token", "").isEmpty()
            && !p.getBoolean("sem_vinculo", false);
    }
    @Override public int onStartCommand(Intent intent, int flags, int startId) {
        startForeground(42, buildNotification());
        if (!podeEnviar()) { stopSelf(); return START_NOT_STICKY; } // offline/sem vínculo: nada
        startListening();
        if (!running) {
            running = true;
            worker = new Thread(() -> {
                while (running) {
                    try { Thread.sleep(20000); } catch (InterruptedException e) { break; }
                    if (!podeEnviar()) { stopSelf(); break; } // ficou offline: para de enviar
                    try { new Store(this).flush(new Api(this)); } catch (Exception ignored) {}
                }
            });
            worker.setDaemon(true); worker.start();
        }
        return START_STICKY;
    }

    private Notification buildNotification() {
        NotificationManager nm = (NotificationManager) getSystemService(NOTIFICATION_SERVICE);
        if (Build.VERSION.SDK_INT >= 26 && nm != null) {
            NotificationChannel ch = new NotificationChannel(CHANNEL, "Rastreamento", NotificationManager.IMPORTANCE_LOW);
            ch.setDescription("Posição enviada ao Painel durante o trabalho");
            nm.createNotificationChannel(ch);
        }
        Intent open = new Intent(this, MainActivity.class);
        PendingIntent pi = PendingIntent.getActivity(this, 0, open,
            PendingIntent.FLAG_UPDATE_CURRENT | PendingIntent.FLAG_IMMUTABLE);
        Notification.Builder b = Build.VERSION.SDK_INT >= 26
            ? new Notification.Builder(this, CHANNEL) : new Notification.Builder(this);
        return b.setContentTitle("Rastreamento ativo")
            .setContentText("Sua posição está sendo enviada à loja.")
            .setSmallIcon(android.R.drawable.ic_menu_mylocation)
            .setContentIntent(pi).setOngoing(true).build();
    }

    private void startListening() {
        if (checkSelfPermission(android.Manifest.permission.ACCESS_FINE_LOCATION) != PackageManager.PERMISSION_GRANTED
            && checkSelfPermission(android.Manifest.permission.ACCESS_COARSE_LOCATION) != PackageManager.PERMISSION_GRANTED) return;
        try {
            lm = (LocationManager) getSystemService(LOCATION_SERVICE);
            if (lm == null) return;
            try { lm.requestLocationUpdates(LocationManager.GPS_PROVIDER, 5000, 10, this); } catch (Exception ignored) {}
            try { lm.requestLocationUpdates(LocationManager.NETWORK_PROVIDER, 10000, 25, this); } catch (Exception ignored) {}
            Location last = null;
            try { last = lm.getLastKnownLocation(LocationManager.GPS_PROVIDER); } catch (Exception ignored) {}
            if (last == null) try { last = lm.getLastKnownLocation(LocationManager.NETWORK_PROVIDER); } catch (Exception ignored) {}
            if (last != null) onLocationChanged(last);
        } catch (Exception ignored) {}
    }

    private long intervalMs() {
        SharedPreferences p = getSharedPreferences(Api.PREFS, MODE_PRIVATE);
        String estado = p.getString("estado_corrida", "");
        if ("EM_ROTA".equals(estado) || "NO_DESTINO".equals(estado)) return 7000;
        if (!p.getString("corrida_ativa", "").isEmpty()) return 15000; // indo à coleta / na coleta
        return 60000; // online sem corrida
    }

    @Override public void onLocationChanged(Location loc) {
        if (loc == null) return;
        if (!podeEnviar()) { stopSelf(); return; } // offline: não guarda nem envia
        long now = System.currentTimeMillis();
        SharedPreferences p = getSharedPreferences(Api.PREFS, MODE_PRIVATE);
        p.edit().putString("ultima_lat", String.valueOf(loc.getLatitude()))
            .putString("ultima_lng", String.valueOf(loc.getLongitude())).apply();
        if (now - lastSent < intervalMs()) return;
        lastSent = now;
        final JSONObject body = new JSONObject();
        try {
            body.put("event_id", UUID.randomUUID().toString());
            body.put("lat", loc.getLatitude()); body.put("lng", loc.getLongitude());
            body.put("precisao", loc.hasAccuracy() ? loc.getAccuracy() : JSONObject.NULL);
            body.put("velocidade", loc.hasSpeed() ? loc.getSpeed() : JSONObject.NULL);
            body.put("direcao", loc.hasBearing() ? loc.getBearing() : JSONObject.NULL);
            body.put("gps_falso", Build.VERSION.SDK_INT >= 31 ? loc.isMock() : loc.isFromMockProvider());
            SimpleDateFormat f = new SimpleDateFormat("yyyy-MM-dd'T'HH:mm:ssXXX", Locale.US);
            f.setTimeZone(TimeZone.getDefault());
            body.put("occurred_at", f.format(new Date(loc.getTime() > 0 ? loc.getTime() : now)));
            BatteryManager bm = (BatteryManager) getSystemService(BATTERY_SERVICE);
            if (bm != null) body.put("bateria", bm.getIntProperty(BatteryManager.BATTERY_PROPERTY_CAPACITY));
            String corrida = p.getString("corrida_id", "");
            if (!corrida.isEmpty()) {
                try { body.put("entrega_id", Long.parseLong(corrida)); }
                catch (Exception e) { body.put("entrega_id", corrida); }
            }
        } catch (Exception ignored) {}
        new Thread(() -> {
            Api api = new Api(this);
            Api.Result r = api.call("posicao", body, true);
            if (r.code == 401 || r.code == 403) {
                // vínculo revogado/desvinculado: para tudo; app abre no Meu bolso
                getSharedPreferences(Api.PREFS, MODE_PRIVATE).edit()
                    .putBoolean("sem_vinculo", true).putBoolean("online", false)
                    .remove("token").remove("corrida_ativa").remove("corrida_id")
                    .remove("vale_json").apply();
                new Store(this).clear();
                stopSelf();
            } else if (r.code == 0) new Store(this).enqueue("posicao", body);
            else new Store(this).flush(api);
        }).start();
    }
    @Override public void onStatusChanged(String p, int s, Bundle b) {}
    @Override public void onProviderEnabled(String p) {}
    @Override public void onProviderDisabled(String p) {}
    @Override public void onDestroy() {
        running = false;
        try { if (lm != null) lm.removeUpdates(this); } catch (Exception ignored) {}
        super.onDestroy();
    }
    public static void start(Context c) {
        // Só online e vinculado: qualquer chamada com offline é ignorada.
        SharedPreferences p = c.getSharedPreferences(Api.PREFS, Context.MODE_PRIVATE);
        if (!p.getBoolean("online", false) || p.getString("token", "").isEmpty()
                || p.getBoolean("sem_vinculo", false)) return;
        // Android 14: servico de localizacao exige permissao concedida
        if (c.checkSelfPermission(android.Manifest.permission.ACCESS_FINE_LOCATION) != PackageManager.PERMISSION_GRANTED
            && c.checkSelfPermission(android.Manifest.permission.ACCESS_COARSE_LOCATION) != PackageManager.PERMISSION_GRANTED) return;
        try {
            Intent i = new Intent(c, LocationService.class);
            if (Build.VERSION.SDK_INT >= 26) c.startForegroundService(i); else c.startService(i);
        } catch (Exception ignored) {}
    }
    public static void stop(Context c) {
        try { c.stopService(new Intent(c, LocationService.class)); } catch (Exception ignored) {}
    }
}
