package com.avisosul.app;

import android.app.PendingIntent;
import android.appwidget.AppWidgetManager;
import android.appwidget.AppWidgetProvider;
import android.content.ComponentName;
import android.content.Context;
import android.content.Intent;
import android.content.SharedPreferences;
import android.graphics.Color;
import android.net.Uri;
import android.os.Build;
import android.os.Bundle;
import android.util.SizeF;
import android.view.View;
import android.widget.RemoteViews;

import org.json.JSONObject;

import java.io.BufferedReader;
import java.io.InputStreamReader;
import java.net.HttpURLConnection;
import java.net.URL;
import java.text.SimpleDateFormat;
import java.util.Date;
import java.util.HashMap;
import java.util.Locale;
import java.util.Map;

/** Widget de la pantalla de inicio: temperatura, riesgo, granizo de hoy, aviso oficial y rayos de la ciudad elegida.
 *  Se adapta al tamaño: chico (2x1), mediano (4x1 o 3x2) y grande (4x2 o más). Se actualiza cada 30 minutos
 *  (lo mínimo que permite Android) y al tocar el botón de actualizar de la app. Datos: avisosul.com/api/widget.php. */
public class AvisoWidget extends AppWidgetProvider {
    static final String PREFS = "widget";
    static final String ACTUALIZAR = "com.avisosul.app.ACTUALIZAR";
    static final int[] NIVEL = {0xFF34D399, 0xFFFFD23F, 0xFFFF8A1F, 0xFFE8452C};

    /* Nimbus, el asistente: se viste según el tiempo de ahora y pone cara seria/preocupada con riesgo alto (igual que en la app) */
    static final String[] EST = {"nube", "sol", "lluvia", "granizo", "rayo", "viento", "nieve"};
    static final int[][] NIMBUS = {
        {R.drawable.nimbus_nube_c, R.drawable.nimbus_nube_p}, {R.drawable.nimbus_sol_c, R.drawable.nimbus_sol_p},
        {R.drawable.nimbus_lluvia_c, R.drawable.nimbus_lluvia_p}, {R.drawable.nimbus_granizo_c, R.drawable.nimbus_granizo_p},
        {R.drawable.nimbus_rayo_c, R.drawable.nimbus_rayo_p}, {R.drawable.nimbus_viento_c, R.drawable.nimbus_viento_p},
        {R.drawable.nimbus_nieve_c, R.drawable.nimbus_nieve_p}};
    static int nimbus(JSONObject j) {
        if (j == null) return NIMBUS[0][0];
        JSONObject ri = j.optJSONObject("riesgo");
        int n = ri != null ? Math.max(0, Math.min(3, ri.optInt("n"))) : 0;
        String f = ri != null && n > 0 ? ri.optString("f") : "";
        String e = f.equals("granizo") ? "granizo" : f.equals("tormenta") ? "rayo" : f.equals("viento") ? "viento" : f.equals("lluvia") ? "lluvia" : "";   // valores de riesgo.f de api/widget.php
        String c = j.optString("code").toLowerCase(Locale.ROOT), ico = j.optString("ico");
        if (e.isEmpty()) {
            if (c.contains("thunder") || ico.contains("⛈")) e = "rayo";
            else if (c.contains("snow") || c.contains("sleet") || ico.contains("❄")) e = "nieve";
            else if (c.contains("rain") || c.contains("drizzle") || c.contains("shower") || ico.contains("🌧") || ico.contains("🌦")) e = "lluvia";
            else if ((c.startsWith("clearsky") || c.startsWith("fair")) && !c.contains("night") || ico.contains("☀")) e = "sol";
        }
        if (e.isEmpty() && !j.isNull("temp") && j.has("temp") && j.optInt("temp") <= 0) e = "nieve";
        int k = 0; for (int i = 0; i < EST.length; i++) if (EST[i].equals(e)) k = i;
        return NIMBUS[k][n >= 2 ? 1 : 0];
    }
    static PendingIntent abrirChat(Context ctx, int id, String slug, boolean voz) {
        Intent i = new Intent(Intent.ACTION_VIEW, Uri.parse("https://avisosul.com/" + (slug.isEmpty() ? "app" : slug) + "/?src=twa" + (voz ? "#nimbus-voz" : "#nimbus")));
        i.setClassName(ctx, "com.google.androidbrowserhelper.trusted.LauncherActivity");
        return PendingIntent.getActivity(ctx, id * 10 + (voz ? 2 : 1), i, PendingIntent.FLAG_UPDATE_CURRENT | PendingIntent.FLAG_IMMUTABLE);
    }

