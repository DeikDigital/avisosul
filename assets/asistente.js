/* Aviso Sul / Alerta Sur / Hail Ahead — asistente del tiempo con IA (Premium).
   Botón flotante "Preguntale al tiempo" + panel de chat. Habla con /api/asistente.php, que usa los datos de la ciudad
   y lo que la app muestra en pantalla. Solo aparece si el servidor tiene el asistente encendido (clave cargada en /admin/).
   Gratis: el botón abre la ventana de Premium. Sin cuenta: pide crear la cuenta. */
(function () {
  if (!window.fetch || location.protocol === 'file:') return;
  var A = window.__IA; if (!A) return;
  var T = {
    es: { tip: 'Soy Nimbus, ¿te ayudo?', btn: 'Preguntale a Nimbus', tit: 'Nimbus', sub: 'Tu amigo del tiempo', hab: 'Hablando…', ups: '¡Ups!', gra: '¡Gracias! 💛', mej: 'Anotado, la próxima lo hago mejor', ph: 'Escribí tu pregunta…', env: 'Enviar', cer: 'Cerrar',
      hola: '¡Hola! Soy Nimbus ☁️ Preguntame lo que quieras del tiempo en {c}: si llueve a la tarde, si conviene sacar el auto, si hay rayos cerca… o cómo usar la app.',
      sug: ['🌧️ ¿Llueve hoy a la tarde?', '🧊 ¿Hay riesgo de granizo?', '🧥 ¿Qué ropa llevo mañana?', '💬 ¿Cómo activo las alertas por WhatsApp?'],
      pie: 'Responde una IA con los datos de la app. Puede equivocarse: los avisos oficiales mandan.', quedan: 'Te quedan {n} preguntas hoy.', queda1: 'Te queda 1 pregunta hoy.',
      pen: 'Pensando…', mic: 'Preguntar con la voz', esc: 'Escuchando… hablá ahora', voz: 'Leer las respuestas en voz alta', oir: 'Escuchar', calla: 'Parar', noesc: 'No te escuché. Probá de nuevo.', nomic: 'Para usar la voz, permití el micrófono en tu navegador.', err: { tope: 'Llegaste a las {t} preguntas de hoy. Mañana tenés de nuevo.', tope_dia: 'El asistente está con mucha demanda hoy. Probá más tarde.',
        premium: 'El asistente es parte de Premium. Si ya pagaste, entrá con el mismo email de la compra.', sesion: 'Entrá con tu cuenta para usar el asistente.',
        fuera_tema: 'Solo puedo ayudarte con el tiempo y la seguridad ante tormentas.', apagado: 'El asistente no está disponible en este momento.', red: 'Sin conexión. Probá de nuevo.', ia: 'No pude responder ahora. Probá de nuevo en un rato.' } },
    pt: { tip: 'Sou o Nimbus, posso ajudar?', btn: 'Pergunte ao Nimbus', tit: 'Nimbus', sub: 'Seu amigo do tempo', hab: 'Falando…', ups: 'Ops!', gra: 'Valeu! 💛', mej: 'Anotado, na próxima eu faço melhor', ph: 'Escreva sua pergunta…', env: 'Enviar', cer: 'Fechar',
      hola: 'Olá! Eu sou o Nimbus ☁️ Pergunte o que quiser sobre o tempo em {c}: se chove à tarde, se dá para tirar o carro, se tem raios perto… ou como usar o app.',
      sug: ['🌧️ Vai chover hoje à tarde?', '🧊 Tem risco de granizo?', '🧥 Que roupa levo amanhã?', '💬 Como ativo os alertas pelo WhatsApp?'],
      pie: 'Quem responde é uma IA com os dados do app. Pode errar: os avisos oficiais valem mais.', quedan: 'Você ainda tem {n} perguntas hoje.', queda1: 'Você ainda tem 1 pergunta hoje.',
      pen: 'Pensando…', mic: 'Perguntar com a voz', esc: 'Ouvindo… fale agora', voz: 'Ler as respostas em voz alta', oir: 'Ouvir', calla: 'Parar', noesc: 'Não entendi. Tente de novo.', nomic: 'Para usar a voz, permita o microfone no seu navegador.', err: { tope: 'Você chegou às {t} perguntas de hoje. Amanhã tem de novo.', tope_dia: 'O assistente está com muita procura hoje. Tente mais tarde.',
        premium: 'O assistente faz parte do Premium. Se já pagou, entre com o mesmo e-mail da compra.', sesion: 'Entre com a sua conta para usar o assistente.',
        fuera_tema: 'Só posso ajudar com o tempo e a segurança em tempestades.', apagado: 'O assistente não está disponível neste momento.', red: 'Sem conexão. Tente de novo.', ia: 'Não consegui responder agora. Tente de novo daqui a pouco.' } },
    en: { tip: 'I\'m Nimbus, need a hand?', btn: 'Ask Nimbus', tit: 'Nimbus', sub: 'Your weather buddy', hab: 'Talking…', ups: 'Oops!', gra: 'Thanks! 💛', mej: 'Noted, I\'ll do better next time', ph: 'Type your question…', env: 'Send', cer: 'Close',
      hola: 'Hi! I\'m Nimbus ☁️ Ask me anything about the weather in {c}: rain this afternoon, hail risk, lightning nearby… or how to use the app.',
      sug: ['🌧️ Will it rain this afternoon?', '🧊 Is there a hail risk?', '🚗 Should I move the car under cover?', '🔔 How do I turn on alerts?'],
      pie: 'Answers come from an AI using the app data. It can be wrong: official warnings come first.', quedan: '{n} questions left today.', queda1: '1 question left today.',
      pen: 'Thinking…', mic: 'Ask with your voice', esc: 'Listening… speak now', voz: 'Read answers aloud', oir: 'Listen', calla: 'Stop', noesc: 'I didn\'t catch that. Try again.', nomic: 'To use your voice, allow the microphone in your browser.', err: { tope: 'You reached today\'s {t} questions. More tomorrow.', tope_dia: 'The assistant is very busy today. Try again later.',
        premium: 'The assistant is part of Premium. If you already paid, sign in with the same email.', sesion: 'Sign in to use the assistant.',
        fuera_tema: 'I can only help with the weather and storm safety.', apagado: 'The assistant is not available right now.', red: 'No connection. Try again.', ia: 'I couldn\'t answer right now. Try again soon.' } }
  };
  function t() { return T[A.lang()] || T.pt }
  var TOPE = 10, HIST = [], abierto = false, ocupado = false, VOZ = false, HABLADA = false, REC = null, q = function (s) { return document.getElementById(s) };

  var css = '.iaF{position:fixed;right:10px;bottom:calc(98px + env(safe-area-inset-bottom));z-index:49;width:66px;height:66px;padding:0;border:0;background:none;cursor:pointer;-webkit-tap-highlight-color:transparent;filter:drop-shadow(0 10px 12px rgba(0,0,0,.4));transition:bottom .25s}'
    + '.iaF .iaC{position:absolute;inset:0;animation:iaDeriva 9s ease-in-out infinite}.iaF .iaSo{position:absolute;left:18%;right:18%;bottom:-4%;height:12%;border-radius:50%;background:radial-gradient(closest-side,rgba(0,0,0,.4),transparent);animation:iaSombra 9s ease-in-out infinite;pointer-events:none}.iaF .iaC img{width:100%;height:100%;display:block}'
    + '.iaF .iaC>i,.iaF>.iaSo{margin:0;padding:0;min-width:0;min-height:0;max-width:none;font-size:0;line-height:0;box-sizing:border-box}'
    + '.iaF .iaOj{position:absolute;top:41%;width:10.5%;height:14.5%;background:#1b2433;border-radius:50%;animation:iaBl 4.6s infinite}.iaF .iaOj::after{content:"";position:absolute;top:18%;left:22%;width:38%;height:32%;background:#fff;border-radius:50%}'
    + '.iaF .iaOj.l{left:35.5%}.iaF .iaOj.r{left:54%}.iaF .iaSm{position:absolute;left:41%;top:60%;width:17%;height:8%;border:3px solid #1b2433;border-top:0;border-radius:0 0 99px 99px;transition:height .2s}'
    + '.iaF .iaCk{position:absolute;top:58%;width:9%;height:5%;background:rgba(255,120,130,.5);border-radius:50%}.iaF .iaCk.l{left:24%}.iaF .iaCk.r{left:66%}'
    + '.iaF:hover .iaSm,.iaF:focus-visible .iaSm{height:12%}.iaF:hover .iaC,.iaF:focus-visible .iaC{animation:iaHi .6s ease-in-out 2}'
    + '.iaF .iaPm,.iaF .iaK{position:absolute;left:50%;bottom:-3px;transform:translateX(-50%);font-size:10px;font-weight:800;border-radius:6px;padding:1px 6px;white-space:nowrap}.iaF .iaPm{background:var(--amber);color:var(--amber-ink)}.iaF .iaK{display:none;background:var(--card);color:var(--text);border:1px solid var(--line)}'
    + '[data-plan="premium"] .iaF .iaPm{display:none}[data-plan="premium"] .iaF .iaK{display:block}'
    + '.iaF .iaTip{position:absolute;right:74px;bottom:22px;white-space:nowrap;background:var(--card);color:var(--text);border:1px solid var(--line);padding:7px 11px;border-radius:12px 12px 2px 12px;font-size:13px;font-weight:700;opacity:0;transform:translateX(6px);transition:opacity .3s,transform .3s;pointer-events:none}.iaF .iaTip.on{opacity:1;transform:none}'
    + '@keyframes iaFl{0%,100%{transform:translateY(0)}50%{transform:translateY(-4px)}}@keyframes iaBl{0%,93%,100%{transform:scaleY(1)}96%{transform:scaleY(.1)}}@keyframes iaHi{0%,100%{transform:rotate(0)}30%{transform:rotate(-6deg)}70%{transform:rotate(6deg)}}'
    + '.now.iaTiene{position:relative}.now.iaTiene .clk{visibility:hidden}.iaF.iaIn{position:absolute;right:auto;bottom:auto;width:66px;height:66px;margin:0;z-index:3;transition:left .8s cubic-bezier(.45,0,.3,1),top .8s cubic-bezier(.45,0,.3,1)}.iaF.iaViaja .iaC{animation:iaSalta .8s cubic-bezier(.3,0,.4,1)!important}.iaF.iaHop .iaC{animation:iaHop 1.1s ease-in-out}@keyframes iaSalta{0%{transform:scale(1.12,.84)}14%{transform:translateY(-12%) scale(.94,1.1)}50%{transform:translateY(-85%) rotate(-8deg)}86%{transform:translateY(-6%) scale(.96,1.06)}93%{transform:scale(1.14,.84)}100%{transform:none}}@keyframes iaHop{0%,36%,72%,100%{transform:none}8%,44%{transform:scale(1.1,.86)}20%{transform:translateY(-26%) scale(.95,1.08)}56%{transform:translateY(-16%) scale(.97,1.05)}30%,66%{transform:scale(1.08,.9)}}.iaF.iaIn .iaPm,.iaF.iaIn .iaK{bottom:0;font-size:8.5px;padding:0 5px}.iaF.iaIn .iaTip,.iaF.iaIn .iaCh{display:none}'
    + '.iaF .iaOj{translate:var(--ex,0) var(--ey,0);transition:translate .18s ease-out,height .15s}.iaF .iaC img{rotate:var(--tl,0deg);transition:rotate .35s ease-out}'
    + '.iaF.iaWow .iaOj{height:18%;top:39%}.iaF.iaWow .iaSm{height:7%;width:8%;left:45.5%;top:61%;border-radius:50%;border-top:3px solid #1b2433}'
    + '.iaF.iaApr .iaC{animation:none;transform:scale(.86,.8) translateY(6%);transition:transform .08s}.iaF.iaFeliz .iaC{animation:iaRebote .5s ease-out}.iaF.iaFeliz .iaOj{width:9%;height:9%;top:44%;border-radius:2px;background:none;border:0;border-left:3px solid #1b2433;border-top:3px solid #1b2433;transform:rotate(45deg);animation:none}.iaF.iaFeliz .iaOj::after{display:none}.iaF.iaFeliz .iaSm{height:12%}'
    + '.iaF.iaLlega .iaC{animation:iaLlega .6s cubic-bezier(.3,1.5,.5,1)}'
    + '@keyframes iaRebote{0%{transform:scale(.86,.8)}40%{transform:scale(1.12,1.08) translateY(-8%)}70%{transform:scale(.97,1.02)}100%{transform:none}}@keyframes iaLlega{0%{transform:translateY(-40%) scale(.4);opacity:0}100%{transform:none;opacity:1}}'
    + '.iaF .iaCh{position:absolute;top:3%;right:0;display:flex;gap:2px;align-items:center;padding:4px 5px;border-radius:9px 9px 9px 2px;background:#fff;box-shadow:0 2px 6px rgba(0,0,0,.3);z-index:1}.iaF .iaCh b{width:4px;height:4px;border-radius:50%;background:#2b6fd6;animation:iaPun 1.2s infinite}.iaF .iaCh b:nth-child(2){animation-delay:.15s}.iaF .iaCh b:nth-child(3){animation-delay:.3s}'
    + '.iaF::before{content:"";position:absolute;inset:8%;border-radius:50%;border:2px solid var(--amber);opacity:0;pointer-events:none}.iaF.iaLlama::before{animation:iaOnda 1.4s ease-out 2}.iaF.iaLlama .iaC{animation:iaSalto .9s ease-in-out}'
    + '.iaF.iaArr{bottom:auto}'
    + '@keyframes iaPun{0%,60%,100%{transform:translateY(0);opacity:.5}30%{transform:translateY(-3px);opacity:1}}@keyframes iaOnda{0%{transform:scale(.8);opacity:.9}100%{transform:scale(1.5);opacity:0}}@keyframes iaSalto{0%,100%{transform:none}20%{transform:translateY(-14%) rotate(-6deg)}40%{transform:translateY(0) scale(1.06,.94)}60%{transform:translateY(-7%) rotate(5deg)}80%{transform:none}}'
    + '.iaF .iaMn{position:absolute;left:70%;top:18%;width:38%;height:38%;transform-origin:15% 95%;transform:scale(0) rotate(0);transition:transform .25s cubic-bezier(.3,1.6,.5,1);pointer-events:none}.iaF .iaMn svg{width:100%;height:100%;display:block}'
    + '.iaF.iaSaluda .iaMn{transform:scale(1) rotate(0);animation:iaMano 2.2s ease-in-out .25s}.iaF.iaSaluda .iaOj{width:9%;height:9%;top:44%;border-radius:2px;background:none;border:0;border-left:3px solid #1b2433;border-top:3px solid #1b2433;transform:rotate(45deg);animation:none}.iaF.iaSaluda .iaOj::after{display:none}.iaF.iaSaluda .iaSm{height:12%}'
    + '@keyframes iaMano{0%,100%{transform:scale(1) rotate(0)}15%,45%,75%{transform:scale(1) rotate(-28deg)}30%,60%,90%{transform:scale(1) rotate(14deg)}}'
    + '@keyframes iaDeriva{0%,100%{transform:translate(0,0) rotate(0)}20%{transform:translate(-5%,-9%) rotate(-3deg)}40%{transform:translate(3%,-4%) rotate(2deg)}60%{transform:translate(-2%,-11%) rotate(-1deg)}80%{transform:translate(4%,-6%) rotate(3deg)}}'
    + '@keyframes iaSombra{0%,100%{transform:scale(1);opacity:.9}20%{transform:translateX(-5%) scale(.75);opacity:.55}40%{transform:translateX(3%) scale(.88);opacity:.75}60%{transform:translateX(-2%) scale(.7);opacity:.5}80%{transform:translateX(4%) scale(.82);opacity:.65}}'
    + '.iaF .iaC img{transition:filter .6s}.iaF.iaE-lluvia .iaC img{filter:brightness(.86) saturate(.75)}.iaF.iaE-granizo .iaC img{filter:brightness(.8) saturate(.7)}.iaF.iaE-rayo .iaC img{filter:brightness(.62) saturate(.6) contrast(1.1)}.iaF.iaE-viento .iaC img{filter:brightness(.92)}.iaF.iaE-nieve .iaC img{filter:brightness(1.02) saturate(.6)}.iaF.iaN3 .iaC img{filter:brightness(.55) saturate(.6) contrast(1.15)}'
    + '.iaF .iaSol{position:absolute;left:-4%;top:-6%;width:50%;height:50%;border-radius:50%;opacity:0;transform:scale(.4);transition:opacity .5s,transform .5s;background:radial-gradient(circle,#ffe36b 0 38%,#ffc21a 39% 46%,transparent 47%),repeating-conic-gradient(#ffcf3f 0 8deg,transparent 8deg 30deg);-webkit-mask:radial-gradient(circle,#000 0 70%,transparent 71%);mask:radial-gradient(circle,#000 0 70%,transparent 71%)}.iaF.iaE-sol .iaSol{opacity:1;transform:scale(1);animation:iaGira 14s linear infinite}'
    + '.iaF .iaFx{position:absolute;left:12%;right:12%;top:62%;height:50%;pointer-events:none}.iaF .iaFx>i{position:absolute;top:0;margin:0;padding:0;min-width:0;opacity:0}'
    + '.iaF.iaE-lluvia .iaFx>i{width:6.5%;height:21%;border-radius:50% 50% 50% 50%/30% 30% 70% 70%;background:#5ab0ff;animation:iaCae 1s linear infinite}'
    + '.iaF.iaE-granizo .iaFx>i{width:12%;height:12%;border-radius:50%;background:radial-gradient(circle at 35% 35%,#fff,#cfe6ff 60%,#9cc4ea);box-shadow:0 0 2px rgba(255,255,255,.8);animation:iaCae .8s cubic-bezier(.5,0,1,1) infinite}'
    + '.iaF.iaE-nieve .iaFx>i{width:10%;height:10%;border-radius:50%;background:#fff;box-shadow:0 0 3px #fff;animation:iaNieva 2.4s ease-in-out infinite}'
    + '.iaF.iaE-viento .iaFx{top:30%;left:-20%;right:-20%}.iaF.iaE-viento .iaFx>i{height:5%;width:40%;border-radius:9px;background:#fff;box-shadow:0 0 3px rgba(255,255,255,.9);animation:iaSopla 1.6s linear infinite}.iaF.iaE-viento .iaC img{rotate:-6deg}'
    + '.iaF.iaE-rayo .iaFx>i:first-child{left:38%;top:-2%;width:22%;height:46%;opacity:0;background:#ffd23f;clip-path:polygon(55% 0,20% 52%,48% 52%,30% 100%,85% 38%,56% 38%,78% 0);animation:iaDestello 3.2s infinite}.iaF.iaE-rayo .iaFx>i:not(:first-child){display:none}.iaF.iaE-rayo .iaC img{animation:iaFlash 3.2s infinite}'
    + '.iaF .iaFx>i:nth-child(1){left:8%;animation-delay:0s}.iaF .iaFx>i:nth-child(2){left:30%;animation-delay:.35s}.iaF .iaFx>i:nth-child(3){left:52%;animation-delay:.7s}.iaF .iaFx>i:nth-child(4){left:74%;animation-delay:.2s}.iaF .iaFx>i:nth-child(5){left:90%;animation-delay:.55s}'
    + '.iaF.iaE-viento .iaFx>i:nth-child(1){top:0;left:0}.iaF.iaE-viento .iaFx>i:nth-child(2){top:35%;left:0}.iaF.iaE-viento .iaFx>i:nth-child(3){top:70%;left:0}.iaF.iaE-viento .iaFx>i:nth-child(n+4){display:none}'
    + '.iaF .iaCj{position:absolute;top:35%;width:11%;height:0;border-top:3px solid #1b2433;border-radius:3px;opacity:0;transition:opacity .3s}.iaF .iaCj.l{left:34.5%;transform:rotate(14deg)}.iaF .iaCj.r{left:53.5%;transform:rotate(-14deg)}.iaF.iaN3 .iaCj{opacity:1}'
    + '.iaF.iaN1 .iaSm,.iaF.iaN2 .iaSm{height:2.5%;top:63%;border-radius:3px}.iaF.iaN3 .iaSm{height:6%;top:63%;border:3px solid #1b2433;border-bottom:0;border-radius:99px 99px 0 0}.iaF.iaN1 .iaCk,.iaF.iaN2 .iaCk,.iaF.iaN3 .iaCk{opacity:.35}'
    + '@keyframes iaGira{to{rotate:360deg}}@keyframes iaCae{0%{transform:translateY(0);opacity:0}15%{opacity:1}100%{transform:translateY(170%);opacity:0}}@keyframes iaNieva{0%{transform:translate(0,0);opacity:0}20%{opacity:1}50%{transform:translate(60%,90%)}100%{transform:translate(-30%,220%);opacity:0}}'
    + '@keyframes iaSopla{0%{transform:translateX(-30%);opacity:0}20%{opacity:1}100%{transform:translateX(260%);opacity:0}}@keyframes iaDestello{0%,82%,100%{opacity:0}84%,90%{opacity:1}87%{opacity:.3}}@keyframes iaFlash{0%,82%,100%{filter:brightness(.62) saturate(.6) contrast(1.1)}85%,89%{filter:brightness(1.25) saturate(.8)}}'
    /* Deik quiere que Nimbus se mueva siempre: muchos Android activan 'reducir animaciones' con el ahorro de batería y lo dejaban quieto */
    + '.iaP{position:fixed;left:0;right:0;bottom:0;z-index:60;max-width:520px;margin:0 auto;height:min(82vh,660px);display:flex;flex-direction:column;overflow:hidden;color:var(--text);border-radius:22px 22px 0 0;padding-bottom:env(safe-area-inset-bottom);background:linear-gradient(180deg,#bfe3ff 0,#e9f5ff 120px,#f7fbff 100%);box-shadow:0 -10px 40px rgba(0,0,0,.35);animation:iaSube .35s cubic-bezier(.2,1.2,.4,1)}'
    + '[data-theme="dark"] .iaP,:root:not([data-theme="light"]) .iaP{background:linear-gradient(180deg,#2a4f7a 0,#16283f 130px,#101d2e 100%)}'
    + '.iaP::before,.iaP::after{content:"";position:absolute;z-index:0;pointer-events:none;border-radius:50%;background:rgba(255,255,255,.35);filter:blur(1px)}.iaP::before{width:140px;height:44px;top:96px;left:-40px;box-shadow:60px -14px 0 6px rgba(255,255,255,.35);animation:iaNubeFondo 26s linear infinite}.iaP::after{width:110px;height:34px;top:58%;right:-50px;box-shadow:-46px -10px 0 4px rgba(255,255,255,.25);animation:iaNubeFondo 34s linear infinite reverse;opacity:.6}'
    + '.iaP>*{position:relative;z-index:1}'
    + '.iaP[hidden],.iaF[hidden],.iaS[hidden]{display:none}.iaS{position:fixed;inset:0;z-index:59;background:var(--scrim);-webkit-backdrop-filter:blur(2px);backdrop-filter:blur(2px)}'
    + '.iaH{display:flex;align-items:center;gap:10px;padding:20px 12px 8px 14px}.iaHt{flex:1;display:grid;line-height:1.15}.iaHt b{font-size:20px;font-weight:800;letter-spacing:-.01em;color:#0f2742}.iaHt small{font-size:12.5px;font-weight:600;color:#3d6488;min-height:15px}'
    + '[data-theme="dark"] .iaHt b,:root:not([data-theme="light"]) .iaHt b{color:#fff}[data-theme="dark"] .iaHt small,:root:not([data-theme="light"]) .iaHt small{color:#a9cdf0}'
    + '.iaH button{border:0;background:rgba(255,255,255,.55);color:#0f2742;font-size:20px;line-height:1;cursor:pointer;width:38px;height:38px;border-radius:50%;display:flex;align-items:center;justify-content:center;flex:none}'
    + '[data-theme="dark"] .iaH button,:root:not([data-theme="light"]) .iaH button{background:rgba(255,255,255,.12);color:#fff}'
    + '.iaP .iaF.iaNb{position:relative!important;inset:auto!important;width:72px!important;height:72px!important;margin:-4px 0 -8px -4px;flex:none;filter:drop-shadow(0 6px 8px rgba(0,30,70,.3));z-index:2;cursor:default}.iaNb .iaPm,.iaNb .iaK,.iaNb .iaTip{display:none!important}.iaNb .iaCh{opacity:0;transition:opacity .2s}'
    + '.iaNb.iaPiensa .iaCh{opacity:1}.iaNb.iaPiensa .iaOj{translate:-1px -3px!important}.iaNb.iaPiensa .iaC{animation:iaDuda 1.6s ease-in-out infinite}'
    + '.iaNb.iaMira .iaOj{translate:1px 3px!important}.iaNb.iaEscucha .iaOj{height:18%;top:39%}.iaNb.iaEscucha::before{animation:iaOnda 1.2s ease-out infinite}.iaNb.iaEscucha .iaSm{width:8%;left:45.5%;height:6%;border-radius:50%;border-top:3px solid #1b2433}'
    + '.iaNb.iaHabla .iaSm{animation:iaBoca .28s ease-in-out infinite alternate;border-radius:40% 40% 99px 99px;border-top:3px solid #1b2433;background:#5b2330}'
    + '.iaNb.iaTriste .iaSm{height:6%;top:63%;border:3px solid #1b2433;border-bottom:0;border-radius:99px 99px 0 0}.iaNb.iaTriste .iaOj{height:9%;top:44%}.iaNb.iaTriste .iaC{animation:iaNo .5s ease-in-out 2}'
    + '.iaEmo{position:absolute;left:72%;top:26%;font-size:22px;pointer-events:none;animation:iaEmo 1.6s ease-out forwards;z-index:3}'
    + '.iaL{flex:1;overflow-y:auto;padding:10px 14px 14px;display:flex;flex-direction:column;gap:10px;overscroll-behavior:contain}'
    + '.iaFila{display:flex;align-items:flex-end;gap:6px;align-self:flex-start;max-width:92%;animation:iaPop .35s cubic-bezier(.2,1.4,.4,1)}.iaFila img{width:30px;height:30px;flex:none;filter:drop-shadow(0 2px 3px rgba(0,30,70,.25))}'
    + '.iaM{max-width:86%;padding:10px 13px;border-radius:18px;font-size:15px;line-height:1.45;white-space:pre-wrap;word-wrap:break-word;box-shadow:0 3px 10px rgba(0,30,70,.12)}'
    + '.iaM.yo{align-self:flex-end;background:linear-gradient(135deg,#ffcf4a,#ff9f1c);color:#3a2300;border-bottom-right-radius:6px;animation:iaPop .3s cubic-bezier(.2,1.4,.4,1)}'
    + '.iaFila .iaM{max-width:none;background:#fff;color:#14263b;border-bottom-left-radius:6px}.iaFila .iaM.er{background:#fff1ef;color:#7a1f14}'
    + '[data-theme="dark"] .iaFila .iaM,:root:not([data-theme="light"]) .iaFila .iaM{background:#24405f;color:#eef5fc}'
    + '.iaDots{display:inline-flex;gap:4px;padding:4px 2px}.iaDots i{width:8px;height:8px;border-radius:50%;background:#5aa0e6;animation:iaPun 1.1s infinite}.iaDots i:nth-child(2){animation-delay:.15s}.iaDots i:nth-child(3){animation-delay:.3s}'
    + '.iaVt{display:flex;align-items:center;gap:4px;margin-top:6px;font-size:12px;color:#5c7a96;white-space:normal}.iaVt button{border:0;background:rgba(90,160,230,.12);border-radius:999px;padding:3px 8px;font-size:14px;cursor:pointer;transition:transform .15s}.iaVt button:hover{transform:scale(1.15)}.iaVt button.on{background:rgba(255,191,60,.35);transform:scale(1.15)}.iaVt[data-ok] button:not(.on){opacity:.35}'
    + '.iaG{display:flex;gap:7px;padding:2px 14px 10px;overflow-x:auto;scrollbar-width:none}.iaG::-webkit-scrollbar{display:none}'
    + '.iaG button{flex:none;border:0;background:#fff;color:#14263b;font:inherit;font-size:13.5px;font-weight:600;border-radius:999px;padding:8px 13px;cursor:pointer;box-shadow:0 3px 10px rgba(0,30,70,.14);animation:iaPop .4s cubic-bezier(.2,1.4,.4,1) backwards;transition:transform .15s}.iaG button:hover,.iaG button:focus-visible{transform:translateY(-2px) scale(1.03)}'
    + '.iaG button:nth-child(2){animation-delay:.07s}.iaG button:nth-child(3){animation-delay:.14s}.iaG button:nth-child(4){animation-delay:.21s}'
    + '[data-theme="dark"] .iaG button,:root:not([data-theme="light"]) .iaG button{background:#24405f;color:#eef5fc}'
    + '.iaB{display:flex;gap:8px;padding:8px 12px 10px;align-items:center}.iaB input{flex:1;min-width:0;font:inherit;font-size:16px;padding:12px 16px;border-radius:999px;border:2px solid transparent;background:#fff;color:#14263b;box-shadow:0 3px 12px rgba(0,30,70,.14);transition:border-color .2s}.iaB input:focus{outline:0;border-color:#5aa0e6}'
    + '[data-theme="dark"] .iaB input,:root:not([data-theme="light"]) .iaB input{background:#24405f;color:#fff}'
    + '.iaB button{border:0;border-radius:50%;width:46px;height:46px;flex:none;display:flex;align-items:center;justify-content:center;padding:0;background:linear-gradient(135deg,#ffcf4a,#ff9f1c);color:#3a2300;cursor:pointer;box-shadow:0 4px 12px rgba(255,159,28,.4);transition:transform .15s}.iaB button:active{transform:scale(.9)}.iaB button:disabled{opacity:.5}.iaB button svg{width:22px;height:22px}.iaB .iaEt{display:none}'
    + '.iaB .iaMic{background:#fff;color:#2b6fd6;box-shadow:0 3px 12px rgba(0,30,70,.14)}.iaB .iaMic svg{width:22px;height:22px}.iaB .iaMic.on{background:#e74c3c;color:#fff;animation:iaPul 1.2s infinite}'
    + '[data-theme="dark"] .iaB .iaMic,:root:not([data-theme="light"]) .iaB .iaMic{background:#24405f;color:#9fd0ff}'
    + '@keyframes iaPul{50%{box-shadow:0 0 0 8px rgba(231,76,60,.25)}}.iaH .iaV{font-size:17px}.iaH .iaV[aria-pressed=false]{opacity:.5}'
    + '@keyframes iaSube{from{transform:translateY(40px);opacity:0}to{transform:none;opacity:1}}@keyframes iaPop{from{transform:translateY(10px) scale(.85);opacity:0}to{transform:none;opacity:1}}@keyframes iaNubeFondo{from{transform:translateX(-60px)}to{transform:translateX(560px)}}'
    + '@keyframes iaDuda{0%,100%{transform:rotate(-4deg)}50%{transform:rotate(4deg) translateY(-4%)}}@keyframes iaBoca{from{height:4%}to{height:11%}}@keyframes iaNo{0%,100%{transform:none}25%{transform:translateX(-6%)}75%{transform:translateX(6%)}}@keyframes iaEmo{0%{transform:translateY(0) scale(.4);opacity:0}20%{transform:translateY(-6px) scale(1.1);opacity:1}100%{transform:translate(34px,-14px) scale(1);opacity:0}}'
    + '.iaO{display:inline-block;margin:4px 0 0;border:0;background:transparent;color:#2b6fd6;font-weight:600;font:inherit;font-size:12px;cursor:pointer;padding:2px 4px;text-decoration:underline}'
    + '.iaN{font-size:11px;color:#5c7a96;padding:0 16px 10px;line-height:1.35;text-align:center}'
    + '.cqmini:not([hidden])~.iaF{bottom:calc(146px + env(safe-area-inset-bottom))}'
    + '.iaNb .iaCh{display:none!important}[data-theme="dark"] .iaP::before,[data-theme="dark"] .iaP::after,:root:not([data-theme="light"]) .iaP::before,:root:not([data-theme="light"]) .iaP::after{background:rgba(255,255,255,.07);box-shadow:none}[data-theme="dark"] .iaM .iaO,:root:not([data-theme="light"]) .iaM .iaO{color:#9cc9ff}'
    + '@media (min-width:1100px){.cqmini{right:124px!important}.iaF,.cqmini:not([hidden])~.iaF{bottom:24px;right:24px;width:84px;height:84px}.iaF .iaTip{right:88px;bottom:30px}.iaP{right:24px;left:auto;bottom:24px;border-radius:22px;width:420px}}';
  var st = document.createElement('style'); st.textContent = css; document.head.appendChild(st);

  var ICO = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M7 18a5 5 0 0 1-.6-9.96A6 6 0 0 1 18 9a4.5 4.5 0 0 1-.5 9H13l-4 3v-3z"/><path d="M10 12h.01M13.5 12h.01"/></svg>';
  /* la nube del logo con carita: es el botón flotante del asistente */
  var NUBE = '<i class="iaSo" aria-hidden="true"></i><span class="iaC" aria-hidden="true"><i class="iaSol"></i><img src="/assets/nube-asistente.webp?v=3" alt="" width="70" height="70"><i class="iaMn"><svg viewBox="0 0 40 40"><defs><linearGradient id="iaMg" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#ffffff"/><stop offset="1" stop-color="#d3dbe6"/></linearGradient></defs><g fill="#a3b0c2"><circle cx="20" cy="26" r="11"/><circle cx="11" cy="16" r="7"/><circle cx="20" cy="11" r="7.5"/><circle cx="29" cy="16" r="7"/></g><g fill="url(#iaMg)"><circle cx="20" cy="26" r="10"/><circle cx="11" cy="16" r="6"/><circle cx="20" cy="11" r="6.5"/><circle cx="29" cy="16" r="6"/></g></svg></i><i class="iaCh"><b></b><b></b><b></b></i><i class="iaOj l"></i><i class="iaOj r"></i><i class="iaCk l"></i><i class="iaCk r"></i><i class="iaSm"></i><i class="iaCj l"></i><i class="iaCj r"></i><i class="iaFx"></i></span>';
  var F = document.createElement('button'); F.type = 'button'; F.className = 'iaF'; F.hidden = true;
  var S = document.createElement('div'); S.className = 'iaS'; S.hidden = true;
  var P = document.createElement('div'); P.className = 'iaP'; P.hidden = true; P.setAttribute('role', 'dialog'); P.setAttribute('aria-modal', 'true'); P.setAttribute('aria-labelledby', 'iaT');
  P.innerHTML = '<div class="iaH"><span class="iaF iaNb" id="iaNb" aria-hidden="true"></span><div class="iaHt"><b id="iaT"></b><small id="iaSt"></small></div><button type="button" class="iaV" id="iaV" aria-pressed="false">🔊</button><button type="button" id="iaX">×</button></div>'
    + '<div class="iaL" id="iaL" aria-live="polite"></div><div class="iaG" id="iaG"></div>'
    + '<form class="iaB" id="iaFm"><input id="iaQ" maxlength="500" autocomplete="off" enterkeyhint="send"><button type="button" class="iaMic" id="iaMic" hidden><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><rect x="9" y="3" width="6" height="11" rx="3"/><path d="M5 11a7 7 0 0 0 14 0M12 18v3"/></svg></button><button id="iaE" type="submit"><svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M3.4 20.4 21 12 3.4 3.6 3.3 10l12.6 2-12.6 2z"/></svg><span class="iaEt"></span></button></form><p class="iaN" id="iaN"></p>';
  document.body.appendChild(F); document.body.appendChild(S); document.body.appendChild(P);

  function textos() {
    var x = t(); var nb = q('iaNb'); if (nb && !nb.firstChild) nb.innerHTML = NUBE.replace('<i class="iaCh"><b></b><b></b><b></b></i>', '<i class="iaCh"><b></b><b></b><b></b></i>'); ESTADO = ''; F.innerHTML = NUBE + '<span class="iaTip">' + x.tip + '</span><span class="iaK">IA</span><span class="iaPm">Premium</span>'; F.title = x.btn; F.setAttribute('aria-label', x.btn);
    q('iaT').textContent = x.tit; q('iaMic').setAttribute('aria-label', x.mic); q('iaMic').title = x.mic; q('iaV').setAttribute('aria-label', x.voz); q('iaV').title = x.voz; q('iaV').setAttribute('aria-pressed', VOZ ? 'true' : 'false'); q('iaX').setAttribute('aria-label', x.cer); q('iaQ').placeholder = x.ph; q('iaE').setAttribute('aria-label', x.env); q('iaE').title = x.env; if (!ESTNB) q('iaSt').textContent = x.sub;
    if (!q('iaN').dataset.n) q('iaN').textContent = x.pie;
  }
  function burbuja(txt, cls) { var d = document.createElement('div'); d.className = 'iaM ' + cls; d.textContent = txt; var fila = d;
    if (/^ia/.test(cls)) { fila = document.createElement('div'); fila.className = 'iaFila'; fila.innerHTML = '<img src="/assets/nube-asistente.webp?v=3" alt="" width="30" height="30">'; fila.appendChild(d) }
    d.quitar = function () { fila.remove() }; q('iaL').appendChild(fila); q('iaL').scrollTop = q('iaL').scrollHeight; return d }
  function escribiendo() { var d = burbuja('', 'ia pen'); d.innerHTML = '<span class="iaDots"><i></i><i></i><i></i></span>'; d.setAttribute('aria-label', t().pen); return d }
  /* Nimbus en la ventana: escucha, piensa, contesta, habla y reacciona */
  var NB = null, ESTNB = '';
  function nimbus(est) { NB = NB || q('iaNb'); if (!NB) return; ['iaEscucha', 'iaPiensa', 'iaHabla', 'iaTriste', 'iaMira'].forEach(function (c) { NB.classList.remove(c) });
    if (est) NB.classList.add(est); ESTNB = est || ''; var x = t(); q('iaSt').textContent = est === 'iaEscucha' ? x.esc : est === 'iaPiensa' ? x.pen : est === 'iaHabla' ? x.hab : x.sub }
  function gesto(c, ms) { NB = NB || q('iaNb'); if (!NB) return; NB.classList.remove(c); void NB.offsetWidth; NB.classList.add(c); setTimeout(function () { NB.classList.remove(c) }, ms) }
  function emoji(e) { NB = NB || q('iaNb'); if (!NB) return; var s = document.createElement('span'); s.className = 'iaEmo'; s.textContent = e; NB.appendChild(s); setTimeout(function () { s.remove() }, 1600) }
  function emojiDe(txt) { var x = String(txt).toLowerCase(); return /granizo|hail/.test(x) ? '🧊' : /rayo|tormenta|raio|tempestade|lightning|thunder/.test(x) ? '⚡' : /viento|vento|wind|ráfaga|rajada/.test(x) ? '💨' : /lluvia|llueve|chuva|chove|rain/.test(x) ? '🌧️' : /sol|sunny|despejado|limpo/.test(x) ? '☀️' : /frío|frio|cold|helada|geada/.test(x) ? '🧣' : '✨' }
  function votos(div, txt) { var v = document.createElement('span'); v.className = 'iaVt';
    ['👍', '👎'].forEach(function (e, i) { var b = document.createElement('button'); b.type = 'button'; b.textContent = e; b.setAttribute('aria-label', i ? 'No me sirvió' : 'Me sirvió');
      b.onclick = function () { if (v.dataset.ok) return; v.dataset.ok = '1'; b.classList.add('on'); if (i) { gesto('iaTriste', 1600); emoji('🙏'); v.insertAdjacentText('beforeend', ' ' + t().mej) } else { gesto('iaFeliz', 700); emoji('💛'); v.insertAdjacentText('beforeend', ' ' + t().gra) } A.medir('ia_voto', { ok: i ? 0 : 1 }) };
      v.appendChild(b) }); div.appendChild(v) }
  function sugerencias() { var g = q('iaG'); g.innerHTML = ''; if (HIST.length) return;
    t().sug.forEach(function (s) { var b = document.createElement('button'); b.type = 'button'; b.textContent = s; b.onclick = function () { preguntar(s) }; g.appendChild(b) }) }
  function pie(n) { var x = t(); q('iaN').dataset.n = '1'; q('iaN').textContent = x.pie + (n == null ? '' : ' ' + (n === 1 ? x.queda1 : x.quedan.replace('{n}', n))) }

  function abrir() {
    if (!A.tok()) { A.cuenta(); return }
    if (!A.prem()) { A.bloqueo(); A.medir('ia_bloqueo'); return }
    textos(); P.hidden = false; S.hidden = false; abierto = true; nimbus(''); setTimeout(function () { gesto('iaSaluda', 2600) }, 250);
    if (!q('iaL').children.length) burbuja(t().hola.replace('{c}', A.nombre() || ''), 'ia');
    sugerencias(); setTimeout(function () { q('iaQ').focus() }, 50); A.medir('ia_abrir');
  }
  function cerrar() { callar(); if (REC) try { REC.abort() } catch (e) {} P.hidden = true; S.hidden = true; abierto = false; F.focus() }

  function preguntar(txt) {
    txt = String(txt || '').trim(); if (!txt || ocupado) return;
    ocupado = true; q('iaE').disabled = true; q('iaQ').value = ''; q('iaG').innerHTML = '';
    burbuja(txt, 'yo'); var pen = escribiendo(); nimbus('iaPiensa');
    fetch('/api/asistente.php', { method: 'POST', headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ token: A.tok(), pregunta: txt, c: A.ciudad(), lang: A.lang(), pantalla: A.pantalla(), hist: HIST.slice(-3), ubic: A.prec ? A.prec() : null }) })
      .then(function (r) { return r.json() })
      .then(function (j) {
        pen.quitar(); nimbus('');
        if (j.ok) { var bb = burbuja(j.respuesta, 'ia'); botonOir(bb, j.respuesta); votos(bb, j.respuesta); gesto('iaFeliz', 700); emoji(emojiDe(j.respuesta)); if (VOZ || HABLADA) decir(j.respuesta); HABLADA = false; HIST.push({ q: txt, a: j.respuesta }); pie(j.quedan); A.medir('ia_pregunta'); return }
        var m = t().err[j.error] || t().err.ia; burbuja(m.replace('{t}', TOPE), 'ia er'); gesto('iaTriste', 1800);
        if (j.quedan != null) pie(j.quedan);
        if (j.error === 'premium') setTimeout(function () { cerrar(); A.bloqueo() }, 1800);
        if (j.error === 'sesion') setTimeout(function () { cerrar(); A.cuenta() }, 1500);
      })
      .catch(function () { pen.quitar(); nimbus(''); burbuja(t().err.red, 'ia er'); gesto('iaTriste', 1800) })
      .then(function () { ocupado = false; HABLADA = false; q('iaE').disabled = false });
  }

  /* ---- voz: micrófono (reconocimiento del navegador) y lectura en voz alta (voces del celular). Sin costo: no pasa por el servidor. ---- */
  try { VOZ = localStorage.getItem('avisosul-iaVoz') === '1' } catch (e) {}
  var LOC = { es: 'es-AR', pt: 'pt-BR', en: 'en-AU' };
  var TTS = 'speechSynthesis' in window && 'SpeechSynthesisUtterance' in window;
  var SR = window.SpeechRecognition || window.webkitSpeechRecognition;
  if (!TTS) q('iaV').hidden = true;
  function limpio(t) { return String(t).replace(/[\u{1F000}-\u{1FAFF}\u{2600}-\u{27BF}\u{FE0F}\u{200D}]/gu, '').replace(/\s+/g, ' ').trim() }
  /* la voz habla el idioma de la respuesta con el acento del país del lugar conectado (si el celular tiene esa voz),
     y entre las voces disponibles elige las de mejor calidad (neuronales / naturales) */
  function locPara(l) { var p = String((A.pais && A.pais()) || '').toLowerCase(), m = { es: 'ar uy py cl bo pe co ec ve mx es us', pt: 'br pt', en: 'au us gb nz ca ie' }[l] || '';
    return p && (' ' + m + ' ').indexOf(' ' + p + ' ') >= 0 ? l + '-' + p.toUpperCase() : (LOC[l] || 'pt-BR') }
  function vozPara(l) { var vs = speechSynthesis.getVoices() || [], loc = locPara(l).toLowerCase(), pre = loc.slice(0, 2);
    var cal = function (v) { var n = (v.name || '') + ' ' + (v.voiceURI || ''); return (/natural|neural|online|premium|enhanced|mejorad|aprimorad/i.test(n) ? 3 : 0) + (/google/i.test(n) ? 2 : 0) + (v.localService === false ? 1 : 0) };
    var de = function (f) { return vs.filter(f).sort(function (x, y) { return cal(y) - cal(x) })[0] };
    var ln = function (v) { return (v.lang || '').replace('_', '-').toLowerCase() };
    return de(function (v) { return ln(v) === loc }) || (pre === 'es' && de(function (v) { return /^es-(ar|uy|419|us|mx)/.test(ln(v)) })) || de(function (v) { return ln(v).indexOf(pre) === 0 }) || null }
  function decir(t) { if (!TTS) return; try { speechSynthesis.cancel(); var u = new SpeechSynthesisUtterance(limpio(t)), l = A.lang(), v = vozPara(l);
    u.lang = v ? v.lang : locPara(l); if (v) u.voice = v; u.rate = 1.03; u.pitch = 1.12;   /* un poquito más agudo: voz de nube simpática */ u.onstart = function () { nimbus('iaHabla') }; u.onend = u.onerror = function () { if (ESTNB === 'iaHabla') nimbus('') }; speechSynthesis.speak(u) } catch (e) {} }
  function callar() { if (TTS) try { speechSynthesis.cancel() } catch (e) {} if (ESTNB === 'iaHabla') nimbus('') }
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
      r.onend = function () { REC = null; m.classList.remove('on'); if (ESTNB === 'iaEscucha') nimbus(''); q('iaQ').placeholder = ph;
        if (dicho.trim()) { HABLADA = true; preguntar(dicho) } else if (abierto) q('iaQ').placeholder = t().noesc };
      try { r.start(); m.classList.add('on'); nimbus('iaEscucha'); q('iaQ').value = ''; q('iaQ').placeholder = t().esc; A.medir('ia_mic') } catch (e) { REC = null }
    };
  }

  F.onclick = function (e) { e.stopPropagation(); momento('iaFeliz', 600); setTimeout(abrir, 180) }; F.addEventListener('keydown', function (e) { e.stopPropagation() }); S.onclick = cerrar; q('iaX').onclick = cerrar;
  q('iaFm').onsubmit = function (e) { e.preventDefault(); preguntar(q('iaQ').value) };
  q('iaQ').addEventListener('input', function () { if (!ESTNB || ESTNB === 'iaMira') { nimbus(this.value ? 'iaMira' : ''); } });
  q('iaQ').addEventListener('blur', function () { if (ESTNB === 'iaMira') nimbus('') });
  document.addEventListener('keydown', function (e) { if (abierto && e.key === 'Escape') cerrar() });
  try { new MutationObserver(function () { textos(); if (!HIST.length && abierto) { q('iaL').innerHTML = ''; burbuja(t().hola.replace('{c}', A.nombre() || ''), 'ia'); sugerencias() } }).observe(document.documentElement, { attributes: true, attributeFilter: ['data-lang'] }) } catch (e) {}

  /* en celulares la nube va a la derecha, dentro del cuadro de riesgo de ahora (#ryBig), donde no tapa nada;
     si ese cuadro no está (sin datos) o en PC, queda flotante abajo a la derecha */
  var MQ = window.matchMedia ? window.matchMedia('(max-width:1099px)') : { matches: false }, pend = 0;
  /* en el celular, Nimbus vive en el cuadro "Ahora", en el lugar del reloj grande (la hora sigue en el cuadro de abajo);
     cada tanto salta a otro cuadro, se sienta en su borde, saluda y vuelve */
  function rel(el, card) { var a = el.getBoundingClientRect(), b = card.getBoundingClientRect(); return { l: a.left - b.left, t: a.top - b.top, w: a.width, h: a.height } }
  function casa() { var ck = q('bigClock'), card = CARD; if (!ck || !card) return; var h = ck.parentNode, r = rel(h, card);
    F.style.left = Math.round(r.l + r.w - 62) + 'px'; F.style.top = Math.round(r.t + r.h / 2 - 32) + 'px' }
  function ubicar() {
    pend = 0; var ck = q('bigClock'), card = ck && ck.closest('.now'), h = ck && ck.parentNode; CARD = card;
    if (h && h !== VIGILO && window.IntersectionObserver) { VIGILO = h; new IntersectionObserver(function (es) { VISTO = es[0].isIntersecting; pedirUbicar() }, { rootMargin: '-30px 0px 0px 0px' }).observe(h) }
    var dentro = MQ.matches && card && !card.hidden && card.offsetParent !== null && VISTO;
    if (dentro) { if (F.parentNode !== card) card.appendChild(F); F.classList.add('iaIn'); card.classList.add('iaTiene'); F.style.right = ''; if (!VIAJE) casa() }
    else { volver(true); if (F.parentNode !== document.body) document.body.appendChild(F); F.classList.remove('iaIn'); F.style.left = ''; if (card) card.classList.remove('iaTiene') }
    /* al bajar, en el celular queda anclada justo debajo de la barra fija de riesgo de arriba (#fx) */
    var fx = document.getElementById('fx'), arriba = !dentro && MQ.matches && fx && !fx.hidden;
    if (arriba) { F.classList.add('iaArr'); F.style.top = (fx.offsetTop + fx.offsetHeight + 8) + 'px'; F.style.right = Math.max(6, window.innerWidth - fx.offsetLeft - fx.offsetWidth) + 'px' }
    else if (F.classList.contains('iaArr')) { F.classList.remove('iaArr'); F.style.top = ''; F.style.right = '' }
    else if (!dentro) F.style.top = '';
    var modo = dentro ? 'c' : arriba ? 'a' : 'f';
    if (modo !== MODO && !F.hidden) momento('iaLlega', 650); MODO = modo;   // al anclarse o volver al cuadro, entra con un saltito
  }
  var CARD = null, VIAJE = 0, VT = [], visitas = 0, ULTV = Date.now();
  function volver(ya) { VT.forEach(clearTimeout); VT = []; if (VIAJE && !ya) { momento('iaViaja', 820); casa() } VIAJE = 0 }
  function visitar() {
    if (!CARD || !F.classList.contains('iaIn') || VIAJE) return;
    var ds = [q('ryBig'), q('wxHoy'), q('wxHoy') && q('wxHoy').nextElementSibling].filter(function (e) { return e && !e.hidden && e.offsetParent !== null });
    if (!ds.length) return; var el = ds[visitas % ds.length], r = rel(el, CARD); visitas++; ULTV = Date.now(); VIAJE = 1;
    momento('iaViaja', 820); F.style.left = Math.round(r.l + r.w - 74) + 'px'; F.style.top = Math.round(r.t - 34) + 'px';
    VT.push(setTimeout(function () { if (NIVEL < 3) momento('iaSaluda', 2200); else momento('iaHop', 1100) }, 850));
    VT.push(setTimeout(function () { momento('iaViaja', 820); casa() }, 3600));
    VT.push(setTimeout(function () { VIAJE = 0; VT = [] }, 4450));
  }
  var VIGILO = null, VISTO = true, MODO = '';
  F.addEventListener('pointerdown', function () { if (VIAJE) volver() });
  window.addEventListener('resize', pedirUbicar);
  /* para que se note que es un botón: cada tanto salta y hace una onda, más seguido al principio */
  /* la nube se viste según el tiempo y la alerta de ahora del lugar elegido: sol, lluvia, granizo, rayos, viento o nieve,
     y la cara pasa de tranquila a atenta o preocupada según el nivel */
  var NIVEL = 0, ESTADO = '';
  function vestir() {
    var e = A.estado ? A.estado() : null; if (!e) return;
    var ra = e.ra || {}, n = 0, f = '', pri = { granizo: 4, raios: 3, vendaval: 2, chuva: 1 };
    for (var k in pri) { var v = ra[k] || 0; if (v > n || (v === n && v > 0 && pri[k] > (pri[f] || 0))) { n = v; f = k } }
    var c = (e.code || '').toLowerCase(), est = { granizo: 'granizo', raios: 'rayo', vendaval: 'viento', chuva: 'lluvia' }[f] || '';
    if (!est) est = /thunder/.test(c) ? 'rayo' : /snow|sleet/.test(c) ? 'nieve' : /rain|drizzle|shower/.test(c) ? 'lluvia' : /clearsky|fair/.test(c) && !/night/.test(c) ? 'sol' : '';
    if (!est && e.temp !== null && e.temp <= 0) est = 'nieve';
    var clave = est + n; if (clave === ESTADO) return; ESTADO = clave; NIVEL = n;
    F.className = F.className.replace(/\biaE-\w+|\biaN\d/g, '').replace(/\s+/g, ' ').trim();
    if (est) F.classList.add('iaE-' + est); F.classList.add('iaN' + n);
    var nb = q('iaNb'); if (nb) { nb.className = nb.className.replace(/\biaE-\w+|\biaN\d/g, '').replace(/\s+/g, ' ').trim(); if (est) nb.classList.add('iaE-' + est); nb.classList.add('iaN' + n); var fx2 = nb.querySelector('.iaFx'); if (fx2 && !fx2.children.length) fx2.innerHTML = '<i></i><i></i><i></i><i></i><i></i>' }
    var fx = F.querySelector('.iaFx'); if (fx && !fx.children.length) fx.innerHTML = '<i></i><i></i><i></i><i></i><i></i>';
  }
  setInterval(vestir, 3000); setTimeout(vestir, 800);

  /* mientras nadie la usa, saluda con la manito; las primeras veces también hace una onda dorada */
  var ACT = Date.now(), ULT = 0, saludos = 0;
  ['pointerdown', 'keydown', 'scroll'].forEach(function (n) { window.addEventListener(n, function () { ACT = Date.now() }, { passive: true }) });
  setInterval(function () { if (F.hidden || abierto || document.hidden) return; var t = Date.now();
    if (VIAJE) return;
    /* en su casa (cuadro Ahora): saltitos para mostrar que está, y cada tanto viaja a otro cuadro */
    if (F.classList.contains('iaIn') && t - ACT > 3000 && t - ULTV > (visitas < 2 ? 11000 : 24000)) { visitar(); ULT = t; return }
    if (t - ACT > 4000 && t - ULT > (saludos < 3 || NIVEL >= 2 ? 7000 : 14000)) { ULT = t; saludos++;
      if (F.classList.contains('iaIn') && saludos % 2) { momento('iaHop', 1100); return }
      if (NIVEL < 3) momento('iaSaluda', 2600); if (saludos <= 3 || NIVEL >= 2) momento('iaLlama', 2900) } }, 1000);
  function momento(c, ms) { F.classList.remove(c); void F.offsetWidth; F.classList.add(c); clearTimeout(F['_' + c]); F['_' + c] = setTimeout(function () { F.classList.remove(c) }, ms) }

  /* la nube está viva: mira hacia donde tocás o movés el mouse, se sorprende si tocás la pantalla,
     se aplasta al tocarla y se inclina cuando bajás o subís la página */
  var mirar = 0, mx = 0, my = 0;
  function ojos() { mirar = 0; if (F.hidden) return; var r = F.getBoundingClientRect(), dx = mx - (r.left + r.width * .7), dy = my - (r.top + r.height * .45), d = Math.hypot(dx, dy) || 1, k = Math.min(1, d / 160) * 1.8;
    F.style.setProperty('--ex', (dx / d * k).toFixed(2) + 'px'); F.style.setProperty('--ey', (dy / d * k).toFixed(2) + 'px') }
  function apuntar(e) { mx = e.clientX; my = e.clientY; if (!mirar) mirar = requestAnimationFrame(ojos) }
  document.addEventListener('pointermove', apuntar, { passive: true });
  document.addEventListener('pointerdown', function (e) { apuntar(e); if (!F.contains(e.target)) momento('iaWow', 450) }, { passive: true });
  F.addEventListener('pointerdown', function () { F.classList.add('iaApr') });
  ['pointerup', 'pointercancel', 'pointerleave'].forEach(function (n) { F.addEventListener(n, function (e) { if (!F.classList.contains('iaApr')) return; F.classList.remove('iaApr'); if (n === 'pointerup') momento('iaFeliz', 600) }) });
  var yAnt = window.scrollY, quieto = 0;
  window.addEventListener('scroll', function () { var y = window.scrollY, v = Math.max(-12, Math.min(12, (y - yAnt) * .6)); yAnt = y;
    F.style.setProperty('--tl', (-v).toFixed(1) + 'deg'); F.style.setProperty('--ey', (v > 0 ? 1.6 : v < 0 ? -1.6 : 0) + 'px');
    clearTimeout(quieto); quieto = setTimeout(function () { F.style.setProperty('--tl', '0deg'); F.style.setProperty('--ey', '0px') }, 160) }, { passive: true });
  function pedirUbicar() { if (!pend) pend = requestAnimationFrame(ubicar) }
  try { new MutationObserver(pedirUbicar).observe(document.body, { childList: true, subtree: true, attributes: true, attributeFilter: ['hidden'] }) } catch (e) {}
  if (MQ.addEventListener) MQ.addEventListener('change', pedirUbicar);

  /* solo si el servidor tiene el asistente encendido; también pasa a ✓ la fila de la tabla Gratis/Premium */
  fetch('/api/asistente.php', { cache: 'no-store' }).then(function (r) { return r.json() }).then(function (j) {
    if (!j || !j.activo) return; TOPE = j.tope || 10; textos(); F.hidden = false; ubicar(); vestir();
    var hn = location.hash; if (hn === '#nimbus' || hn === '#nimbus-voz') { try { history.replaceState(null, '', location.pathname + location.search) } catch (e) {} setTimeout(function () { A.medir(/src=twa/.test(location.search) ? 'ia_widget' : 'ia_push'); abrir(); if (hn === '#nimbus-voz' && abierto) setTimeout(function () { var m = q('iaMic'); if (m && !m.hidden) m.click() }, 500) }, 1200) }   // viene de la notificación o del widget   // viene de la notificación de la novedad
    try { if (!sessionStorage.getItem('avisosul-iaTip')) { sessionStorage.setItem('avisosul-iaTip', '1'); setTimeout(function () { var e = F.querySelector('.iaTip'); if (!e || F.hidden) return; e.classList.add('on'); setTimeout(function () { e.classList.remove('on') }, 5000) }, 2500) } } catch (e) {}
    [].forEach.call(document.querySelectorAll('[role="row"].pr'), function (r) {
      if (!/IA|AI/.test(r.textContent)) return; r.classList.remove('pr'); [].forEach.call(r.querySelectorAll('em'), function (e) { e.remove() });
      var i = document.createElement('i'); i.textContent = '✓'; r.appendChild(i);
    });
  }).catch(function () {});
})();
