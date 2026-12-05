package com.avisosul.app;

import android.app.Activity;
import android.appwidget.AppWidgetManager;
import android.content.Intent;
import android.os.Bundle;
import android.text.Editable;
import android.text.TextWatcher;
import android.view.ViewGroup;
import android.widget.ArrayAdapter;
import android.widget.EditText;
import android.widget.LinearLayout;
import android.widget.ListView;

import org.json.JSONArray;
import org.json.JSONObject;

import java.io.BufferedReader;
import java.io.InputStreamReader;
import java.net.HttpURLConnection;
import java.net.URL;
import java.text.Normalizer;
import java.util.ArrayList;
import java.util.List;
import java.util.Locale;

/** Al agregar el widget: elegir la ciudad (lista de avisosul.com con buscador mientras se escribe). */
public class WidgetConfigActivity extends Activity {
    int id = AppWidgetManager.INVALID_APPWIDGET_ID;
    final List<String[]> todas = new ArrayList<>(), vistas = new ArrayList<>();
    ArrayAdapter<String> ad;

    static String sinTilde(String s) { return Normalizer.normalize(s, Normalizer.Form.NFD).replaceAll("\\p{M}", "").toLowerCase(Locale.ROOT); }

    @Override
    protected void onCreate(Bundle b) {
        super.onCreate(b);
        setResult(RESULT_CANCELED);
        Bundle e = getIntent().getExtras();
        if (e != null) id = e.getInt(AppWidgetManager.EXTRA_APPWIDGET_ID, AppWidgetManager.INVALID_APPWIDGET_ID);
        if (id == AppWidgetManager.INVALID_APPWIDGET_ID) { finish(); return; }
        setTitle(R.string.widget_elegir);
        LinearLayout l = new LinearLayout(this); l.setOrientation(LinearLayout.VERTICAL); l.setPadding(32, 24, 32, 24);
        EditText q = new EditText(this); q.setHint(R.string.widget_buscar); q.setSingleLine(true);
        ListView lv = new ListView(this);
        ad = new ArrayAdapter<>(this, android.R.layout.simple_list_item_1, new ArrayList<>());
        lv.setAdapter(ad);
        l.addView(q, new LinearLayout.LayoutParams(ViewGroup.LayoutParams.MATCH_PARENT, ViewGroup.LayoutParams.WRAP_CONTENT));
        l.addView(lv, new LinearLayout.LayoutParams(ViewGroup.LayoutParams.MATCH_PARENT, 900));
        setContentView(l);
        q.addTextChangedListener(new TextWatcher() {
            public void beforeTextChanged(CharSequence s, int a, int b2, int c) { }
            public void onTextChanged(CharSequence s, int a, int b2, int c) { filtrar(s.toString()); }
            public void afterTextChanged(Editable s) { }
        });
        lv.setOnItemClickListener((p, v, pos, x) -> elegir(vistas.get(pos)[0]));
        new Thread(() -> {
            try {
                HttpURLConnection h = (HttpURLConnection) new URL("https://avisosul.com/api/widget.php?lista=1").openConnection();
                h.setConnectTimeout(10000); h.setReadTimeout(10000);
                BufferedReader r = new BufferedReader(new InputStreamReader(h.getInputStream(), "UTF-8"));
                StringBuilder sb = new StringBuilder(); String ln; while ((ln = r.readLine()) != null) sb.append(ln); r.close();
                JSONArray a = new JSONObject(sb.toString()).getJSONArray("ciudades");
                String pais = Locale.getDefault().getLanguage().equals("es") ? "ar" : "br";
                List<String[]> pri = new ArrayList<>(), seg = new ArrayList<>();
                for (int i = 0; i < a.length(); i++) { JSONObject c = a.getJSONObject(i); String[] x = {c.getString("slug"), c.getString("nombre")}; (c.optString("pais").equals(pais) ? pri : seg).add(x); }
                todas.addAll(pri); todas.addAll(seg);
                runOnUiThread(() -> filtrar(q.getText().toString()));
            } catch (Exception ignored) { }
        }).start();
    }

    void filtrar(String s) {
        String t = sinTilde(s.trim()); vistas.clear(); ad.clear();
        for (String[] c : todas) if (t.isEmpty() || sinTilde(c[1]).contains(t)) { vistas.add(c); ad.add(c[1]); }
        ad.notifyDataSetChanged();
    }

    void elegir(String slug) {
        getSharedPreferences(AvisoWidget.PREFS, MODE_PRIVATE).edit().putString("c" + id, slug).remove("j" + id).apply();
        AppWidgetManager m = AppWidgetManager.getInstance(this);
        AvisoWidget.pintar(this, m, id);
        final int wid = id; final android.content.Context ctx = getApplicationContext();
        new Thread(() -> { AvisoWidget.bajar(ctx, wid); AvisoWidget.pintar(ctx, m, wid); }).start();
        setResult(RESULT_OK, new Intent().putExtra(AppWidgetManager.EXTRA_APPWIDGET_ID, id));
        finish();
    }
}
