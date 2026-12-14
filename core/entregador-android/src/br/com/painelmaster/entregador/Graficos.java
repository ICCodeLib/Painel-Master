package br.com.painelmaster.entregador;

import android.content.Context;
import android.graphics.Canvas;
import android.graphics.Color;
import android.graphics.Paint;
import android.graphics.Path;
import android.graphics.RectF;
import android.os.SystemClock;
import android.view.MotionEvent;
import android.view.View;
import java.util.Locale;

/**
 * Gráficos do "Meu bolso" desenhados à mão (sem biblioteca): barras
 * receitas x custos, rosca de custos por categoria e linha do saldo.
 * Animam ao abrir (crescem/desenham) e respondem ao toque: tocar numa
 * barra/fatia/ponto seleciona e mostra o valor. Cores vêm do tema atual
 * (claro/escuro) passadas por quem cria a view.
 */
public class Graficos {

    static abstract class Base extends View {
        final Paint p = new Paint(Paint.ANTI_ALIAS_FLAG);
        final int corTexto, corMuted, corGrade;
        final float densidade;
        long inicioAnim = 0;
        Base(Context c, int corTexto, int corMuted, int corGrade) {
            super(c);
            Api.ocultarValores(c); // sincroniza o olhinho p/ os rótulos
            this.corTexto = corTexto; this.corMuted = corMuted; this.corGrade = corGrade;
            densidade = getResources().getDisplayMetrics().density;
        }
        float dp(float v) { return v * densidade; }
        /** 0..1 com ease-out, ~700ms; pede redesenho enquanto anima. */
        float progresso() {
            if (inicioAnim == 0) inicioAnim = SystemClock.uptimeMillis();
            float t = Math.min(1f, (SystemClock.uptimeMillis() - inicioAnim) / 700f);
            if (t < 1f) postInvalidateDelayed(16);
            return 1f - (1f - t) * (1f - t);
        }
        void texto(Canvas cv, String s, float x, float y, float sp, int cor,
                   Paint.Align alinhamento, boolean negrito) {
            p.setStyle(Paint.Style.FILL); p.setColor(cor);
            p.setTextSize(dp(sp)); p.setTextAlign(alinhamento);
            p.setTypeface(negrito ? android.graphics.Typeface.DEFAULT_BOLD
                                   : android.graphics.Typeface.DEFAULT);
            cv.drawText(s, x, y, p);
        }
        static String brlCurto(long cent) {
            if (Api.ocultarValores()) return Api.MASCARA;
            long a = Math.abs(cent);
            String sinal = cent < 0 ? "-" : "";
            if (a >= 100000) return sinal + "R$ " + String.format(Locale.US, "%.1fk", a / 100000.0).replace('.', ',');
            if (a >= 10000) return sinal + "R$ " + (a / 100);
            return Api.brl(cent);
        }
    }

    /** Barras agrupadas por dia: receitas (verde) x custos (vermelho). */
    public static class Barras extends Base {
        final long[][] dados; final String[] rotulos;
        final int corReceita, corCusto;
        int selecionado = -1;
        public Barras(Context c, long[][] dados, String[] rotulos,
                      int corReceita, int corCusto, int corTexto, int corMuted, int corGrade) {
            super(c, corTexto, corMuted, corGrade);
            this.dados = dados; this.rotulos = rotulos;
            this.corReceita = corReceita; this.corCusto = corCusto;
            selecionado = dados.length - 1; // hoje em destaque
            setContentDescription("Gráfico de barras: ganhos e custos dos últimos dias. Toque num dia para ver os valores.");
        }
        @Override protected void onDraw(Canvas cv) {
            float w = getWidth(), h = getHeight();
            float topo = dp(34), base = h - dp(24), esquerda = dp(6), direita = w - dp(6);
            long max = 1;
            for (long[] d : dados) max = Math.max(max, Math.max(d[0], d[1]));
            float prog = progresso();
            // grade (3 linhas)
            p.setStyle(Paint.Style.STROKE); p.setStrokeWidth(dp(1)); p.setColor(corGrade);
            for (int i = 0; i <= 2; i++) {
                float y = topo + (base - topo) * i / 2f;
                cv.drawLine(esquerda, y, direita, y, p);
            }
            texto(cv, brlCurto(max), esquerda, topo - dp(6), 11, corMuted, Paint.Align.LEFT, false);
            int n = dados.length;
            float slot = (direita - esquerda) / n;
            float largBarra = Math.min(dp(14), slot * 0.32f);
            for (int i = 0; i < n; i++) {
                float cx = esquerda + slot * i + slot / 2f;
                boolean sel = i == selecionado;
                if (sel) { // fundo do dia selecionado
                    p.setStyle(Paint.Style.FILL);
                    p.setColor(Color.argb(28, Color.red(corTexto), Color.green(corTexto), Color.blue(corTexto)));
                    cv.drawRoundRect(new RectF(esquerda + slot * i + dp(2), topo - dp(4),
                        esquerda + slot * (i + 1) - dp(2), base + dp(4)), dp(8), dp(8), p);
                }
                desenharBarra(cv, cx - largBarra - dp(1.5f), largBarra, base,
                    (base - topo) * dados[i][0] / (float) max * prog, corReceita, sel);
                desenharBarra(cv, cx + dp(1.5f), largBarra, base,
                    (base - topo) * dados[i][1] / (float) max * prog, corCusto, sel);
                texto(cv, rotulos != null && i < rotulos.length ? rotulos[i] : "",
                    cx, h - dp(6), 11, sel ? corTexto : corMuted, Paint.Align.CENTER, sel);
            }
            if (selecionado >= 0 && selecionado < n) {
                long rec = dados[selecionado][0], cus = dados[selecionado][1];
                String dia = selecionado == n - 1 ? "Hoje" : (rotulos != null ? rotulos[selecionado] : "");
                texto(cv, dia + " · +" + Api.brl(rec) + " · −" + Api.brl(cus)
                        + " · sobrou " + Api.brl(rec - cus),
                    w / 2f, dp(18), 13.5f, corTexto, Paint.Align.CENTER, true);
            }
        }
        private void desenharBarra(Canvas cv, float x, float larg, float base,
                                   float altura, int cor, boolean sel) {
            if (altura < dp(2)) altura = dp(2);
            p.setStyle(Paint.Style.FILL); p.setColor(cor);
            p.setAlpha(sel ? 255 : 190);
            float r = Math.min(dp(5), larg / 2f);
            cv.drawRoundRect(new RectF(x, base - altura, x + larg, base), r, r, p);
            p.setAlpha(255);
        }
        @Override public boolean onTouchEvent(MotionEvent e) {
            if (e.getAction() == MotionEvent.ACTION_DOWN || e.getAction() == MotionEvent.ACTION_MOVE) {
                float slot = (getWidth() - dp(12)) / dados.length;
                int i = (int) ((e.getX() - dp(6)) / slot);
                if (i >= 0 && i < dados.length && i != selecionado) {
                    selecionado = i; invalidate();
                }
                if (getParent() != null) getParent().requestDisallowInterceptTouchEvent(true);
                return true;
            }
            return super.onTouchEvent(e);
        }
    }

