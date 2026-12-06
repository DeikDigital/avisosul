/* Aviso Sul / Alerta Sur / Hail Ahead — asistente del tiempo con IA (Premium).
   Botón flotante "Preguntale al tiempo" + panel de chat. Habla con /api/asistente.php, que usa los datos de la ciudad
   y lo que la app muestra en pantalla. Solo aparece si el servidor tiene el asistente encendido (clave cargada en /admin/).
   Gratis: el botón abre la ventana de Premium. Sin cuenta: pide crear la cuenta. */
(function () {
  if (!window.fetch || location.protocol === 'file:') return;
  var A = window.__IA; if (!A) return;
  var T = {
    es: { btn: 'Preguntale al tiempo', tit: 'Asistente del tiempo', ph: 'Escribí tu pregunta…', env: 'Enviar', cer: 'Cerrar',
      hola: '¡Hola! Preguntame lo que quieras del tiempo en {c}: si llueve a la tarde, si conviene sacar el auto, si hay rayos cerca…',
      sug: ['¿Llueve hoy a la tarde?', '¿Hay riesgo de granizo?', '¿Qué ropa llevo mañana?'],
      pie: 'Responde una IA con los datos de la app. Puede equivocarse: los avisos oficiales mandan.', quedan: 'Te quedan {n} preguntas hoy.', queda1: 'Te queda 1 pregunta hoy.',
      pen: 'Pensando…', mic: 'Preguntar con la voz', esc: 'Escuchando… hablá ahora', voz: 'Leer las respuestas en voz alta', oir: 'Escuchar', calla: 'Parar', noesc: 'No te escuché. Probá de nuevo.', nomic: 'Para usar la voz, permití el micrófono en tu navegador.', err: { tope: 'Llegaste a las {t} preguntas de hoy. Mañana tenés de nuevo.', tope_dia: 'El asistente está con mucha demanda hoy. Probá más tarde.',
        premium: 'El asistente es parte de Premium. Si ya pagaste, entrá con el mismo email de la compra.', sesion: 'Entrá con tu cuenta para usar el asistente.',
        fuera_tema: 'Solo puedo ayudarte con el tiempo y la seguridad ante tormentas.', apagado: 'El asistente no está disponible en este momento.', red: 'Sin conexión. Probá de nuevo.', ia: 'No pude responder ahora. Probá de nuevo en un rato.' } },
    pt: { btn: 'Pergunte ao tempo', tit: 'Assistente do tempo', ph: 'Escreva sua pergunta…', env: 'Enviar', cer: 'Fechar',
      hola: 'Olá! Pergunte o que quiser sobre o tempo em {c}: se chove à tarde, se dá para tirar o carro, se tem raios perto…',
      sug: ['Vai chover hoje à tarde?', 'Tem risco de granizo?', 'Que roupa levo amanhã?'],
      pie: 'Quem responde é uma IA com os dados do app. Pode errar: os avisos oficiais valem mais.', quedan: 'Você ainda tem {n} perguntas hoje.', queda1: 'Você ainda tem 1 pergunta hoje.',
      pen: 'Pensando…', mic: 'Perguntar com a voz', esc: 'Ouvindo… fale agora', voz: 'Ler as respostas em voz alta', oir: 'Ouvir', calla: 'Parar', noesc: 'Não entendi. Tente de novo.', nomic: 'Para usar a voz, permita o microfone no seu navegador.', err: { tope: 'Você chegou às {t} perguntas de hoje. Amanhã tem de novo.', tope_dia: 'O assistente está com muita procura hoje. Tente mais tarde.',
        premium: 'O assistente faz parte do Premium. Se já pagou, entre com o mesmo e-mail da compra.', sesion: 'Entre com a sua conta para usar o assistente.',
        fuera_tema: 'Só posso ajudar com o tempo e a segurança em tempestades.', apagado: 'O assistente não está disponível neste momento.', red: 'Sem conexão. Tente de novo.', ia: 'Não consegui responder agora. Tente de novo daqui a pouco.' } },
    en: { btn: 'Ask the weather', tit: 'Weather assistant', ph: 'Type your question…', env: 'Send', cer: 'Close',
      hola: 'Hi! Ask me anything about the weather in {c}: rain this afternoon, hail risk, lightning nearby…',
      sug: ['Will it rain this afternoon?', 'Is there a hail risk?', 'Should I move the car under cover?'],
      pie: 'Answers come from an AI using the app data. It can be wrong: official warnings come first.', quedan: '{n} questions left today.', queda1: '1 question left today.',
      pen: 'Thinking…', mic: 'Ask with your voice', esc: 'Listening… speak now', voz: 'Read answers aloud', oir: 'Listen', calla: 'Stop', noesc: 'I didn\'t catch that. Try again.', nomic: 'To use your voice, allow the microphone in your browser.', err: { tope: 'You reached today\'s {t} questions. More tomorrow.', tope_dia: 'The assistant is very busy today. Try again later.',
        premium: 'The assistant is part of Premium. If you already paid, sign in with the same email.', sesion: 'Sign in to use the assistant.',
        fuera_tema: 'I can only help with the weather and storm safety.', apagado: 'The assistant is not available right now.', red: 'No connection. Try again.', ia: 'I couldn\'t answer right now. Try again soon.' } }
  };
  function t() { return T[A.lang()] || T.pt }
  var TOPE = 10, HIST = [], abierto = false, ocupado = false, VOZ = false, HABLADA = false, REC = null, q = function (s) { return document.getElementById(s) };

  var css = '.iaF{position:fixed;right:14px;bottom:calc(88px + env(safe-area-inset-bottom));z-index:49;display:flex;align-items:center;gap:7px;border:1px solid var(--line);background:var(--card);color:var(--text);font:inherit;font-size:14px;font-weight:700;padding:10px 14px 10px 11px;border-radius:999px;cursor:pointer}'
    + '.iaF svg{width:22px;height:22px;color:var(--amber);flex:none}.iaF .pl{font-size:10px;font-weight:800;background:var(--amber);color:var(--amber-ink);border-radius:6px;padding:1px 5px}'
    + '[data-plan="premium"] .iaF .pl{display:none}'
    + '.iaP{position:fixed;left:0;right:0;bottom:0;z-index:60;max-width:520px;margin:0 auto;height:min(78vh,640px);display:flex;flex-direction:column;background:var(--bg-2);color:var(--text);border:1px solid var(--line);border-bottom:0;border-radius:14px 14px 0 0;padding-bottom:env(safe-area-inset-bottom)}'
    + '.iaP[hidden],.iaF[hidden],.iaS[hidden]{display:none}.iaS{position:fixed;inset:0;z-index:59;background:var(--scrim)}'
    + '.iaH{display:flex;align-items:center;gap:8px;padding:12px 14px;border-bottom:1px solid var(--line)}.iaH b{flex:1;font-size:16px}.iaH small{font-size:11px;color:var(--muted);font-weight:600}'
    + '.iaH button{border:0;background:transparent;color:var(--text);font-size:24px;line-height:1;cursor:pointer;padding:4px 8px}'
    + '.iaL{flex:1;overflow-y:auto;padding:14px;display:flex;flex-direction:column;gap:10px;overscroll-behavior:contain}'
    + '.iaM{max-width:86%;padding:10px 12px;border-radius:12px;font-size:15px;line-height:1.45;white-space:pre-wrap;word-wrap:break-word}'
    + '.iaM.yo{align-self:flex-end;background:var(--amber);color:var(--amber-ink);border-bottom-right-radius:4px}'
    + '.iaM.ia{align-self:flex-start;background:var(--card);border:1px solid var(--line);border-bottom-left-radius:4px}.iaM.er{border-color:#c0392b}.iaM.pen{color:var(--muted);font-style:italic}'
    + '.iaG{display:flex;flex-wrap:wrap;gap:6px;padding:0 14px 8px}.iaG button{border:1px solid var(--line);background:var(--card);color:var(--text);font:inherit;font-size:13px;border-radius:999px;padding:6px 11px;cursor:pointer}'
    + '.iaB{display:flex;gap:8px;padding:10px 14px;border-top:1px solid var(--line)}.iaB input{flex:1;min-width:0;font:inherit;font-size:16px;padding:10px 12px;border-radius:10px;border:1px solid var(--line);background:var(--card);color:var(--text)}'
    + '.iaB button{border:0;border-radius:10px;padding:0 16px;font:inherit;font-weight:800;background:var(--amber);color:var(--amber-ink);cursor:pointer}.iaB button:disabled{opacity:.5}'
    + '.iaB .iaMic{background:var(--card);color:var(--text);border:1px solid var(--line);padding:0 12px;display:flex;align-items:center}.iaB .iaMic svg{width:22px;height:22px}.iaB .iaMic.on{background:#c0392b;color:#fff;border-color:#c0392b;animation:iaPul 1.2s infinite}'
    + '@keyframes iaPul{50%{opacity:.6}}.iaH .iaV{font-size:18px;padding:4px 6px}.iaH .iaV[aria-pressed=false]{opacity:.45}'
    + '.iaO{display:inline-block;margin-left:6px;border:0;background:transparent;color:var(--muted);font:inherit;font-size:12px;cursor:pointer;padding:2px 4px;text-decoration:underline}'
    + '.iaN{font-size:11.5px;color:var(--muted);padding:0 14px 10px;line-height:1.35}'
    + '@media (min-width:1100px){.iaF{bottom:24px;right:24px}.iaP{right:24px;left:auto;bottom:24px;border-radius:14px;border-bottom:1px solid var(--line);width:420px}}';
  var st = document.createElement('style'); st.textContent = css; document.head.appendChild(st);

  var ICO = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M7 18a5 5 0 0 1-.6-9.96A6 6 0 0 1 18 9a4.5 4.5 0 0 1-.5 9H13l-4 3v-3z"/><path d="M10 12h.01M13.5 12h.01"/></svg>';
  var F = document.createElement('button'); F.type = 'button'; F.className = 'iaF'; F.hidden = true;
  var S = document.createElement('div'); S.className = 'iaS'; S.hidden = true;
  var P = document.createElement('div'); P.className = 'iaP'; P.hidden = true; P.setAttribute('role', 'dialog'); P.setAttribute('aria-modal', 'true'); P.setAttribute('aria-labelledby', 'iaT');
  P.innerHTML = '<div class="iaH">' + ICO.replace('<svg', '<svg style="width:22px;height:22px;color:var(--amber)"') + '<b id="iaT"></b><small>IA</small><button type="button" class="iaV" id="iaV" aria-pressed="false">🔊</button><button type="button" id="iaX">×</button></div>'
    + '<div class="iaL" id="iaL" aria-live="polite"></div><div class="iaG" id="iaG"></div>'
    + '<form class="iaB" id="iaFm"><input id="iaQ" maxlength="500" autocomplete="off" enterkeyhint="send"><button type="button" class="iaMic" id="iaMic" hidden><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><rect x="9" y="3" width="6" height="11" rx="3"/><path d="M5 11a7 7 0 0 0 14 0M12 18v3"/></svg></button><button id="iaE" type="submit"></button></form><p class="iaN" id="iaN"></p>';
  document.body.appendChild(F); document.body.appendChild(S); document.body.appendChild(P);

  function textos() {
    var x = t(); F.innerHTML = ICO + '<span>' + x.btn + '</span><span class="pl">Premium</span>'; F.setAttribute('aria-label', x.btn);
    q('iaT').textContent = x.tit; q('iaMic').setAttribute('aria-label', x.mic); q('iaMic').title = x.mic; q('iaV').setAttribute('aria-label', x.voz); q('iaV').title = x.voz; q('iaV').setAttribute('aria-pressed', VOZ ? 'true' : 'false'); q('iaX').setAttribute('aria-label', x.cer); q('iaQ').placeholder = x.ph; q('iaE').textContent = x.env;
    if (!q('iaN').dataset.n) q('iaN').textContent = x.pie;
  }
  function burbuja(txt, cls) { var d = document.createElement('div'); d.className = 'iaM ' + cls; d.textContent = txt; q('iaL').appendChild(d); q('iaL').scrollTop = q('iaL').scrollHeight; return d }
  function sugerencias() { var g = q('iaG'); g.innerHTML = ''; if (HIST.length) return;
    t().sug.forEach(function (s) { var b = document.createElement('button'); b.type = 'button'; b.textContent = s; b.onclick = function () { preguntar(s) }; g.appendChild(b) }) }
  function pie(n) { var x = t(); q('iaN').dataset.n = '1'; q('iaN').textContent = x.pie + (n == null ? '' : ' ' + (n === 1 ? x.queda1 : x.quedan.replace('{n}', n))) }

  function abrir() {
    if (!A.tok()) { A.cuenta(); return }
    if (!A.prem()) { A.bloqueo(); A.medir('ia_bloqueo'); return }
    textos(); P.hidden = false; S.hidden = false; abierto = true;
    if (!q('iaL').children.length) burbuja(t().hola.replace('{c}', A.nombre() || ''), 'ia');
    sugerencias(); setTimeout(function () { q('iaQ').focus() }, 50); A.medir('ia_abrir');
  }
  function cerrar() { callar(); if (REC) try { REC.abort() } catch (e) {} P.hidden = true; S.hidden = true; abierto = false; F.focus() }

  function preguntar(txt) {
    txt = String(txt || '').trim(); if (!txt || ocupado) return;
    ocupado = true; q('iaE').disabled = true; q('iaQ').value = ''; q('iaG').innerHTML = '';
    burbuja(txt, 'yo'); var pen = burbuja(t().pen, 'ia pen');
    fetch('/api/asistente.php', { method: 'POST', headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ token: A.tok(), pregunta: txt, c: A.ciudad(), lang: A.lang(), pantalla: A.pantalla(), hist: HIST.slice(-3) }) })
      .then(function (r) { return r.json() })
      .then(function (j) {
        pen.remove();
        if (j.ok) { botonOir(burbuja(j.respuesta, 'ia'), j.respuesta); if (VOZ || HABLADA) decir(j.respuesta); HABLADA = false; HIST.push({ q: txt, a: j.respuesta }); pie(j.quedan); A.medir('ia_pregunta'); return }
        var m = t().err[j.error] || t().err.ia; burbuja(m.replace('{t}', TOPE), 'ia er');
        if (j.quedan != null) pie(j.quedan);
        if (j.error === 'premium') setTimeout(function () { cerrar(); A.bloqueo() }, 1800);
        if (j.error === 'sesion') setTimeout(function () { cerrar(); A.cuenta() }, 1500);
      })
      .catch(function () { pen.remove(); burbuja(t().err.red, 'ia er') })
      .then(function () { ocupado = false; HABLADA = false; q('iaE').disabled = false });
  }

  /* ---- voz: micrófono (reconocimiento del navegador) y lectura en voz alta (voces del celular). Sin costo: no pasa por el servidor. ---- */
  try { VOZ = localStorage.getItem('avisosul-iaVoz') === '1' } catch (e) {}
  var LOC = { es: 'es-AR', pt: 'pt-BR', en: 'en-AU' };
  var TTS = 'speechSynthesis' in window && 'SpeechSynthesisUtterance' in window;
  var SR = window.SpeechRecognition || window.webkitSpeechRecognition;
  if (!TTS) q('iaV').hidden = true;
  function limpio(t) { return String(t).replace(/[\u{1F000}-\u{1FAFF}\u{2600}-\u{27BF}\u{FE0F}\u{200D}]/gu, '').replace(/\s+/g, ' ').trim() }
  function vozPara(l) { var vs = speechSynthesis.getVoices() || [], loc = LOC[l] || 'pt-BR', pre = loc.slice(0, 2);
    return vs.filter(function (v) { return v.lang && v.lang.replace('_', '-').toLowerCase() === loc.toLowerCase() })[0] || vs.filter(function (v) { return v.lang && v.lang.toLowerCase().indexOf(pre) === 0 })[0] || null }
  function decir(t) { if (!TTS) return; try { speechSynthesis.cancel(); var u = new SpeechSynthesisUtterance(limpio(t)), l = A.lang(), v = vozPara(l);
    u.lang = LOC[l] || 'pt-BR'; if (v) u.voice = v; u.rate = 1.02; speechSynthesis.speak(u) } catch (e) {} }
  function callar() { if (TTS) try { speechSynthesis.cancel() } catch (e) {} }
  if (TTS) try { speechSynthesis.getVoices(); speechSynthesis.onvoiceschanged = function () {} } catch (e) {}
  function botonOir(div, txt) { if (!TTS) return; var b = document.createElement('button'); b.type = 'button'; b.className = 'iaO'; b.textContent = '🔊 ' + t().oir;
    b.onclick = function () { if (speechSynthesis.speaking) { callar(); b.textContent = '🔊 ' + t().oir } else { decir(txt); b.textContent = '■ ' + t().calla; var iv = setInterval(function () { if (!speechSynthesis.speaking) { b.textContent = '🔊 ' + t().oir; clearInterval(iv) } }, 400) } };
    div.appendChild(document.createElement('br')); div.appendChild(b) }
  q('iaV').onclick = function () { VOZ = !VOZ; try { localStorage.setItem('avisosul-iaVoz', VOZ ? '1' : '0') } catch (e) {} this.setAttribute('aria-pressed', VOZ ? 'true' : 'false'); if (!VOZ) callar(); A.medir('ia_voz', { on: VOZ ? 1 : 0 }) };
  if (SR) {
    q('iaMic').hidden = false;
    q('iaMic').onclick = function () {
      var m = q('iaMic');
      if (REC) { try { REC.stop() } catch (e) {} return }
      if (ocupado) return;
      callar();
      var r = new SR(), dicho = '', ph = q('iaQ').placeholder; REC = r;
      r.lang = LOC[A.lang()] || 'pt-BR'; r.interimResults = true; r.maxAlternatives = 1; r.continuous = false;
      r.onresult = function (ev) { var s = ''; for (var i = 0; i < ev.results.length; i++) s += ev.results[i][0].transcript; dicho = s; q('iaQ').value = s };
      r.onerror = function (ev) { if (ev.error === 'not-allowed' || ev.error === 'service-not-allowed') burbuja(t().nomic, 'ia er'); else if (ev.error !== 'aborted' && ev.error !== 'no-speech') burbuja(t().noesc, 'ia er') };
      r.onend = function () { REC = null; m.classList.remove('on'); q('iaQ').placeholder = ph;
        if (dicho.trim()) { HABLADA = true; preguntar(dicho) } else if (abierto) q('iaQ').placeholder = t().noesc };
      try { r.start(); m.classList.add('on'); q('iaQ').value = ''; q('iaQ').placeholder = t().esc; A.medir('ia_mic') } catch (e) { REC = null }
    };
  }

  F.onclick = abrir; S.onclick = cerrar; q('iaX').onclick = cerrar;
  q('iaFm').onsubmit = function (e) { e.preventDefault(); preguntar(q('iaQ').value) };
  document.addEventListener('keydown', function (e) { if (abierto && e.key === 'Escape') cerrar() });
  try { new MutationObserver(function () { textos(); if (!HIST.length && abierto) { q('iaL').innerHTML = ''; burbuja(t().hola.replace('{c}', A.nombre() || ''), 'ia'); sugerencias() } }).observe(document.documentElement, { attributes: true, attributeFilter: ['data-lang'] }) } catch (e) {}

  /* solo si el servidor tiene el asistente encendido; también pasa a ✓ la fila de la tabla Gratis/Premium */
  fetch('/api/asistente.php', { cache: 'no-store' }).then(function (r) { return r.json() }).then(function (j) {
    if (!j || !j.activo) return; TOPE = j.tope || 10; textos(); F.hidden = false;
    [].forEach.call(document.querySelectorAll('[role="row"].pr'), function (r) {
      if (!/IA|AI/.test(r.textContent)) return; r.classList.remove('pr'); [].forEach.call(r.querySelectorAll('em'), function (e) { e.remove() });
      var i = document.createElement('i'); i.textContent = '✓'; r.appendChild(i);
    });
  }).catch(function () {});
})();
