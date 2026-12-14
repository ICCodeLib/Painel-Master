package br.com.painelmaster.entregador;

import android.app.Notification;
import android.app.NotificationChannel;
import android.app.NotificationManager;
import android.app.PendingIntent;
import android.content.Context;
import android.content.Intent;
import android.content.SharedPreferences;
import android.media.AudioAttributes;
import android.media.RingtoneManager;
import android.net.Uri;
import android.os.Build;
import android.os.VibrationEffect;
import android.os.Vibrator;

/** Notificações do Master Entregas, por tipo e com som próprio:
 *  corrida (3 bipes fortes), mensagem da loja (2 dings), vale/
 *  pagamentos e avisos. Usado pela tela e pelo serviço em primeiro
 *  plano (AvisosService) — o aviso chega com o app em segundo
 *  plano/fechado enquanto o entregador está online.
 *  Interruptor por tipo (Perfil → Notificações) vale aqui também. */
public final class Notificacoes {
    public static final String CH_CORRIDA = "corridas_v2",
        CH_MENSAGEM = "mensagens_loja", CH_AVISO = "avisos_central",
        CH_VALE = "vale_pagamento", CH_ONLINE = "online_avisos";
    public static final int ID_ONLINE = 42, ID_CORRIDA = 7001,
        ID_MENSAGEM = 7002, ID_AVISO = 7003, ID_VALE = 7004;

    private Notificacoes() {}

    static String pref(String canal) {
        if (CH_CORRIDA.equals(canal)) return "notif_corrida";
        if (CH_MENSAGEM.equals(canal)) return "notif_mensagem";
        if (CH_VALE.equals(canal)) return "notif_vale_pagamento";
        if (CH_AVISO.equals(canal)) return "notif_aviso";
        return "";
    }
    public static boolean ativa(Context c, String canal) {
        String p = pref(canal);
        if (p.isEmpty()) return true;
        return c.getSharedPreferences(Api.PREFS, Context.MODE_PRIVATE)
            .getBoolean(p, true);
    }
    public static int id(String canal) {
        if (CH_CORRIDA.equals(canal)) return ID_CORRIDA;
        if (CH_MENSAGEM.equals(canal)) return ID_MENSAGEM;
        if (CH_AVISO.equals(canal)) return ID_AVISO;
        if (CH_VALE.equals(canal)) return ID_VALE;
        return 7000;
    }
    static Uri somUri(Context c, String nome) {
        int rid = c.getResources().getIdentifier(nome, "raw", c.getPackageName());
        return rid == 0 ? RingtoneManager.getDefaultUri(RingtoneManager.TYPE_NOTIFICATION)
            : Uri.parse("android.resource://" + c.getPackageName() + "/" + rid);
    }
    public static void garantirCanais(Context c) {
        if (Build.VERSION.SDK_INT < 26) return;
        try {
            NotificationManager nm = (NotificationManager)
                c.getSystemService(Context.NOTIFICATION_SERVICE);
            if (nm == null) return;
            nm.deleteNotificationChannel("corridas");
            AudioAttributes aa = new AudioAttributes.Builder()
                .setUsage(AudioAttributes.USAGE_NOTIFICATION)
                .setContentType(AudioAttributes.CONTENT_TYPE_SONIFICATION).build();
            NotificationChannel corrida = new NotificationChannel(CH_CORRIDA,
                "Nova corrida solicitada", NotificationManager.IMPORTANCE_HIGH);
            corrida.setDescription("Toque urgente quando a loja pede uma nova corrida");
            corrida.setSound(somUri(c, "som_corrida"), aa);
            corrida.enableVibration(true);
            corrida.setVibrationPattern(new long[]{0, 400, 150, 400, 150, 600});
            corrida.setLockscreenVisibility(Notification.VISIBILITY_PUBLIC);
            nm.createNotificationChannel(corrida);
            NotificationChannel msg = new NotificationChannel(CH_MENSAGEM,
                "Mensagem da loja", NotificationManager.IMPORTANCE_HIGH);
            msg.setDescription("Toque suave quando a loja manda mensagem");
            msg.setSound(somUri(c, "som_mensagem"), aa);
            msg.enableVibration(true);
            msg.setVibrationPattern(new long[]{0, 200, 120, 200});
            nm.createNotificationChannel(msg);
            NotificationChannel vale = new NotificationChannel(CH_VALE,
                "Vale e pagamentos", NotificationManager.IMPORTANCE_HIGH);
            vale.setDescription("Vale gerado/pago, repasse e pagamento confirmado");
            vale.setSound(somUri(c, "som_mensagem"), aa);
            vale.enableVibration(true);
            vale.setVibrationPattern(new long[]{0, 250, 120, 250, 120, 250});
            nm.createNotificationChannel(vale);
            NotificationChannel aviso = new NotificationChannel(CH_AVISO,
                "Avisos da central", NotificationManager.IMPORTANCE_DEFAULT);
            aviso.setDescription("Cancelamentos e outros avisos da central");
            aviso.enableVibration(true);
            nm.createNotificationChannel(aviso);
            NotificationChannel online = new NotificationChannel(CH_ONLINE,
                "Online aguardando", NotificationManager.IMPORTANCE_LOW);
            online.setDescription("Serviço que avisa corrida e mensagem com o app fechado");
            online.setShowBadge(false);
            nm.createNotificationChannel(online);
        } catch (Exception ignored) {}
    }

