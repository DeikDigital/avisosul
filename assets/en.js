/* Hail Ahead — versión en inglés de la app.
   La app trabaja en español por dentro (data-lang="es"); este archivo traduce lo que se ve:
   nodos de texto, bloques con negritas, atributos, mensajes nuevos (MutationObserver) y fechas.
   Se activa con html[data-en] (dominio hailahead.com o ?lang=en). Diccionario: español → inglés. */
(function () {
  var R = document.documentElement;
  if (!R.hasAttribute('data-en')) return;
  var MARCA_EN = 'Hail Ahead';

  var D = {
    'Días con rayos, avisos o reportes de vecinos desde el 1/12/2026, en cada uno de tus lugares.': 'Days with lightning, warnings or neighbour reports since 1/12/2026, at each of your places.',
    'Todavía no registramos tormentas cerca de este lugar esta temporada.': 'No storms recorded near this place yet this season.',
    'No tenemos permiso de ubicación: elegí uno de tus lugares.': 'No location permission: pick one of your places.',
    ' rayos a menos de 20 km': ' lightning strikes within 20 km', 'el más cercano a ': 'closest at ', 'Avisos oficiales de ': 'Official warnings for ',
    'Tormenta encima ahora': 'Storm overhead now', 'Tormenta entre las ': 'Storm between ', ' y las ': ' and ', 'estimado': 'estimate',
    '% de descuento': '% off', 'Después vuelve a ': 'Then back to ', 'hasta el ': 'until ', 'horas.': 'hours.',
    'lo vieron': 'saw it', 'reportes coinciden': 'reports match', 'reportes en 5 min': 'reports in 5 min',
    '· cambiar ciudad o ubicación': '· change city or location', '(próx. 24 h)': '(next 24 h)', '(próx. 12 h)': '(next 12 h)', ', hasta las ': ', until ',
    ', la ciudad con avisos más cercana (': ', the nearest city with warnings (',
    '. Activá la ubicación para verlo donde estás.': '. Turn on location to see it where you are.',
    '. No recibir un aviso no significa que no haya riesgo.': '. No alert does not mean no risk.',
    '. Puede tardar 1 o 2 minutos.': '. It can take a minute or two.', '/año': '/year', '/mes': '/month',
    'Abriendo Mercado Pago…': 'Opening checkout…', 'Abriendo el pago seguro de Hotmart. Usá el email ': 'Opening secure checkout. Use the email ',
    'Abriendo el pago seguro…': 'Opening secure checkout…', 'Abrilo en Safari': 'Open it in Safari', 'Abrir ': 'Open ',
    'Abrir en Chrome': 'Open in Chrome',
    'Acepto recibir avisos de Aviso Sul por WhatsApp. Puedo dejar de recibirlos cuando quiera escribiendo PARAR.': 'I agree to receive Hail Ahead alerts on WhatsApp. I can stop them anytime by sending STOP.',
    'Activadas en este dispositivo.': 'On for this device.', 'Activar aviso': 'Turn on alert', 'Activar notificaciones': 'Turn on notifications',
    'Activo en ': 'Active in ', 'Activá Aviso Sul': 'Turn on Hail Ahead',
    'Activá el aviso y enterate antes de la próxima tormenta, aunque la app esté cerrada.': 'Turn on alerts and hear about the next storm first, even when the app is closed.',
    'Activá tu Premium': 'Activate Premium', 'Actualizado ': 'Updated ', 'Actuá a tiempo. Tu familia, tranquila.': 'Act in time. Keep your family safe.',
    'Agendar mi WhatsApp': 'Add my WhatsApp', 'Agendá tu WhatsApp para recibir alertas': 'Add your WhatsApp to get alerts',
    'Agregar a la pantalla de inicio': 'Add to home screen', 'Agregar número de WhatsApp': 'Add WhatsApp number', 'Agregá ': 'Add ',
    'Agregá un acceso directo en la pantalla de inicio: se abre como una app y ves las alertas al instante. No se descarga nada ni ocupa memoria.': 'Add a shortcut to your home screen: it opens like an app and shows alerts instantly. Nothing to download, no storage used.',
    'Ahora': 'Now', 'Ahora ': 'Now ', 'Ahora en tu ubicación': 'Now at your location', 'Ahora estás en la versión gratis. Ya no tenés:': 'You are now on the free version. You no longer have:',
    'Ahora no': 'Not now', 'Ajustes': 'Settings', 'Alarmas propias y horario de silencio': 'Custom alarms and quiet hours',
    'Alerta donde estás ahora': 'Alert where you are now', 'Alertar a vecinos': 'Alert neighbours', 'Alertar familia': 'Alert family',
    'Alertas en tu WhatsApp': 'Alerts on WhatsApp', 'Alertas por WhatsApp y hasta 10 lugares son Premium.': 'WhatsApp alerts and up to 10 places are Premium.',
    'Amarillo': 'Yellow', 'Anual': 'Yearly', 'Aparecé ante quienes siguen el tiempo en el Sur. Escribinos.': 'Reach people who follow the weather. Write to us.',
    'Apariencia': 'Appearance', 'Aplicar': 'Apply', 'Armando el reporte con ubicación, hora y temperatura…': 'Building the report with location, time and temperature…',
    'Arveja': 'Pea', 'Asistente del tiempo con IA': 'AI weather assistant',
    'Así tus lugares, tu ciudad y tus ajustes quedan guardados y los recuperás en cualquier celular.': 'Your places, city and settings are saved and you can get them back on any phone.',
    'Auto': 'Auto', 'Automático sigue la hora del día': 'Auto follows the time of day', 'Avisame de este lugar en la app': 'Alert me about this place in the app',
    'Avisame de riesgos aquí por WhatsApp': 'Alert me about risks here on WhatsApp', 'Avisar con foto o video': 'Report with photo or video',
    'Avisar con foto, video y mensaje': 'Report with photo, video and message', 'Avisarme desde': 'Alert me from', 'Avisarme hasta': 'Alert me until',
    'Aviso la noche anterior': 'Heads-up the night before', 'Avisos': 'Alerts', 'Avisos + radar': 'Alerts + radar',
    'Avisos gratis en tu WhatsApp: ': 'Free alerts on WhatsApp: ', 'Avisos gratis en tu celular: ': 'Free alerts on your phone: ',
    'Avisos oficiales en el mapa y texto oficial': 'Official warnings on the map, with the official text', 'Avisos oficiales registrados ese día': 'Official warnings recorded that day',
    'Bolita': 'Marble', 'Buscando tu ubicación precisa…': 'Finding your exact location…', 'Buscando tu ubicación…': 'Finding your location…',
    'Buscando…': 'Searching…', 'Buscar': 'Search', 'Calle inundada': 'Flooded street', 'Calor extremo': 'Extreme heat', 'Canal en Telegram': 'Telegram channel',
    'Cancelar': 'Cancel', 'Casa, Trabajo, Campo…': 'Home, Work, Farm…', 'Cerrar': 'Close', 'Cerrar sesión': 'Sign out',
    'Ciudad con avisos oficiales en la app': 'City covered by the app', 'Claro': 'Light', 'Compartir alertas con familia y amigos': 'Share alerts with family and friends',
    'Compartí alertas por WhatsApp, con foto y video.': 'Share alerts on WhatsApp, with photo and video.',
    'Con Premium recibís los próximos avisos también por WhatsApp.': 'With Premium you also get the next alerts on WhatsApp.',
    'Condiciones y próxima hora: modelo de pronóstico de MET Norway (CC BY 4.0). No es una medición local.': 'Conditions and next hour: MET Norway forecast model (CC BY 4.0). Not a local measurement.',
    'Confirmando tu pago…': 'Confirming your payment…', 'Confirmá tu email': 'Confirm your email', 'Consultando avisos oficiales…': 'Checking warnings…',
    'Consultando…': 'Checking…', 'Consultar otro lugar': 'Check another place', 'Contá qué está pasando (opcional)': 'Say what is happening (optional)',
    'Copiar enlace': 'Copy link', 'Copiá el enlace con el botón de abajo y pegalo en Safari.': 'Copy the link with the button below and paste it into Safari.',
    'Crear cuenta o entrar': 'Create account or sign in', 'Creá tu cuenta en Aviso Sul en un toque': 'Create your Hail Ahead account in one tap',
    'Cuenta eliminada.': 'Account deleted.', 'Cuenta: ': 'Account: ', 'Cuentas oficiales en X: Defensa Civil, meteorología, policía y municipio.': 'Official accounts on X: emergency services, weather bureau, police and council.',
    'Cuidá a tu familia y amigos': 'Look after family and friends', 'Código incorrecto o vencido.': 'Wrong or expired code.', 'Código no válido.': 'Invalid code.',
    'De noche': 'At night', 'Dejar de recibir': 'Stop receiving', 'Demasiados intentos. Probá en un rato.': 'Too many attempts. Try again later.',
    'Denunciar contenido inapropiado': 'Report inappropriate content', 'Desactivado para este lugar.': 'Turned off for this place.',
    'Desde mañana seguís en la versión gratis. Vas a dejar de tener:': 'From tomorrow you will be on the free version. You will lose:',
    'Distancia del aviso a tus lugares': 'Distance from the warning to your places', 'Donde estoy ahora': 'Where I am now', 'Donde estás ahora': 'Where you are now',
    'El archivo es muy pesado (máximo 25 MB).': 'The file is too large (25 MB max).', 'El aviso te llega por WhatsApp, aunque no abras la app.': 'The alert reaches you on WhatsApp, even if you never open the app.',
    'El ideal para vos': 'Best for you', 'El servicio se enciende en estos días: cuando esté, acá aparece el botón para activarlo.': 'This service starts soon: when it does, the button to turn it on will appear here.',
    'Elegí según tu cuenta o tarjeta, no según dónde estés.': 'Choose by your account or card, not by where you are.', 'Elegí tu ciudad o ubicación': 'Choose your city or location',
    'Eliminando…': 'Deleting…', 'Eliminar mi cuenta': 'Delete my account', 'En iPhone el aviso llega si agregás la app a la pantalla de inicio.': 'On iPhone, alerts arrive once you add the app to your home screen.',
    'Enlace copiado ✓': 'Link copied ✓', 'Entendido': 'Got it', 'Entrando…': 'Signing in…', 'Entrar': 'Sign in',
    'Entrá con tu cuenta (el email con el que pagaste) para activar Premium.': 'Sign in with your account (the email you paid with) to activate Premium.',
    'Enviando el código…': 'Sending the code…', 'Enviar': 'Send', 'Enviar ': 'Send ', 'Enviar reporte': 'Send report',
    'Es un resumen de datos públicos, no un certificado oficial ni una pericia. El registro empieza el 24/11/2026.': 'This is a summary of public data, not an official certificate or an assessment.',
    'Escribí y elegí entre las sugerencias': 'Type and pick a suggestion', 'Ese archivo no se puede subir. Probá con una foto o un video más corto.': 'That file cannot be uploaded. Try a photo or a shorter video.',
    'Ese código ya venció.': 'That code has expired.',
    'Esta app es un servicio independiente: no es un organismo del gobierno ni habla en nombre del SMN ni del INMET. En una emergencia, llamá al 911 o a Defensa Civil de tu provincia.': 'Hail Ahead is an independent service. It is not a government agency and is not affiliated with the Bureau of Meteorology. In an emergency call 000, or the SES on 132 500 for storm and flood help.',
    'Estado en vivo no disponible en este momento. Consultá la fuente oficial.': 'For official warnings, check bom.gov.au.',
    'Este código ya se usó en esta cuenta.': 'This code was already used on this account.',
    'Este lugar está fuera de las ciudades donde seguimos los avisos oficiales: mostramos solo el pronóstico.': 'This place is outside the cities we cover: showing the forecast only.',
    'Este navegador no admite notificaciones. En iPhone, primero instalá la página en la pantalla de inicio.': 'This browser does not support notifications. On iPhone, first add the page to your home screen.',
    'Este navegador no admite ubicación.': 'This browser does not support location.', 'Este navegador no da la ubicación.': 'This browser does not share location.',
    'Este navegador no deja enviar la foto o el video desde la página. Quitalo para mandar solo el texto.': 'This browser cannot send the photo or video from the page. Remove it to send just the text.',
    'Estimación propia a partir del pronóstico y de los avisos oficiales vigentes. No reemplaza los avisos oficiales.': 'Our own estimate from the forecast. It does not replace official warnings.',
    'Esto borra para siempre tu email, tus ajustes (ciudad, lugares, idioma), tu número de WhatsApp y las notificaciones. No se puede deshacer. Se conserva solo el registro de pagos de Premium, por obligación contable.': 'This permanently deletes your email, settings (city, places, language), WhatsApp number and notifications. It cannot be undone. Only the Premium payment record is kept, as required for accounting.',
    'Estás dentro de Instagram o Facebook: desde acá no se puede agregar a la pantalla.': 'You are inside Instagram or Facebook: you cannot add to the home screen from here.',
    'Extremo': 'Extreme', 'Foto': 'Photo', 'Frío y helada': 'Cold and frost', 'Fuentes oficiales': 'Official sources', 'Garantía de 7 días': '7-day guarantee', '7 días gratis': '7 days free', 'en el plan mensual o anual. Cancelá antes del día 8 y no pagás nada.': 'on the monthly or yearly plan. Cancel before day 8 and pay nothing.',
    'Garantía de 7 días: si no te gusta, pedís el reembolso y Hotmart te devuelve el 100 %.': '7-day guarantee: if you do not like it, ask for a full refund.',
    'Generar': 'Generate', 'Gracias. Lo revisamos y ya no lo vas a ver.': 'Thanks. We will review it and you will not see it again.', 'Granizo': 'Hail',
    'Guardado. Se activa cuando confirmes tu WhatsApp.': 'Saved. It starts once you confirm your WhatsApp.', 'Hace 1 h': '1 h ago', 'Hace 2 h': '2 h ago', 'Hace 30 min': '30 min ago',
    'Hasta las ': 'Until ', 'Hay una tormenta a ': 'There is a storm ', 'Historial de la temporada por lugar': 'Season history by place',
    'Hora en que la tormenta llega a cada lugar': 'When the storm reaches each place', 'Hoy': 'Today', 'Hoy en ': 'Today in ', 'Hoy: máx ': 'Today: high ', 'Huevo': 'Egg',
    'Imagen del satélite GOES-19 de las últimas 2 horas: las nubes más frías (colores) son las tormentas. Tocá ▶. Fuente: NASA GIBS / NOAA.': 'Satellite image of the last 2 hours: the coldest clouds (in colour) are the storms. Tap ▶. Source: NASA GIBS.',
    'Imprimir o guardar PDF': 'Print or save as PDF', 'Informe para el seguro': 'Insurance report', 'Inicio': 'Home', 'Ir a Ajustes': 'Go to Settings',
    'La foto o el video va con un reporte de Aviso Sul: alerta, ubicación precisa, día, hora y temperatura.': 'The photo or video goes with a Hail Ahead report: alert, exact location, date, time and temperature.',
    'Listo: queda el ícono de ': 'Done: the icon is on your screen: ', 'Listo: quedó en Mis lugares y te avisamos por la app si hay un aviso oficial ahí.': 'Done: it is in My places and the app will alert you if there is a risk there.',
    'Listo: si hay un aviso oficial para este lugar, te llega al WhatsApp.': 'Done: if there is a risk for this place, it reaches your WhatsApp.', 'Listo: te avisamos aunque la app esté cerrada.': 'Done: we will alert you even when the app is closed.',
    'Llegaste al máximo de 10 lugares.': 'You have reached the 10-place limit.', 'Llegaste al máximo de 10 lugares. Quitá alguno en Mis lugares.': 'You have reached the 10-place limit. Remove one in My places.',
    'Llueve': 'Raining', 'Lluvia': 'Rain', 'Lluvia e inundación': 'Rain and flooding', 'Lluvia estimada ': 'Expected rain ', 'Lluvias e inundaciones': 'Rain and floods',
    'Los avisos meteorológicos que muestra esta app vienen de organismos públicos. Consultá siempre la fuente original:': 'Always check official warnings at the source:',
    'Los avisos por WhatsApp son de Premium: activá Premium con tu cuenta y volvé a intentar.': 'WhatsApp alerts are Premium: activate Premium on your account and try again.',
    'Los avisos por la app y por WhatsApp están disponibles para los lugares cerca de nuestras ciudades.': 'App and WhatsApp alerts are available for places near the cities we cover.',
    'Los reportes se borran a los 3 días, con la foto o el video. Guardamos el día, la hora y el punto (con precisión de unos 100 m), pero no quién lo envió. Con 2 confirmaciones, el reporte queda marcado como confirmado.': 'Reports are deleted after 3 days, with the photo or video. We keep the date, time and spot (to about 100 m), but not who sent it. With 2 confirmations, a report is marked as confirmed.',
    'Mapa interactivo de Windy (modelo ECMWF). Para ver los avisos oficiales, volvé a "Avisos + radar".': 'Interactive Windy map (ECMWF model). For alerts, go back to "Alerts + radar".',
    'Marcá que aceptás recibir los avisos.': 'Tick the box to agree to receive alerts.', 'Mañana termina tu prueba Premium': 'Your Premium trial ends tomorrow', 'Mensual': 'Monthly',
    'Mi lugar': 'My place', 'Mi ubicación': 'My location', 'Mi ubicación actual': 'My current location', 'Mi ubicación precisa': 'My exact location', 'Mirá cómo está el tiempo en ': 'See the weather in ',
    'Mirá el riesgo del punto exacto con el GPS, no solo de la ciudad.': 'See the risk at your exact GPS spot, not just the city.', 'Mis lugares': 'My places', 'Moderado': 'Moderate',
    'Monitoreá hasta 10 lugares extra': 'Watch up to 10 extra places', 'Mostrar acá lo último de ': 'Show the latest from ', 'Máx ': 'High ', 'Mín ': 'Low ',
    'Nadie reportó nada en este radio en los últimos 3 días.': 'Nobody has reported anything nearby in the last 3 days.', 'Naranja': 'Orange', 'Nevadas': 'Snow',
    'Ningún aviso oficial vigente toca este punto.': 'For official warnings at this spot, check bom.gov.au.', 'Nivel del aviso oficial': 'Warning level',
    'No encontramos ese lugar. Probá con la ciudad y el país.': 'We could not find that place. Try the city and country.', 'No hay avisos oficiales registrados para ese día en esta ciudad.': 'No warnings recorded for that day in this city.',
    'No hay ninguna cuenta abierta en este dispositivo.': 'No account is signed in on this device.', 'No se pudieron cargar los reportes.': 'Could not load reports.',
    'No se pudo abrir el pago. Probá de nuevo en un rato.': 'Could not open checkout. Try again shortly.', 'No se pudo buscar. Revisá la conexión.': 'Search failed. Check your connection.',
    'No se pudo eliminar. Probá de nuevo o escribí a contato@avisosul.com.': 'Could not delete. Try again or write to contato@avisosul.com.', 'No se pudo entrar con Google.': 'Could not sign in with Google.',
    'No se pudo enviar el código. Probá de nuevo.': 'Could not send the code. Try again.', 'No se pudo enviar. Probá de nuevo.': 'Could not send. Try again.',
    'No se pudo enviar. Revisá la conexión.': 'Could not send. Check your connection.', 'No se pudo guardar. Revisá el número.': 'Could not save. Check the number.',
    'No se pudo guardar. Revisá la conexión.': 'Could not save. Check your connection.', 'No se pudo guardar. Revisá tu WhatsApp en Ajustes.': 'Could not save. Check your WhatsApp in Settings.',
    'No se pudo leer el registro. Probá de nuevo en un momento.': 'Could not read the record. Try again in a moment.', 'No se pudo obtener la ubicación.': 'Could not get your location.',
    'No se pudo obtener la ubicación. Revisá el permiso.': 'Could not get your location. Check the permission.', 'No se pudo revisar el código. Revisá la conexión.': 'Could not check the code. Check your connection.',
    'No tenemos permiso de ubicación. Escribí el lugar.': 'No location permission. Type the place.', 'Noticias oficiales de la zona': 'Official local news', 'Notificaciones': 'Notifications',
    'Notificaciones activadas para ': 'Notifications on for ', 'Nuez': 'Walnut', 'Oscuro': 'Dark', 'Otras ubicaciones': 'Other locations', 'Otro': 'Other', 'Otro lugar': 'Another place',
    'Otros avisos vigentes en el sur': 'Other current warnings nearby', 'Pagar con Mercado Pago': 'Pay', 'Pagar con Pix o tarjeta': 'Pay by card', 'Pagar en dólares con tarjeta': 'Pay by card', 'Probá Premium gratis 7 días': 'Try Premium free for 7 days', 'Activá Premium gratis por tiempo limitado': 'Get Premium free for a limited time', 'Ya tenés Premium gratis en este dispositivo. Te avisamos antes de que empiece el cobro.': 'You already have free Premium on this device. We will let you know before billing starts.', '¡Listo! Tenés Premium gratis por tiempo limitado en este dispositivo. Te avisamos 7 días antes de que termine.': 'Done! You have free Premium for a limited time on this device. We will tell you 7 days before it ends.', 'Ya se puede pagar Premium. Tu Premium gratis sigue 7 días más.': 'Premium can now be paid for. Your free Premium continues for 7 more days.', 'Ya usaste la prueba gratis en este dispositivo. Te avisamos cuando se habilite el pago.': 'You have already used the free trial on this device. We will let you know when paid plans open.', '¡Listo! Tenés Premium gratis por 7 días en este dispositivo.': 'Done! You have free Premium for 14 days on this device.',
    'Pago único, no se renueva solo. Tenés 10 días para arrepentirte y pedir la devolución.': 'One-off payment, no auto-renewal. You have 10 days to change your mind and get a refund.',
    'Pagás en dólares · ': 'Prices in US dollars · ', 'Para ': 'For ', 'Para abrir directo la ciudad más cercana. No guardamos tu ubicación.': 'To open the nearest city straight away. We do not store your location.',
    'Para avisarte cuando aparece un aviso oficial nuevo.': 'To alert you when a new risk appears.', 'Para el verano': 'For summer', 'Para mostrarte el tiempo de tu punto exacto. No se guarda.': 'To show the weather at your exact spot. It is not stored.',
    'Para pagar y activar Premium te mandamos un código de 6 números (o entrá con Google). Si no lo ves en 1 minuto, revisá la carpeta de spam o correo no deseado.': 'To pay and activate Premium we send you a 6-digit code (or sign in with Google). If it does not arrive within a minute, check your spam folder.',
    'Para reportar hace falta la ubicación del celular.': 'Reporting needs your phone location.', 'Para reportar hace falta permitir la ubicación.': 'Reporting needs location permission.',
    'Para un viaje o el finde: avisa hasta la fecha que elijas y después se borra solo.': 'For a trip or the weekend: alerts until the date you choose, then it removes itself.',
    'Pasate a Premium': 'Go Premium', 'Permiso no concedido. Se puede cambiar en los ajustes del navegador.': 'Permission not granted. You can change it in your browser settings.',
    'Permisos': 'Permissions', 'Permisos de este dispositivo.': 'Permissions on this device.', 'Permitir y continuar': 'Allow and continue', 'Política de privacidad': 'Privacy policy',
    'Precio de tormenta: termina en ': 'Storm price: ends in ', 'Premium': 'Premium', 'Primero abrilo en tu navegador': 'Open it in your browser first',
    'Primero agendá tu WhatsApp en Ajustes.': 'First add your WhatsApp in Settings.', 'Primero creá tu cuenta: el pago se activa con ese mismo email.': 'Create your account first: payment is linked to that email.',
    'Probalo 7 días sin riesgo': 'Try it risk-free for 7 days', 'Pronto': 'Soon', 'Pronóstico en tu punto exacto': 'Forecast at your exact spot', 'Pronóstico no disponible ahora.': 'Forecast unavailable right now.',
    'Pronóstico: Open-Meteo. Avisos: INMET y SMN. Estimación propia, no reemplaza a los avisos oficiales.': 'Forecast: ECMWF and MET Norway. Our own estimate, it does not replace official warnings.',
    'Próxima hora': 'Next hour', 'Próximas 12 horas, con avisos oficiales': 'Next 12 hours', 'Próximas 12 horas, según el pronóstico': 'Next 12 hours, from the forecast', 'Próximas 2 horas': 'Next 2 hours',
    'Próximos 7 días': 'Next 7 days', 'Publicidad': 'Advertising', 'Puntos amarillos: rayos del satélite GOES-19 (NOAA), dato de las ': 'Yellow dots: satellite lightning, as of ',
    'Quedaste anotado con el ': 'You are signed up with ', 'Quedó en Mis lugares. Activá las notificaciones en Ajustes para que te lleguen los avisos.': 'Saved to My places. Turn on notifications in Settings to get alerts.',
    'Quiero el precio de fundador': 'Lock in the founder price', 'Quiero este plan': 'I want this plan', 'Quitar': 'Remove', 'Qué hacer (instrucciones oficiales)': 'What to do',
    'Qué te avisamos': 'What we alert you about',
    'Radar de las últimas 2 horas: tocá ▶ para ver hacia dónde se mueve la lluvia. Debajo, las nubes de tormenta vistas por el satélite GOES-19. Fuentes: RainViewer y NASA GIBS / NOAA. No reemplaza los avisos oficiales.': 'Radar for the last 2 hours: tap ▶ to see where the rain is heading. Below, storm clouds seen from satellite. Sources: RainViewer and NASA GIBS. It does not replace official warnings.',
    'Radar de lluvia': 'Rain radar', 'Rayos': 'Lightning', 'Rayos cerca tuyo, a la distancia que elijas': 'Lightning near you, at the distance you choose', 'Recibir código': 'Get code',
    'Reportar lo que está pasando': 'Report what is happening', 'Reportes de vecinos · últimas 3 h': 'Neighbour reports · last 3 h', 'Revisando el código…': 'Checking the code…', 'Revisando…': 'Checking…',
    'Revisá el email.': 'Check the email.', 'Revisá el número: con código de área.': 'Check the number: include the area code.', 'Riesgo climatológico ahora': 'Weather risk now',
    'Riesgo climatológico de las próximas 12 horas': 'Weather risk for the next 12 hours', 'Riesgo climatológico · 12 h': 'Weather risk · 12 h', 'Riesgo hoy en este lugar': 'Risk today at this place',
    'Rojo': 'Red', 'Ráfagas ': 'Gusts ', 'Se abre WhatsApp con tu respuesta: mandásela a quien te pasó la app y, si querés, sumá un comentario.': 'WhatsApp opens with your answer: send it to whoever shared the app, and add a comment if you like.',
    'Se envía con tu ubicación precisa': 'Sent with your exact location', 'Seguir el canal en WhatsApp': 'Follow the WhatsApp channel', 'Según tu ubicación en tiempo real.': 'Based on your live location.',
    'Sensación ': 'Feels like ', 'Si no te gusta, pedís el reembolso dentro de los 7 días y Hotmart te devuelve el 100 %.': 'If you do not like it, ask for a refund within 7 days and get 100 % back.',
    'Si ya pagaste, confirmá tu email con un código de 6 números y Premium queda activo en este celular. Tiene que ser el mismo email de la compra. Si no ves el código en 1 minuto, revisá spam.': 'If you have already paid, confirm your email with a 6-digit code and Premium turns on for this phone. Use the same email as your purchase. If the code does not arrive within a minute, check spam.',
    'Si ya sos Premium, entrá con tu cuenta y todo queda activo acá.': 'Already Premium? Sign in and everything turns on here.',
    'Siguen gratis: avisos oficiales, riesgo climatológico, pronóstico e informe para el seguro.': 'Still free: weather risk, forecast and the insurance report.',
    'Siguen gratis: avisos oficiales, riesgo, pronóstico y Alerta de vecinos (reportar y confirmar).': 'Still free: risk, forecast and neighbour alerts (report and confirm).',
    'Silencio de': 'Quiet from', 'Sin avisos oficiales': 'Official warnings: bom.gov.au', 'Sin avisos oficiales del INMET ni del SMN para este punto ahora.': 'No warnings for this spot right now.',
    'Sin avisos oficiales vigentes': 'Official warnings: see bom.gov.au', 'Sin avisos oficiales vigentes en la región.': 'For official warnings, check bom.gov.au.', 'Sin avisos oficiales vigentes.': 'For official warnings, check bom.gov.au.',
    'Sin conexión.': 'Offline.', 'Sin conexión. Probá de nuevo.': 'Offline. Try again.', 'Sin cuenta: tus ajustes quedan solo en este celular.': 'Without an account, your settings stay on this phone only.',
    'Sin lluvia prevista': 'No rain expected', 'Sin publicidad': 'No ads', 'Sin rayos a menos de 40 km en los últimos 15 min.': 'Live lightning is not available in Australia yet.',
    'Sin resultados todavía: seguí escribiendo.': 'No results yet: keep typing.', 'Sin riesgo': 'No risk', 'Sin riesgo ahora': 'No risk now', 'Sin validar': 'Unconfirmed',
    'Solicitar precio y condiciones por mail': 'Ask for prices and terms by email', 'Solo por unos días': 'Only for a few days', 'Solo te despertamos si el aviso es extremo.': 'We only wake you for extreme alerts.',
    'Subiendo…': 'Uploading…', 'Sí, eliminar definitivamente': 'Yes, delete permanently', 'Tamaño de la piedra': 'Hailstone size',
    'Te avisa cuando aparece un aviso oficial nuevo mientras la app está abierta o instalada.': 'Alerts you when a new risk appears while the app is open or installed.', 'Te avisamos a cualquier hora.': 'We alert you at any hour.',
    'Te aviso de este lugar en la app · Activado': 'App alerts for this place · On', 'Te aviso de riesgos aquí por WhatsApp · Activado': 'WhatsApp alerts for this place · On',
    'Te mandamos un código de 6 números a ': 'We sent a 6-digit code to ', 'Te mostramos ': 'Showing ', 'Temperatura': 'Temperature', 'Temporada': 'Season', 'Tené ': 'Get ',
    'Texto oficial de los avisos que te tocan': 'Official text of the warnings that affect you', 'Tocar en el mapa': 'Tap on the map', 'Tocá el lugar en el mapa de abajo.': 'Tap the place on the map below.',
    'Todavía no agregaste lugares.': 'You have not added any places yet.', 'Todavía no cubrimos tu zona. La ciudad más cercana es ': 'We do not cover your area yet. The nearest city is ',
    'Todavía no llegó la confirmación. Con Pix o tarjeta suele ser al instante. Volvé a tocar "Ya pagué" en unos minutos.': 'The confirmation has not arrived yet. Card payments are usually instant. Tap "I have paid" again in a few minutes.',
    'Todavía no llegó la confirmación. Con tarjeta o dinero en cuenta es al instante; en efectivo puede tardar hasta 2 días hábiles. Volvé a tocar "Ya pagué" más tarde.': 'The confirmation has not arrived yet. Tap "I have paid" again later.',
    'Tormenta eléctrica': 'Thunderstorm', 'Tu casa, el trabajo, la casa de tu mamá, la costa.': 'Your home, work, your mum’s place, the beach house.', 'Tu cuenta': 'Your account',
    'Tu cuenta y tus datos': 'Your account and data', 'Tu prueba Premium terminó': 'Your Premium trial has ended', 'Tu punto exacto por GPS. Pronóstico: Open-Meteo. Los avisos oficiales son los de ': 'Your exact GPS spot. Forecast: ECMWF and MET Norway. Warnings shown are for ',
    'Términos de uso': 'Terms of use', 'Reembolsos': 'Refunds', 'Ubicación': 'Location', 'Ubicación precisa': 'Exact location', 'Ubicación precisa, estés donde estés': 'Exact location, wherever you are',
    'Un toque y queda el ícono en tu pantalla de inicio, sin ocupar memoria.': 'One tap and the icon is on your home screen, using no storage.', 'Usalo en tu celular': 'Use it on your phone',
    'Usar mi ubicación': 'Use my location', 'Usar mi ubicación actual': 'Use my current location', 'Uso sin publicidad': 'Ad-free', 'Vale para las notificaciones y para el WhatsApp.': 'Applies to notifications and WhatsApp.',
    'Validado': 'Confirmed', 'Ver': 'View', 'Ver Premium': 'See Premium', 'Ver cómo': 'Show me how', 'Ver detalle': 'See details', 'Ver el aviso oficial en INMET': 'See the official warning',
    'Ver el día': 'See the day', 'Ver en ': 'See on ', 'Ver en INMET': 'See official source', 'Ver en X': 'See on X', 'Ver planes y precios': 'See plans and prices', 'Verificar email': 'Verify email',
    'Video': 'Video', 'Viento': 'Wind', 'Viento ': 'Wind ', 'Viento fuerte': 'Strong wind', 'Vientos fuertes': 'Strong winds', 'Vigente hasta las ': 'In force until ', 'Volver al inicio': 'Back to home',
    'Volvé a entrar con tu cuenta para pagar.': 'Sign in again to pay.', 'Vos': 'You', 'Ya enviaste un reporte hace poco. Probá en unos minutos.': 'You sent a report recently. Try again in a few minutes.',
    'Ya estás viendo tu ciudad: ': 'You are already viewing your city: ', 'Ya hay varias inscripciones desde esta conexión. Probá mañana.': 'Several sign-ups have come from this connection. Try tomorrow.',
    'Ya no te avisamos de este lugar.': 'Alerts for this place are off.', 'Ya pagué: verificar mi Premium': 'I have paid: check my Premium', 'Ya tenés 10 lugares con aviso. Desactivá alguno.': 'You already have 10 places with alerts. Turn one off.',
    'Yo también lo vi': 'I saw it too', 'ahora': 'now', 'alerta': 'alert', 'aquí mismo': 'right here', 'aviso original': 'original warning', 'hace ': '', 'hasta ': 'until ', 'hasta 31/03': 'until 31 March',
    'hasta las ': 'until ', 'humedad ': 'humidity ', 'lluvia ': 'rain ', 'mín ': 'low ', 'o con tu email': 'or with your email', 'recién': 'just now', 'registrado de ': 'recorded from ',
    'según avisos y pronóstico': 'from the forecast', 'sin avisos oficiales vigentes en este momento.': 'no current warnings right now.', 'sin validar': 'unconfirmed', 'tamaño ': 'size ',
    'texto original': 'original text', 'tu reporte': 'your report', 'validado': 'confirmed', 'vigencia ': 'valid ', '¡Genial, gracias!': 'Great, thanks!', '¡Gracias por ser verificador!': 'Thanks for being a tester!',
    '¡Gracias! Tu reporte ya está en el mapa de los vecinos.': 'Thanks! Your report is now on the neighbours’ map.', '¡Listo! Pase VIP activado: tenés Premium en este celular.': 'Done! VIP pass active: you have Premium on this phone.',
    '¡Listo! Premium activado. Gracias por apoyar ': 'Done! Premium is active. Thanks for supporting ', '¡Listo! Tenés Premium gratis por ': 'Done! You have free Premium for ', '¡Último día!': 'Last day!',
    '¿Con qué cuenta pagás?': 'Which account do you pay with?', '¿Cuándo pasó?': 'When did it happen?', '¿Qué está pasando donde estás?': 'What is happening where you are?', '¿Tenés un código?': 'Have a code?',
    'Últimas publicaciones': 'Latest posts', 'Último paso: mandanos este mensaje desde tu WhatsApp para activar.': 'Last step: send us this message from your WhatsApp to activate.',
    '🚗 Muy pronto vas a poder ver los avisos y alertas en el mapa de tu auto, con Apple CarPlay y Android Auto.': '🚗 Coming soon: see alerts on your car’s map with Apple CarPlay and Android Auto.',
    'Oferta de lanzamiento': 'Launch offer', 'Oferta de verano': 'Summer offer', 'Oferta relámpago por temporal en tu zona': 'Storm deal for your area'
    ,'Bajo': 'Low', 'Alto': 'High', 'Muy alto': 'Very high', 'Baja': 'Low', 'Sin aviso': 'No alert', 'Vientos': 'Wind', 'Tormenta': 'Storm',
    'Sensación térmica de ': 'Feels like ', 'Máxima: ': 'High: ', 'Mínima: ': 'Low: ', 'PRÓXIMAS 24 HORAS': 'NEXT 24 HOURS', 'PRÓXIMOS 10 DÍAS': 'NEXT 10 DAYS',
    'SENSACIÓN': 'FEELS LIKE', 'Real: ': 'Actual: ', 'Más fresca por el viento.': 'Cooler because of the wind.', 'Se siente más fresca.': 'Feels cooler.',
    'La humedad hace que se sienta más calor.': 'Humidity makes it feel hotter.', 'Parecida a la temperatura real.': 'Similar to the actual temperature.',
    'VIENTO': 'WIND', 'Ráfagas: ': 'Gusts: ', 'ÍNDICE UV': 'UV INDEX', 'Usá protección solar hasta las ': 'Use sun protection until ',
    'Sin necesidad de protección por el resto del día.': 'No protection needed for the rest of the day.', 'ATARDECER': 'SUNSET', 'AMANECER': 'SUNRISE',
    'Amanecer: ': 'Sunrise: ', 'Atardecer: ': 'Sunset: ', 'PRECIPITACIÓN': 'RAINFALL', 'Pronóstico de ': 'Forecast: ', 'mañana.': 'tomorrow.',
    'VISIBILIDAD': 'VISIBILITY', 'Vista completamente despejada.': 'Perfectly clear view.', 'Buena visibilidad.': 'Good visibility.',
    'Visibilidad reducida (bruma).': 'Reduced visibility (haze).', 'Niebla: manejá con cuidado.': 'Fog: drive carefully.', 'HUMEDAD': 'HUMIDITY',
    'El punto de rocío actual es de ': 'The dew point right now is ', 'PRESIÓN': 'PRESSURE', 'LUNA': 'MOON', 'Iluminada: ': 'Illuminated: ',
    'Pronóstico: ': 'Forecast: ', 'Datos actualizados: ': 'Updated: ', 'ESTADO DEL CLIMA POR DÍA': 'WEATHER BY DAY', 'Temperatura por hora': 'Hourly temperature',
    'Máx. ': 'High ', 'Mín. ': 'Low ', 'Tocá o deslizá el dedo sobre los gráficos para ver hora por hora.': 'Tap or slide along the charts to see each hour.',
    'Sensación': 'Feels like', 'La temperatura real.': 'The actual temperature.', 'Cómo se siente, sumando viento y humedad.': 'How it feels, with wind and humidity.',
    'PROBABILIDAD DE LLUVIA': 'CHANCE OF RAIN', 'Máxima del día: ': 'Highest today: ', 'Probabilidad de lluvia por hora': 'Hourly chance of rain',
    'Cargando el pronóstico…': 'Loading the forecast…', 'No pudimos cargar el pronóstico. Probá de nuevo en un rato.': 'Could not load the forecast. Try again shortly.',
    'Riesgo en ': 'Risk in ', 'Sin riesgo en las próximas 12 horas': 'No risk in the next 12 hours', 'AVISO OFICIAL': 'OFFICIAL WARNING', 'Empieza en ': 'Starts in ',
    'Termina en ': 'Ends in ', 'Vigente': 'In force', 'Desde las ': 'From ', 'Instrucciones oficiales': 'Official advice', 'Ver el aviso en la fuente oficial ›': 'See the warning at the official source ›',
    'PRÓXIMAS 12 HORAS POR FENÓMENO': 'NEXT 12 HOURS BY HAZARD', 'Según los avisos oficiales y el pronóstico por hora.': 'Based on the hourly forecast.', 'QUÉ HACER': 'WHAT TO DO',
    'RAYOS': 'LIGHTNING', 'Buscando rayos…': 'Looking for lightning…', 'Ver con Premium': 'See with Premium', 'RAYOS EN DETALLE': 'LIGHTNING IN DETAIL', 'Cargando…': 'Loading…',
    'Cuántos rayos caen cerca, a qué distancia, hacia dónde va la tormenta y a qué hora llegaría.': 'How much lightning is striking nearby, how far, where the storm is heading and when it would arrive.',
    'GRANIZO EN DETALLE': 'HAIL IN DETAIL', 'Potencial de granizo hora por hora, avisos de granizo y reportes de vecinos con el tamaño de la piedra.': 'Hour-by-hour hail potential and neighbour reports with hailstone size.',
    'AVISOS AL CELULAR': 'PHONE ALERTS', 'Te avisamos al celular si sale un aviso nuevo o se acercan rayos.': 'We alert your phone when the risk rises or lightning gets close.',
    'Avisame si cambia': 'Alert me if it changes', 'Mirá el detalle: ': 'See the details: ', 'Compartir por WhatsApp': 'Share on WhatsApp',
    'Aviso Sul es independiente y no reemplaza los avisos oficiales.': 'Hail Ahead is independent and does not replace official warnings.',
    'Este navegador no admite avisos. En iPhone, instalá la app en la pantalla de inicio.': 'This browser does not support alerts. On iPhone, add the app to your home screen.',
    'Listo: te avisamos al celular.': 'Done: we will alert your phone.', 'Ahora no hay datos del satélite.': 'No satellite data right now.',
    'Sin rayos a menos de 300 km en los últimos 15 minutos.': 'Live lightning is not available in Australia yet.', 'La tormenta ya está sobre la ciudad.': 'The storm is already over the city.',
    'Por ahora no viene hacia acá.': 'Not heading this way for now.', 'No hay tormentas activas a menos de 300 km.': 'Live storm tracking is not available in Australia yet.',
    'Hay aviso oficial que menciona granizo': 'An official warning mentions hail', 'Ningún aviso oficial vigente menciona granizo.': 'Check bom.gov.au for official hail warnings.',
    'Calculado cada 5 minutos con la cantidad de rayos, si la tormenta se intensifica de golpe (salto de rayos) y el ambiente que pronostican los modelos.': 'Updated every 5 minutes from lightning counts, sudden storm intensification (lightning jumps) and the conditions forecast by the models.',
    'sin dato': 'no data', 'Pronóstico propio con 3 modelos: ECMWF IFS y AIFS (centro europeo, datos basados en productos del ECMWF, CC-BY-4.0) y GFS (NOAA). Combina la energía para tormentas, la altura de congelamiento y la lluvia convectiva. Indica condiciones favorables, no confirma que vaya a caer.': 'Our own forecast from 3 models: ECMWF IFS and AIFS (based on ECMWF products, CC-BY-4.0) and NOAA GFS. It combines storm energy, freezing level and convective rain. It shows favourable conditions, not a guarantee of hail.',
    'Estimado con un modelo de respaldo (Open-Meteo). Indica condiciones favorables, no confirma que vaya a caer.': 'Estimated with a backup model. It shows favourable conditions, not a guarantee of hail.',
    'Estimado con un pronóstico de respaldo (MET Norway): solo marca las horas con tormenta eléctrica prevista. No confirma que vaya a caer granizo.': 'Estimated with a backup forecast (MET Norway): it only marks hours with thunderstorms forecast. It does not confirm hail.',
    'Pronóstico: MET Norway (CC BY 4.0). Avisos: INMET y SMN. Estimación propia, no reemplaza a los avisos oficiales.': 'Forecast: MET Norway (CC BY 4.0). Our own estimate, it does not replace official warnings.',
    'LLUVIA PREVISTA POR HORA': 'RAIN FORECAST PER HOUR', 'Lluvia prevista por hora': 'Rain forecast per hour', 'Total del día: ': 'Day total: ',
    ' (viento medio)': ' (mean wind)', 'Viene del ': 'From the ', 'viento': 'wind', 'viento ': 'wind ',
    'Tu punto exacto por GPS. Pronóstico: MET Norway. Los avisos oficiales son los de ': 'Your exact GPS spot. Forecast: MET Norway. Warnings shown are for ',
    'Vecinos': 'Neighbours', 'granizo': 'hail', 'nadie reportó granizo cerca en las últimas 6 h.': 'nobody has reported hail nearby in the last 6 h.',
    'En vivo: tormenta con granizo posible sobre la ciudad': 'Live: storm with possible hail over the city', 'Más probable cerca de las ': 'Most likely around ',
    'Posible también el ': 'Also possible on ', 'Sin señales de granizo en la semana': 'No signs of hail this week', 'Riesgo de granizo hoy': 'Hail risk today', '3 modelos': '3 models',
    'Ver hora por hora': 'See hour by hour', 'Hora por hora con Premium': 'Hour by hour with Premium', 'Hora por hora con Premium ›': 'Hour by hour with Premium ›',
    'Alertas por WhatsApp': 'WhatsApp alerts', 'Historial de la temporada': 'Season history', 'Ayer': 'Yesterday', 'Anteayer': 'Day before yesterday',
    'Junta lo que registramos el día de la tormenta cerca de tu casa, campo o auto: rayos del satélite, avisos oficiales y reportes de vecinos con fotos. Lo podés guardar como PDF y mandarlo a tu aseguradora.': 'Collects what we recorded on the day of the storm near your home, farm or car: satellite lightning and neighbour reports with photos. Save it as a PDF and send it to your insurer.',
    'Día': 'Day', 'Lugar': 'Place', 'Donde estoy ahora (GPS)': 'Where I am now (GPS)', 'Una dirección': 'An address', 'centro': 'centre', 'Dirección': 'Address',
    'Calle y número, ciudad': 'Street and number, city', 'Armar informe': 'Create report', 'Armando…': 'Creating…', 'No pudimos armar el informe. Probá de nuevo.': 'Could not create the report. Try again.',
    'Sin GPS: elegí una dirección.': 'No GPS: choose an address.', 'Ubicación GPS': 'GPS location', 'No tenemos permiso de ubicación: elegí una dirección.': 'No location permission: choose an address.',
    'Escribí la dirección.': 'Type the address.', 'No encontramos esa dirección.': 'We could not find that address.', 'Informe de tormenta': 'Storm report', 'Fecha: ': 'Date: ', 'Lugar: ': 'Place: ',
    'Coordenadas: ': 'Coordinates: ', 'Generado: ': 'Created: ', 'Código de verificación: ': 'Verification code: ', 'La aseguradora puede comprobar este informe en ': 'Your insurer can check this report at ',
    'RAYOS REGISTRADOS POR EL SATÉLITE': 'LIGHTNING RECORDED BY SATELLITE', 'A menos de ': 'Within ', 'AVISOS OFICIALES VIGENTES ESE DÍA': 'OFFICIAL WARNINGS IN FORCE THAT DAY',
    'Ninguno registrado': 'None recorded', 'REPORTES DE VECINOS A MENOS DE 15 KM': 'NEIGHBOUR REPORTS WITHIN 15 KM', 'foto': 'photo', 'Ninguno.': 'None.',
    'Este informe resume datos públicos y de usuarios: no es un certificado oficial ni garantiza la cobertura. Avisá a tu aseguradora en el plazo de tu póliza y sumá tus propias fotos.': 'This report summarises public and user data: it is not an official certificate and does not guarantee cover. Notify your insurer within your policy deadline and add your own photos.',
    'Guardar como PDF o imprimir': 'Save as PDF or print', 'Alerta Sur · alerta independiente de tiempo severo': 'Hail Ahead · independent severe weather alerts',
    'Todavía no registramos tormentas en esta ciudad esta temporada.': 'No storms recorded in this city yet this season.', 'días con eventos': 'days with events',
    'con tormenta eléctrica': 'with thunderstorms', 'reportes de granizo': 'hail reports', 'No pudimos cargar el historial.': 'Could not load the history.', 'Anunciá acá': 'Advertise here',
    'Ciudad': 'City', 'Car': 'Car', 'Widget flotante': 'Floating widget', 'Versión clara': 'Light mode', 'Modo noche': 'Night mode',
    'Alerta de vecinos · 10 km': 'Neighbour alerts · 10 km', 'Gratis': 'Free', 'Contá lo que ves': 'Say what you see', '(opcional)': '(optional)',
    'Reportá lo que ves en un radio de 10 km y confirmá el reporte del vecino. Es gratis: los reportes validados aparecen en el panel cuando el fenómeno está pasando.': 'Report what you see within 10 km and confirm your neighbours’ reports. It is free: confirmed reports show on the panel while it is happening.',
    '⚠️ Los reportes de vecinos': '⚠️ Neighbour reports', 'no están validados': 'are not verified',
    'mientras no coincidan 3 reportes del mismo fenómeno en 5 minutos, a 10 km o menos, y haya riesgo de ese fenómeno en la zona (aviso oficial o pronóstico). No reemplazan los avisos oficiales.': 'until 3 reports of the same event match within 5 minutes and 10 km, and the forecast shows that risk in the area. They do not replace official warnings.',
    'Avisos oficiales y radar': 'Radar and storm risk', 'Radar': 'Radar', 'Recibí los avisos de Córdoba en tu celular': 'Get alerts on your phone',
    'Gratis o Premium': 'Free or Premium', 'Los avisos oficiales son siempre gratis. Premium suma más lugares y herramientas.': 'Storm risk is always free. Premium adds more places and tools.',
    'Elegí el día del temporal y generá un resumen de los avisos oficiales que estaban vigentes en tu ciudad, con un enlace público para verificarlo.': 'Pick the day of the storm and create a summary of what was recorded near you, with a public link to verify it.',
    'Dejá tu número y, cuando salga un aviso oficial para tu punto, el mensaje te llega directo al WhatsApp. Uno por aviso, sin publicidad. Para dejar de recibirlos, escribí PARAR.': 'Leave your number and the alert goes straight to your WhatsApp. One message per alert, no ads. Send STOP to opt out.',
    'Cada permiso se pide recién cuando tocás el botón. Podés usar Hail Ahead sin ninguno.': 'Each permission is only requested when you tap its button. You can use Hail Ahead without any of them.',
    'Cada permiso se pide recién cuando tocás el botón. Podés usar Aviso Sul sin ninguno.': 'Each permission is only requested when you tap its button. You can use Hail Ahead without any of them.',
    'Busca: © OpenStreetMap (Photon / Nominatim)': 'Search: © OpenStreetMap (Photon / Nominatim)', 'PREMIUM': 'PREMIUM', 'Idioma: português / español': 'Language',
    'Premium · próximamente': 'Premium · coming soon', 'Una ventanita siempre visible que podés mover a cualquier lugar de la pantalla': 'A small always-visible window you can move anywhere on screen',
    'Próximas horas': 'Next hours', 'Nombre': 'Name', 'Hasta': 'Until', 'Distancia': 'Distance', 'Fecha': 'Date', 'Desde': 'From', 'Fechar / Cerrar': 'Close',
    'Ej.: Villa Allende · Ex.: Cascavel, PR': 'E.g. Parramatta, NSW', 'Video: personas que usan Premium': 'Video: people using Premium', 'País de pago': 'Payment country', 'Plano': 'Plan',
    'Navegación': 'Navigation', 'Espacio publicitario': 'Advertising space', '🇧🇷 Brasil · R$': '🇧🇷 Brazil · R$', '🇦🇷 Argentina · $': '🇦🇷 Argentina · $',
    'Ejemplo': 'Example', 'Rayos cerca': 'Lightning nearby'

    ,'¿TE AVISO DE ALERTAS POR WHATSAPP?': 'YOUR PLACES', 'Te mandamos un WhatsApp cuando un aviso oficial toca tu casa, tu trabajo o tu campo.': 'Save your home, work or farm and we alert you when a storm is heading there.',
    'Las zonas pintadas son los avisos del INMET vigentes; encima, dónde está lloviendo ahora. Tocá una zona para ver el aviso.': 'Where it is raining right now, with storm clouds from satellite. Tap ▶ to see where it is moving.'

  };
  /* bloques con negritas u otras etiquetas: se reemplaza el contenido entero */
  var H = {
    '¿Te enteraste del granizo <em>cuando ya estaba cayendo?</em>': 'Found out about the hail <em>when it was already falling?</em>',
    '<b>¿No llegó?</b> Mirá en <b>Spam</b> o <b>Correo no deseado</b> y marcalo como "No es spam": así te llegan también los próximos avisos.': '<b>Not there?</b> Check <b>Spam</b> or <b>Junk</b> and mark it as "Not spam" so future alerts arrive too.',
    'Ahí volvé a tocar <b>Agregar a la pantalla de inicio</b>.': 'Then tap <b>Add to home screen</b> again.', 'Bajá y elegí <b>Agregar a inicio</b>.': 'Scroll down and choose <b>Add to Home Screen</b>.',
    'Confirmá con <b>Agregar</b>.': 'Confirm with <b>Add</b>.', 'Elegí <b>Agregar a pantalla de inicio</b> y tocá <b>Agregar</b>.': 'Choose <b>Add to Home screen</b> and tap <b>Add</b>.',
    'Elegí <b>Agregar página a</b> → <b>Pantalla de inicio</b>.': 'Choose <b>Add page to</b> → <b>Home screen</b>.', 'Elegí <b>Instalar app</b> o <b>Agregar a la pantalla principal</b>.': 'Choose <b>Install app</b> or <b>Add to Home screen</b>.',
    'En Safari: <b>Compartir</b> ⬆️ → <b>Agregar a inicio</b>.': 'In Safari: <b>Share</b> ⬆️ → <b>Add to Home Screen</b>.', 'En iPhone, el acceso directo se agrega desde <b>Safari</b>.': 'On iPhone, add the shortcut from <b>Safari</b>.',
    'Entrá con la misma cuenta y tocá <b>Agregar a la pantalla de inicio</b>: te muestra los pasos para tu teléfono.': 'Sign in with the same account and tap <b>Add to home screen</b>: it shows the steps for your phone.',
    'Si no aparece el botón verde, tocá el menú <b>⋮</b> arriba a la derecha.': 'If the green button does not show, tap the <b>⋮</b> menu at the top right.',
    'Si no aparece la opción, abrí esta página en <b>Safari</b> y hacelo desde ahí.': 'If the option is missing, open this page in <b>Safari</b> and do it from there.',
    'Tocá <b>Agregar</b>, arriba a la derecha.': 'Tap <b>Add</b> at the top right.', 'Tocá <b>Compartir</b> (el cuadrado con la flecha ⬆️) en la barra de dirección, arriba a la derecha.': 'Tap <b>Share</b> (the square with the arrow ⬆️) in the address bar, top right.',
    'Tocá <b>Compartir</b> (el cuadrado con la flecha ⬆️), abajo en el medio o arriba a la derecha.': 'Tap <b>Share</b> (the square with the arrow ⬆️), bottom centre or top right.',
    'Tocá <b>⋮</b> arriba a la derecha y elegí <b>Abrir en Chrome</b> (o en el navegador).': 'Tap <b>⋮</b> at the top right and choose <b>Open in Chrome</b> (or in browser).',
    'Tocá <b>⋯</b> arriba a la derecha y elegí <b>Abrir en el navegador</b> (o en Safari).': 'Tap <b>⋯</b> at the top right and choose <b>Open in browser</b> (or Safari).', 'Tocá el menú <b>≡</b>, abajo a la derecha.': 'Tap the <b>≡</b> menu at the bottom right.',
    'Si tu navegador no tiene esa opción, abrí esta página en Chrome.': 'If your browser does not have that option, open this page in Chrome.',
    /* estado del cielo (pronóstico) */
    'Cielo despejado': 'Clear sky', 'Despejado': 'Clear', 'Poco nublado': 'Mostly sunny', 'Algo nublado': 'Mostly sunny', 'Parcialmente nublado': 'Partly cloudy',
    'Nublado': 'Cloudy', 'Niebla': 'Fog', 'Llovizna': 'Drizzle', 'Llovizna fuerte': 'Heavy drizzle', 'Lluvia débil': 'Light rain', 'Lluvia fuerte': 'Heavy rain',
    'Chaparrones': 'Showers', 'Chaparrones fuertes': 'Heavy showers', 'Chaparrones muy fuertes': 'Very heavy showers', 'Tormenta con granizo': 'Storm with hail',
    'Tormenta con granizo fuerte': 'Storm with heavy hail', 'Nieve': 'Snow',
    /* aviso de cookies */
    'Usamos cookies de Meta para medir nuestros anuncios. ': 'We use Meta cookies to measure our ads. ', 'Más info': 'More info', 'No, gracias': 'No, thanks'
  };
  /* textos con números o nombres en el medio */
  var P = [
    [/^Hace (\d+) (min|h)$/i, '$1 $2 ago'], [/^hace (\d+) (min|h)$/i, '$1 $2 ago'], [/^Quedan (\d+) días\.?$/, '$1 days left.'],
    [/^(\d+) min$/, '$1 min'], [/^Vale mientras dure el aviso oficial en (.+)\.$/, 'Valid while the storm warning lasts in $1.'],
    [/^Pagar (US\$ [\d.]+)(\/mes|\/año)? · tarjeta$/, function (m, a, b) { return 'Pay ' + a + (b === '/mes' ? '/month' : b === '/año' ? '/year' : '') + ' · card'; }],
    [/^Ver planes · desde (.+)\/mes$/, 'See plans · from $1/month'], [/^(\d+) % de descuento$/, '$1 % off'],
    [/^Actualizado (.+)\. No recibir un aviso no significa que no haya riesgo\.$/, 'Updated $1. No alert does not mean no risk.'],
    [/^(🔥|⚡) (.+?): (\d+) % de descuento(?: hasta el (\d+)\/(\d+))?\.(?: (.*))?$/, function (m, ic, c, d, dd, mm, r) { var MES = ['', 'January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December']; return ic + ' ' + (D[c] || c) + ': ' + d + '% off' + (dd ? ' until ' + (+dd) + ' ' + MES[+mm] : '') + '.' + (r ? ' ' + (r === '¡Último día!' ? 'Last day!' : r.replace(/^Quedan (\d+) días\.$/, '$1 days left.')) : ''); }],
    [/^Ahora en (.+)$/, 'Now in $1'], [/^Now en (.+)$/, 'Now in $1'], [/^Riesgo en (.+) en las próximas 12 h$/, 'Risk in $1 in the next 12 h'],
    [/^Hoy: máx (.+) · mín (.+)$/, 'Today: high $1 · low $2'], [/^Riesgo de granizo hoy · 3 modelos$/, 'Hail risk today · 3 models'],
    [/^El rayo más cercano cayó a (.+), hace (.+)\.?$/, 'Nearest strike: $1, $2 ago.'], [/^La tormenta llegaría en unos (\d+) min\.?$/, 'The storm could arrive in about $1 min.'],
    [/^(\d+) rayos a menos de 40 km en los últimos 10 min$/, '$1 strikes within 40 km in the last 10 min'], [/^(\d+) rayos en 10 min$/, '$1 strikes in 10 min'],
    [/^Potencial de granizo, próximas 24 h: (.+)$/, 'Hail potential, next 24 h: $1'], [/^Lluvia prevista en 24 h: (.+)$/, 'Rain expected in 24 h: $1'],
    [/^Espacio disponible para comercios de (.+)$/, 'Space available for local businesses'],
    [/^.* reúne en un solo canal .*$/, 'Hail Ahead warns you before hail and severe storms reach your street, with time to move the car and get inside.'],
    [/^Viento (\d+) km\/h · humedad (\d+)%$/, 'Wind $1 km/h · humidity $2%'],
    [/^Probá (\d+) días gratis$/, 'Try $1 days free'],
    [/^Probá (\d+) días gratis · después (.+)\/año$/, 'Try $1 days free · then $2/year'],
    [/^Probá (\d+) días gratis · después (.+)\/mes$/, 'Try $1 days free · then $2/month'],
    [/^Abriendo Hotmart: los primeros (\d+) días son gratis y podés cancelar antes sin pagar nada\. Usá el email (.*)$/, 'Opening Hotmart: the first $1 days are free and you can cancel before then at no cost. Use the email $2'],
    [/^Abriendo el pago seguro de Hotmart\. Usá el email (.*)$/, 'Opening Hotmart secure checkout. Use the email $1'],
    [/^Máx (-?\d+)° · Mín (-?\d+)°( \(próx\. (\d+) h\))?( · Sensación (-?\d+)°)?$/, function (m, a, b, c, n, d, e) { return 'High ' + a + '° · Low ' + b + '°' + (c ? ' (next ' + n + ' h)' : '') + (d ? ' · Feels like ' + e + '°' : ''); }],
    [/^Fuente de los avisos: (.+)\.$/, 'Warnings source: $1.'],
    [/Alerta Sur|Aviso Sul/g, MARCA_EN]
  ];
  /* Rayos en vivo: GOES-19 cubre EE.UU. y Canadá, no Australia ni Sudáfrica. Ahí se usa la traducción real. */
  var RY = {
    'Sin rayos a menos de 40 km en los últimos 15 min.': 'No lightning within 40 km in the last 15 min.',
    'Sin rayos a menos de 300 km en los últimos 15 minutos.': 'No lightning within 300 km in the last 15 minutes.',
    'No hay tormentas activas a menos de 300 km.': 'No active storms within 300 km.'
  };
  /* EE.UU. y Canadá traen avisos oficiales (NWS, Environment Canada): ahí "sin avisos" se dice tal cual */
  var OF = {
    'Sin avisos oficiales vigentes.': 'No official warnings in effect.', 'Sin avisos oficiales vigentes': 'No official warnings in effect',
    'Sin avisos oficiales': 'No official warnings', 'Ningún aviso oficial vigente toca este punto.': 'No official warning covers this spot.',
    'Sin avisos oficiales vigentes en la región.': 'No official warnings in the region.', 'Ningún aviso oficial vigente menciona granizo.': 'No official warning mentions hail.'
  };
  for (var k3 in OF) RY[k3] = OF[k3];
  var SITIO = { us: 'weather.gov', ca: 'weather.gc.ca', za: 'weathersa.co.za' };
  function conRayos() { var p = R.getAttribute('data-pc'); return p === 'us' || p === 'ca'; }
  ['Sin rayos a menos de 40 km en los últimos 15 min.', 'Sin rayos a menos de 300 km en los últimos 15 minutos.', 'No hay tormentas activas a menos de 300 km.'].forEach(function (k) {
    if (D[k]) D[k] = D[k].replace('in Australia', 'here');
  });
  var PRE = Object.keys(D).filter(function (k) { return / $|: $/.test(k) && k.length > 3; }).sort(function (a, b) { return b.length - a.length; });
  var VAL = {}; for (var k in D) VAL[D[k]] = 1; for (var k2 in RY) VAL[RY[k2]] = 1;

  function tr(t) { var r = tr0(t); if (r === null) return null; var st = SITIO[R.getAttribute('data-pc')]; if (st) r = r.replace(/bom\.gov\.au/g, st); return r.replace(/Alerta Sur|Aviso Sul/g, MARCA_EN); }
  function tr0(t) {
    var k = t.trim(); if (!k || VAL[k]) return null;
    if (RY.hasOwnProperty(k) && conRayos()) return t.replace(k, RY[k]);
    if (D.hasOwnProperty(k)) return t.replace(k, D[k]);
    for (var i = 0; i < P.length - 1; i++) if (P[i][0].test(k)) { P[i][0].lastIndex = 0; return t.replace(k, k.replace(P[i][0], P[i][1])); }
    for (var j = 0; j < PRE.length; j++) if (k.indexOf(PRE[j]) === 0) return t.replace(PRE[j], D[PRE[j]]);
    if (/Alerta Sur|Aviso Sul/.test(t)) return t.replace(/Alerta Sur|Aviso Sul/g, MARCA_EN);
    return null;
  }
  var ATR = ['placeholder', 'title', 'aria-label', 'alt'];
  function nodo(n) {
    if (n.nodeType === 3) { var v = tr(n.nodeValue); if (v !== null && v !== n.nodeValue) n.nodeValue = v; return; }
    if (n.nodeType !== 1 || n.tagName === 'SCRIPT' || n.tagName === 'STYLE') return;
    if (n.tagName === 'A') { var hr = n.getAttribute('href') || ''; if (/^\/privacidade\/?$/.test(hr)) n.setAttribute('href', '/privacy/'); else if (/^\/termos\/?$/.test(hr)) n.setAttribute('href', '/terms/'); }
    var h = n.innerHTML && n.innerHTML.trim(); if (h && H.hasOwnProperty(h)) { n.innerHTML = H[h]; return; }
    for (var a = 0; a < ATR.length; a++) { var x = n.getAttribute(ATR[a]); if (x) { var y = tr(x); if (y !== null) n.setAttribute(ATR[a], y); } }
    for (var c = n.firstChild; c; c = c.nextSibling) nodo(c);
  }
  /* fechas y horas en inglés: el formato del celular si está en inglés (en-US, en-CA, en-ZA...), si no el de Australia */
  var LOC = (function () { var l = (navigator.language || ''); return /^en-(AU|US|CA|ZA|GB|NZ)/i.test(l) ? l : 'en-AU'; })();
  ['toLocaleDateString', 'toLocaleTimeString', 'toLocaleString'].forEach(function (f) {
    var o = Date.prototype[f]; Date.prototype[f] = function (l, op) { if (typeof l === 'string' && /^(es|pt)/.test(l)) l = LOC; return o.call(this, l, op); };
  });
  var IDF = Intl.DateTimeFormat; Intl.DateTimeFormat = function (l, op) { if (typeof l === 'string' && /^(es|pt)/.test(l)) l = LOC; return new IDF(l, op); };
  Intl.DateTimeFormat.prototype = IDF.prototype; Intl.DateTimeFormat.supportedLocalesOf = IDF.supportedLocalesOf;

  function arrancar() {
    document.title = document.title.replace(/Alerta Sur|Aviso Sul/g, MARCA_EN);
    nodo(document.body);
    new MutationObserver(function (ms) {
      ms.forEach(function (m) {
        if (m.type === 'characterData') nodo(m.target);
        else if (m.type === 'attributes') { if (ATR.indexOf(m.attributeName) > -1) { var y = tr(m.target.getAttribute(m.attributeName) || ''); if (y !== null) m.target.setAttribute(m.attributeName, y); } }
        else m.addedNodes.forEach(function (x) { nodo(x.nodeType === 3 && x.parentNode ? x.parentNode : x); });
      });
    }).observe(document.body, { childList: true, subtree: true, characterData: true, attributes: true, attributeFilter: ATR });
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', arrancar); else arrancar();
  window.__EN = { tr: tr, D: D };
})();