    static String ciudad(Context c, int id) {
        return c.getSharedPreferences(PREFS, Context.MODE_PRIVATE).getString("c" + id, "");
    }
    static String json(Context c, int id) {
        return c.getSharedPreferences(PREFS, Context.MODE_PRIVATE).getString("j" + id, "");
    }

    @Override
    public void onUpdate(Context ctx, AppWidgetManager m, int[] ids) {
        for (int id : ids) pintar(ctx, m, id);          // primero lo guardado, al instante
        final PendingResult pr = goAsync();
        new Thread(() -> {
            try { for (int id : ids) { bajar(ctx, id); pintar(ctx, m, id); } }
            finally { pr.finish(); }
        }).start();
    }

    @Override
    public void onAppWidgetOptionsChanged(Context ctx, AppWidgetManager m, int id, Bundle o) { pintar(ctx, m, id); }

    @Override
    public void onReceive(Context ctx, Intent i) {
        super.onReceive(ctx, i);
        if (ACTUALIZAR.equals(i.getAction())) actualizarTodos(ctx);
    }

    @Override
    public void onDeleted(Context ctx, int[] ids) {
        SharedPreferences.Editor e = ctx.getSharedPreferences(PREFS, Context.MODE_PRIVATE).edit();
        for (int id : ids) { e.remove("c" + id); e.remove("j" + id); }
        e.apply();
    }

    static void actualizarTodos(Context ctx) {
        AppWidgetManager m = AppWidgetManager.getInstance(ctx);
        int[] ids = m.getAppWidgetIds(new ComponentName(ctx, AvisoWidget.class));
        new Thread(() -> { for (int id : ids) { bajar(ctx, id); pintar(ctx, m, id); } }).start();
    }

    static void bajar(Context ctx, int id) {
        String c = ciudad(ctx, id);
        String lang = Locale.getDefault().getLanguage().equals("es") ? "es" : "pt";
        try {
            URL u = new URL("https://avisosul.com/api/widget.php?lang=" + lang + "&c=" + (c.isEmpty() ? (lang.equals("es") ? "cordoba" : "portoalegre") : c));
            HttpURLConnection h = (HttpURLConnection) u.openConnection();
            h.setConnectTimeout(10000); h.setReadTimeout(10000); h.setRequestProperty("User-Agent", "AvisoSulWidget/1.0");
            if (h.getResponseCode() != 200) return;
            BufferedReader r = new BufferedReader(new InputStreamReader(h.getInputStream(), "UTF-8"));
            StringBuilder sb = new StringBuilder(); String l; while ((l = r.readLine()) != null) sb.append(l); r.close();
            JSONObject j = new JSONObject(sb.toString());
            if (j.optBoolean("ok")) ctx.getSharedPreferences(PREFS, Context.MODE_PRIVATE).edit().putString("j" + id, sb.toString()).apply();
        } catch (Exception ignored) { }
    }

    static void pintar(Context ctx, AppWidgetManager m, int id) {
        JSONObject j = null;
        try { String s = json(ctx, id); if (!s.isEmpty()) j = new JSONObject(s); } catch (Exception ignored) { }
        RemoteViews chico = armar(ctx, R.layout.widget_chico, j, id);
        RemoteViews mediano = armar(ctx, R.layout.widget_mediano, j, id);
        RemoteViews grande = armar(ctx, R.layout.widget_grande, j, id);
        RemoteViews v;
        if (Build.VERSION.SDK_INT >= 31) {
            Map<SizeF, RemoteViews> t = new HashMap<>();
            t.put(new SizeF(100f, 40f), chico);
            t.put(new SizeF(200f, 40f), mediano);
            t.put(new SizeF(250f, 150f), grande);
            v = new RemoteViews(t);
        } else {
            Bundle o = m.getAppWidgetOptions(id);
            int w = o.getInt(AppWidgetManager.OPTION_APPWIDGET_MIN_WIDTH, 250), h = o.getInt(AppWidgetManager.OPTION_APPWIDGET_MAX_HEIGHT, 110);
            v = w < 180 ? chico : (h >= 140 && w >= 230 ? grande : mediano);
        }
        m.updateAppWidget(id, v);
    }