    /** abrir: chat | oferta | alertas | vale | inicio (toque abre na tela certa). */
    public static void mostrar(Context c, String canal, String titulo,
            String texto, String abrir) {
        if (!ativa(c, canal)) return;
        try {
            garantirCanais(c);
            NotificationManager nm = (NotificationManager)
                c.getSystemService(Context.NOTIFICATION_SERVICE);
            if (nm == null) return;
            Intent open = new Intent(c, MainActivity.class);
            open.setFlags(Intent.FLAG_ACTIVITY_NEW_TASK
                | Intent.FLAG_ACTIVITY_CLEAR_TOP | Intent.FLAG_ACTIVITY_SINGLE_TOP);
            if (abrir != null && !abrir.isEmpty()) open.putExtra("abrir", abrir);
            PendingIntent pi = PendingIntent.getActivity(c, id(canal), open,
                PendingIntent.FLAG_UPDATE_CURRENT | PendingIntent.FLAG_IMMUTABLE);
            String som = CH_CORRIDA.equals(canal) ? "som_corrida" : "som_mensagem";
            long[] vib = CH_CORRIDA.equals(canal)
                ? new long[]{0, 400, 150, 400, 150, 600}
                : CH_VALE.equals(canal)
                    ? new long[]{0, 250, 120, 250, 120, 250}
                    : new long[]{0, 200, 120, 200};
            // Olhinho: notificação nunca vaza valor do entregador,
            // mesmo se o texto veio pronto da loja.
            titulo = Api.mascararTexto(c, titulo);
            texto = Api.mascararTexto(c, texto);
            Notification.Builder b = Build.VERSION.SDK_INT >= 26
                ? new Notification.Builder(c, canal) : new Notification.Builder(c);
            b.setContentTitle(titulo).setContentText(texto)
                .setStyle(new Notification.BigTextStyle().bigText(texto))
                .setSmallIcon(android.R.drawable.ic_dialog_info)
                .setContentIntent(pi).setAutoCancel(true)
                .setPriority(Notification.PRIORITY_HIGH)
                .setCategory(CH_CORRIDA.equals(canal)
                    ? Notification.CATEGORY_CALL : Notification.CATEGORY_MESSAGE)
                .setVisibility(Notification.VISIBILITY_PUBLIC)
                .setSound(somUri(c, som)).setVibrate(vib);
            if (CH_CORRIDA.equals(canal)) {
                // Tela cheia quando o Android permite (permissão do
                // aparelho); sem ela, cai p/ aviso sonoro no topo.
                try { b.setFullScreenIntent(pi, true); } catch (Exception ignored) {}
            }
            nm.notify(id(canal), b.build());
            vibrar(c, vib);
        } catch (Exception ignored) {}
    }
    public static void corrida(Context c, String texto) {
        mostrar(c, CH_CORRIDA, "🛵 Nova corrida solicitada!", texto, "oferta");
    }
    public static void mensagem(Context c, String titulo, String texto) {
        mostrar(c, CH_MENSAGEM, titulo, texto, "chat");
    }
    public static void vale(Context c, String titulo, String texto) {
        mostrar(c, CH_VALE, titulo, texto, "vale");
    }
    public static void aviso(Context c, String titulo, String texto) {
        mostrar(c, CH_AVISO, titulo, texto, "alertas");
    }
    public static void cancelar(Context c, String canal) {
        try {
            NotificationManager nm = (NotificationManager)
                c.getSystemService(Context.NOTIFICATION_SERVICE);
            if (nm != null) nm.cancel(id(canal));
        } catch (Exception ignored) {}
    }
    public static void vibrar(Context c, long[] padrao) {
        try {
            Vibrator v = (Vibrator) c.getSystemService(Context.VIBRATOR_SERVICE);
            if (v == null) return;
            if (Build.VERSION.SDK_INT >= 26)
                v.vibrate(VibrationEffect.createWaveform(padrao, -1));
            else v.vibrate(padrao, -1);
        } catch (Exception ignored) {}
    }
    static SharedPreferences prefs(Context c) {
        return c.getSharedPreferences(Api.PREFS, Context.MODE_PRIVATE);
    }
}