    /** Rosca de custos por categoria; tocar numa fatia mostra categoria e valor. */
    public static class Rosca extends Base {
        final String[] nomes; final long[] valores; final int[] cores;
        int selecionado = 0;
        public Rosca(Context c, String[] nomes, long[] valores, int[] cores,
                     int corTexto, int corMuted, int corGrade) {
            super(c, corTexto, corMuted, corGrade);
            this.nomes = nomes; this.valores = valores; this.cores = cores;
            setContentDescription("Gráfico de rosca: custos por categoria. Toque numa fatia para ver o valor.");
        }
        @Override protected void onDraw(Canvas cv) {
            float w = getWidth(), h = getHeight();
            long total = 0; for (long v : valores) total += v;
            float cx = w * 0.30f, cy = h / 2f;
            float raio = Math.min(w * 0.26f, h * 0.42f);
            float prog = progresso();
            if (total <= 0) {
                texto(cv, "Sem custos no período.", w / 2f, cy, 15, corMuted, Paint.Align.CENTER, false);
                return;
            }
            RectF arco = new RectF(cx - raio, cy - raio, cx + raio, cy + raio);
            p.setStyle(Paint.Style.STROKE);
            p.setStrokeCap(Paint.Cap.BUTT);
            float angulo = -90f;
            for (int i = 0; i < valores.length; i++) {
                float varredura = 360f * valores[i] / (float) total * prog;
                p.setColor(cores[i % cores.length]);
                p.setStrokeWidth(dp(i == selecionado ? 30 : 24));
                // pequena folga entre fatias
                cv.drawArc(arco, angulo + 1.2f, Math.max(0, varredura - 2.4f), false, p);
                angulo += 360f * valores[i] / (float) total;
            }
            // centro: categoria selecionada
            if (selecionado < nomes.length) {
                long v = valores[selecionado];
                int pct = Math.round(100f * v / total);
                texto(cv, Api.ocultarValores() ? "•••" : pct + "%",
                    cx, cy + dp(2), 20, corTexto, Paint.Align.CENTER, true);
                texto(cv, Api.brl(v), cx, cy + dp(22), 12, corMuted, Paint.Align.CENTER, false);
            }
            // legenda à direita (tocável também)
            float lx = w * 0.60f, ly = cy - (nomes.length * dp(24)) / 2f + dp(8);
            for (int i = 0; i < nomes.length; i++) {
                float y = ly + i * dp(24);
                p.setStyle(Paint.Style.FILL); p.setColor(cores[i % cores.length]);
                cv.drawRoundRect(new RectF(lx, y - dp(10), lx + dp(14), y + dp(4)), dp(4), dp(4), p);
                String nomeLeg = nomes[i].length() > 19
                    ? nomes[i].substring(0, 18) + "…" : nomes[i];
                texto(cv, nomeLeg, lx + dp(20), y + dp(3), 13,
                    i == selecionado ? corTexto : corMuted, Paint.Align.LEFT, i == selecionado);
            }
        }
        @Override public boolean onTouchEvent(MotionEvent e) {
            if (e.getAction() != MotionEvent.ACTION_DOWN) return super.onTouchEvent(e);
            float w = getWidth(), h = getHeight();
            long total = 0; for (long v : valores) total += v;
            if (total <= 0) return true;
            if (e.getX() > w * 0.58f) { // legenda
                float ly = h / 2f - (nomes.length * dp(24)) / 2f;
                int i = (int) ((e.getY() - ly) / dp(24));
                if (i >= 0 && i < nomes.length) { selecionado = i; invalidate(); }
                return true;
            }
            double ang = Math.toDegrees(Math.atan2(e.getY() - h / 2f, e.getX() - w * 0.30f));
            double rel = (ang + 90 + 360) % 360;
            float acc = 0;
            for (int i = 0; i < valores.length; i++) {
                acc += 360f * valores[i] / (float) total;
                if (rel <= acc) { selecionado = i; invalidate(); break; }
            }
            return true;
        }
    }