    static RemoteViews armar(Context ctx, int layout, JSONObject j, int id) {
        RemoteViews v = new RemoteViews(ctx.getPackageName(), layout);
        String slug = j != null ? j.optString("slug") : ciudad(ctx, id);
        Intent abrir = new Intent(Intent.ACTION_VIEW, Uri.parse("https://avisosul.com/" + (slug.isEmpty() ? "app" : slug) + "/?src=twa"));
        abrir.setClassName(ctx, "com.google.androidbrowserhelper.trusted.LauncherActivity");
        v.setOnClickPendingIntent(R.id.raiz, PendingIntent.getActivity(ctx, id, abrir, PendingIntent.FLAG_UPDATE_CURRENT | PendingIntent.FLAG_IMMUTABLE));
        v.setImageViewResource(R.id.nimbus, nimbus(j));
        v.setOnClickPendingIntent(R.id.nimbus, abrirChat(ctx, id, slug, false));    // tocar a Nimbus abre la app con su chat
        if (layout == R.layout.widget_grande) {
            v.setOnClickPendingIntent(R.id.btnNimbus, abrirChat(ctx, id, slug, false));
            v.setOnClickPendingIntent(R.id.btnVoz, abrirChat(ctx, id, slug, true));
        }
        if (j == null) {
            v.setTextViewText(R.id.temp, "—");
            v.setTextViewText(R.id.riesgo, ctx.getString(R.string.widget_cargando));
            return v;
        }
        boolean tieneTemp = !j.isNull("temp") && j.has("temp");
        v.setTextViewText(R.id.temp, tieneTemp ? j.optInt("temp") + "°" : "—");
        JSONObject ri = j.optJSONObject("riesgo");
        int n = ri != null ? Math.max(0, Math.min(3, ri.optInt("n"))) : 0;
        v.setTextViewText(R.id.riesgo, ri != null ? ri.optString("txt") : "");
        v.setTextColor(R.id.riesgo, NIVEL[n]);
        if (layout == R.layout.widget_chico) return v;
        v.setTextViewText(R.id.ico, j.optString("ico"));
        String nom = j.optString("nombre");
        if (!j.isNull("dist_km") && j.optInt("dist_km") > 3) nom += " · " + j.optInt("dist_km") + " km";
        v.setTextViewText(R.id.ciudad, nom);
        v.setTextViewText(R.id.maxmin, j.has("max") && !j.isNull("max") ? "↑ " + j.optInt("max") + "°  ↓ " + j.optInt("min") + "°" : "");
        int g = Math.max(0, Math.min(3, j.optInt("granizo")));
        String[] ng = Locale.getDefault().getLanguage().equals("es") ? new String[]{"bajo", "moderado", "alto", "muy alto"} : new String[]{"baixo", "moderado", "alto", "muito alto"};
        v.setTextViewText(R.id.granizo, ctx.getString(R.string.granizo) + ": " + ng[g]);
        v.setTextColor(R.id.granizo, g > 0 ? NIVEL[g] : 0xFFA9BCD0);
        if (ri != null && "granizo".equals(ri.optString("f"))) v.setTextViewText(R.id.granizo, "");   // ya lo dice el riesgo
        if (layout == R.layout.widget_mediano) return v;
        JSONObject av = j.optJSONObject("aviso");
        if (av != null) {
            String niv = av.optString("nivel");
            int c = niv.equals("rojo") ? NIVEL[3] : niv.equals("naranja") ? NIVEL[2] : NIVEL[1];
            v.setInt(R.id.puntoAviso, "setColorFilter", c);
            String hasta = av.optString("hasta");
            String hh = hasta.length() >= 16 ? hasta.substring(11, 16) : "";
            v.setTextViewText(R.id.aviso, av.optString("titulo") + (hh.isEmpty() ? "" : " · " + ctx.getString(R.string.hasta) + " " + hh));
        } else {
            v.setInt(R.id.puntoAviso, "setColorFilter", NIVEL[0]);
            v.setTextViewText(R.id.aviso, ctx.getString(R.string.sin_aviso));
        }
        JSONObject ry = j.optJSONObject("rayos");
        if (ry != null && ry.optInt("n10") > 0) {
            String t = ctx.getString(R.string.rayos_km, ry.optInt("n10"), ry.optInt("km"));
            if (!ry.isNull("llega_min")) t += " · " + ctx.getString(R.string.llega, ry.optInt("llega_min"));
            v.setTextViewText(R.id.rayos, t);
        } else v.setTextViewText(R.id.rayos, "");
        v.setTextViewText(R.id.act, ctx.getString(R.string.act, new SimpleDateFormat("HH:mm", Locale.getDefault()).format(new Date(j.optLong("t") * 1000))));
        return v;
    }
}
