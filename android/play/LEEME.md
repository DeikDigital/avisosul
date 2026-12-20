# Subir la app a Google Play sin arrastrar archivos

El workflow `.github/workflows/android.yml` arma la app, la **abre en un emulador** (Android 14 con Chrome) y,
si no se cierra, puede **subirla sola a la prueba cerrada** por la API de Google Play.

## Paso único (lo hace Deik una sola vez)

1. Google Cloud (con la cuenta dueña de Play): crear un proyecto o usar uno, habilitar
   **Google Play Android Developer API**, crear una **cuenta de servicio** (sin roles de Cloud) y bajarle una **clave JSON**.
2. Play Console → **Usuarios y permisos** → **Invitar usuarios nuevos** → pegar el mail de la cuenta de servicio
   (termina en `iam.gserviceaccount.com`) → pestaña **Permisos de la app**: Aviso Sul, con
   "Publicar apps en pistas de prueba" y "Administrar pistas de prueba". Invitar.
3. GitHub → deikdigital/avisosul → Settings → Secrets and variables → Actions → **New repository secret**:
   nombre `PLAY_SERVICE_ACCOUNT_JSON`, valor = todo el contenido del archivo JSON. Después borrar el JSON de la compu.

La clave nunca va al repositorio.

## Cómo se sube una versión

Actions → "Aviso Sul - app de Android" → **Run workflow** → marcar "Subir a Google Play".
Si la prueba del emulador falla, no se sube nada. Las notas de la versión salen de `android/play/notas/`
(`whatsnew-es-419`, `whatsnew-pt-BR`): actualizarlas antes de cada versión.

## Antes de cada versión

- `res/xml/filepaths.xml` tiene que tener `<files-path name="twa_splash" path="twa_splash/" />`
  (sin eso la app se cierra al abrir; pasó con la 1.1.12). La prueba del emulador lo detecta.