    /** Linha do saldo acumulado; tocar mostra o saldo daquele dia. */
    public static class Linha extends Base {
        final long[] saldos; final int corLinha;
        int selecionado = -1;
        public Linha(Context c, long[] saldos, int corLinha,
                     int corTexto, int corMuted, int corGrade) {
            super(c, corTexto, corMuted, corGrade);
            this.saldos = saldos; this.corLinha = corLinha;
            selecionado = saldos.length - 1;
            setContentDescription("Gráfico de linha: saldo acumulado. Toque num ponto para ver o saldo do dia.");
        }
        @Override protected void onDraw(Canvas cv) {
            float w = getWidth(), h = getHeight();
            float topo = dp(34), base = h - dp(16), esquerda = dp(8), direita = w - dp(8);
            long min = Long.MAX_VALUE, max = Long.MIN_VALUE;
            for (long s : saldos) { min = Math.min(min, s); max = Math.max(max, s); }
            if (min == max) { min -= 100; max += 100; }
            float prog = progresso();
            p.setStyle(Paint.Style.STROKE); p.setStrokeWidth(dp(1)); p.setColor(corGrade);
            for (int i = 0; i <= 2; i++) {
                float y = topo + (base - topo) * i / 2f;
                cv.drawLine(esquerda, y, direita, y, p);
            }
            int n = saldos.length;
            float[] xs = new float[n], ys = new float[n];
            for (int i = 0; i < n; i++) {
                xs[i] = esquerda + (direita - esquerda) * i / (float) Math.max(1, n - 1);
                ys[i] = base - (base - topo) * (saldos[i] - min) / (float) (max - min);
            }
            int visiveis = Math.max(2, Math.round(n * prog));
            // área sob a linha
            Path area = new Path();
            area.moveTo(xs[0], base);
            for (int i = 0; i < visiveis; i++) area.lineTo(xs[i], ys[i]);
            area.lineTo(xs[visiveis - 1], base); area.close();
            p.setStyle(Paint.Style.FILL);
            p.setColor(Color.argb(36, Color.red(corLinha), Color.green(corLinha), Color.blue(corLinha)));
            cv.drawPath(area, p);
            // linha
            Path linha = new Path();
            linha.moveTo(xs[0], ys[0]);
            for (int i = 1; i < visiveis; i++) linha.lineTo(xs[i], ys[i]);
            p.setStyle(Paint.Style.STROKE); p.setStrokeWidth(dp(3));
            p.setStrokeCap(Paint.Cap.ROUND); p.setStrokeJoin(Paint.Join.ROUND);
            p.setColor(corLinha);
            cv.drawPath(linha, p);
            // ponto selecionado
            if (selecionado >= 0 && selecionado < n) {
                p.setStyle(Paint.Style.FILL); p.setColor(corLinha);
                cv.drawCircle(xs[selecionado], ys[selecionado], dp(6), p);
                p.setColor(Color.WHITE);
                cv.drawCircle(xs[selecionado], ys[selecionado], dp(2.6f), p);
                String quando = selecionado == n - 1 ? "Hoje"
                    : "há " + (n - 1 - selecionado) + " dia(s)";
                texto(cv, quando + ": saldo " + Api.brl(saldos[selecionado]),
                    w / 2f, dp(18), 13.5f, corTexto, Paint.Align.CENTER, true);
            }
        }
        @Override public boolean onTouchEvent(MotionEvent e) {
            if (e.getAction() == MotionEvent.ACTION_DOWN || e.getAction() == MotionEvent.ACTION_MOVE) {
                float esquerda = dp(8), direita = getWidth() - dp(8);
                int i = Math.round((e.getX() - esquerda) / (direita - esquerda) * (saldos.length - 1));
                i = Math.max(0, Math.min(saldos.length - 1, i));
                if (i != selecionado) { selecionado = i; invalidate(); }
                if (getParent() != null) getParent().requestDisallowInterceptTouchEvent(true);
                return true;
            }
            return super.onTouchEvent(e);
        }
    }
}
