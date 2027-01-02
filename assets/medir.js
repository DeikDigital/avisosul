/* Aviso Sul — medición: embudo propio (sin datos personales) + Píxel de Meta si está cargado en /admin/.
   window.medir(paso, eventoMeta, datos): cada paso del embudo cuenta una vez por día por dispositivo. */
(function(){
  /* data-solo="pixel" (21/12): solo el Píxel de Meta y la API de conversiones, sin el embudo ni el uso. Lo usa la vista mini suelta (/vista/), que mide su uso por su cuenta. */
  var SOLO=!!(document.currentScript&&document.currentScript.getAttribute('data-solo')==='pixel');
  function LS(k,v){try{if(v===undefined)return localStorage.getItem('avisosul-'+k);localStorage.setItem('avisosul-'+k,v)}catch(e){return null}}
  var pais=function(){var d=document.documentElement,p=(d.getAttribute('data-pais')||'').toLowerCase();return p==='ar'||d.getAttribute('data-pago')==='ar'?'ar':/^[a-z]{2}$/.test(p)?p:'br'};   /* 11/12: cada país por separado (antes todo lo que no era AR contaba como BR) */
  var cola=[],px=null;
  function fb(){if(!window.fbq||!px)return;try{window.fbq.apply(null,arguments)}catch(e){}}
  window.medir=function(paso,ev,datos,em){
    var dia=new Date().toISOString().slice(0,10),k='emb-'+paso;
    if(paso&&LS(k)!==dia){LS(k,dia);try{var b=new Blob([JSON.stringify({e:paso,pais:pais()})],{type:'application/json'});if(!(navigator.sendBeacon&&navigator.sendBeacon('/api/evento.php',b)))fetch('/api/evento.php',{method:'POST',body:b,keepalive:true})}catch(e){}}
    if(ev){var x=[ev,datos||{},'e'+Date.now().toString(36)+Math.random().toString(36).slice(2,10),em||LS('cuentaEmail')||''];if(window.fbq&&px)enviar(x);else cola.push(x)}};
  /* mismo evento por el Píxel y por el servidor (API de conversiones), con el mismo id: Meta no lo cuenta doble */
  function ck(n){var m=document.cookie.match(new RegExp('(?:^|; )'+n+'=([^;]*)'));return m?decodeURIComponent(m[1]):''}
  function enviar(x){if(LS('pxNo'))return;fb('track',x[0],x[1],{eventID:x[2]});
    setTimeout(function(){try{var d=x[1]||{},b=JSON.stringify({ev:x[0],eid:x[2],url:location.href,fbp:ck('_fbp'),fbc:ck('_fbc'),em:x[3],pais:pais(),value:d.value,currency:d.currency,content_name:d.content_name});
      if(!(navigator.sendBeacon&&navigator.sendBeacon('/api/capi.php',new Blob([b],{type:'application/json'}))))fetch('/api/capi.php',{method:'POST',body:b,keepalive:true})}catch(e){}},300)}
  /* aviso de cookies de Meta: una sola vez, sin tapar la pantalla; "No, gracias" no carga el Píxel */
  /* Reino Unido, Irlanda y el resto de Europa (2/1/2027): ahí la ley pide permiso ANTES de cargar el Píxel, así que solo carga si toca OK */
  var EUR=(function(){try{return /^(Europe\/|Atlantic\/(Canary|Madeira|Azores|Reykjavik|Faroe))/.test(Intl.DateTimeFormat().resolvedOptions().timeZone||'')}catch(e){return false}})();
  function aviso(cargar){if(LS('pxOk'))return cargar();if(LS('pxNo'))return;
    var lg=(document.documentElement.getAttribute('data-lang')||document.documentElement.lang||''),es=lg.indexOf('es')===0,en=lg.indexOf('en')===0,d=document.createElement('div');
    d.setAttribute('role','region');d.style.cssText='position:fixed;left:10px;right:10px;bottom:10px;z-index:70;max-width:560px;margin:0 auto;background:#14202f;color:#e8eef6;border:1px solid #2c3d52;border-radius:12px;padding:10px 12px;font:13px/1.35 system-ui,sans-serif;display:flex;gap:10px;align-items:center;box-shadow:0 8px 24px rgba(0,0,0,.4)';
    d.innerHTML='<span style="flex:1">'+(es?'Usamos cookies de Meta para medir nuestros anuncios. <a href="/privacidade/" style="color:#ffbe2e">Más info</a>':en?'We use Meta cookies to measure our ads. <a href="/privacy/" style="color:#ffbe2e">Learn more</a>':'Usamos cookies da Meta para medir nossos anúncios. <a href="/privacidade/" style="color:#ffbe2e">Saiba mais</a>')+'</span><button type="button" data-r="1" style="background:none;border:0;color:#9fb3c8;font:inherit;cursor:pointer">'+(es?'No, gracias':en?'No, thanks':'Não, obrigado')+'</button><button type="button" data-r="0" style="background:#ffbe2e;color:#1b1300;border:0;border-radius:8px;padding:7px 12px;font:inherit;font-weight:800;cursor:pointer">OK</button>';
    d.addEventListener('click',function(e){var r=e.target.getAttribute('data-r');if(r===null)return;d.remove();if(r==='1'){LS('pxNo','1');cola=[];fb('consent','revoke')}else{LS('pxOk','1');if(EUR)cargar()}});
    document.body.appendChild(d);if(!EUR)cargar()}
  function cargarPixel(id){px=id;
    !function(f,b,e,v,n,t,s){if(f.fbq)return;n=f.fbq=function(){n.callMethod?n.callMethod.apply(n,arguments):n.queue.push(arguments)};if(!f._fbq)f._fbq=n;n.push=n;n.loaded=!0;n.version='2.0';n.queue=[];t=b.createElement(e);t.async=!0;t.src=v;s=b.getElementsByTagName(e)[0];s.parentNode.insertBefore(t,s)}(window,document,'script','https://connect.facebook.net/en_US/fbevents.js');
    fb('init',id);fb('track','PageView');cola.forEach(enviar);cola=[]}
  function conf(){fetch('/api/evento.php?conf=1').then(function(r){return r.json()}).then(function(j){if(j&&j.pixel&&!LS('pxNo'))aviso(function(){if(!LS('pxNo'))cargarPixel(j.pixel)})}).catch(function(){})}
  if(SOLO){if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',conf);else conf();return}
  /* ---- uso de la app (13/12/2026): quién vuelve, por dónde entra (push, mail, WhatsApp, anuncio, ícono) y qué funciones usa.
     Va a /api/uso.php. Con cuenta se guarda por cuenta (el servidor guarda un hash del email, no el email); sin cuenta, por un id al azar del dispositivo. ---- */
  var Q=new URLSearchParams(location.search),REF=(function(){try{return document.referrer?new URL(document.referrer).hostname:''}catch(e){return''}})();
  function usoId(){var i=LS('uid');if(!i||!/^[a-z0-9]{8,24}$/.test(i)){i=(Math.random().toString(36).slice(2,10)+Date.now().toString(36)).slice(0,20);LS('uid',i)}return i}
  function fuente(){var ab=(Q.get('ab')||'').toLowerCase(),s=(Q.get('utm_source')||'').toLowerCase(),m=(Q.get('utm_medium')||'').toLowerCase();
    if(/^(push|mail|wa)$/.test(ab))return ab;
    if(/mail|brevo/.test(s+' '+m))return 'mail';if(/whats/.test(s)||s==='wa'||m==='wa')return 'wa';
    if(Q.has('fbclid')||/^(meta|facebook|fb|instagram|ig)$/.test(s))return 'meta';if(Q.has('gclid')||/google/.test(s))return 'google';
    if(REF&&REF!==location.hostname&&!/(^|\.)(avisosul|hailahead)\.com$/.test(REF)){if(/(^|\.)google\.|bing\.|duckduckgo|yahoo\./.test(REF))return 'buscador';if(/facebook|instagram|fb\.|messenger/.test(REF))return 'meta';if(/whatsapp/.test(REF))return 'wa';return 'otro'}
    try{if(matchMedia('(display-mode: standalone)').matches||navigator.standalone)return 'app'}catch(e){}
    return 'directo'}
  function ciudad(){var m=/^\/([a-z]+)(\/|$)/.exec(location.pathname),s=m&&!/^(app|planos|admin|instalar|privacidade|termos|reembolso|hail)$/.test(m[1])?m[1]:(LS('c')||'');return /^[a-z]{2,30}$/.test(s)?s:''}
  function uso(x){try{var o=null;try{o=JSON.parse(LS('origen')||'null')}catch(e){}var p=o&&(o.pri||o.ult);
    x.id=usoId();x.em=LS('cuentaEmail')||'';x.pais=pais();x.c=ciudad();x.pr=document.documentElement.getAttribute('data-plan')==='premium'?1:0;
    if(p)x.o={src:p.src||'',camp:p.camp||'',ad:p.ad||'',pag:p.pag||''};
    var b=new Blob([JSON.stringify(x)],{type:'application/json'});if(!(navigator.sendBeacon&&navigator.sendBeacon('/api/uso.php',b)))fetch('/api/uso.php',{method:'POST',body:b,keepalive:true})}catch(e){}}
  /* una apertura = entrar a la app; si entra por push/mail/WhatsApp/anuncio cuenta siempre, si no una vez cada 30 min */
  function abrir(ab){funcion('vista_'+vista());var t=Date.now(),u=+LS('usoT')||0;LS('usoT',String(t));if((ab==='directo'||ab==='app')&&t-u<1800000)return;uso({k:'abrir',ab:ab,v:vista()})}
  /* una función usada = una vez por día por dispositivo */
  function funcion(f){var dia=new Date().toISOString().slice(0,10),k='usoF-'+f;if(!/^[a-z0-9_]{2,24}$/.test(f)||f==='visita'||LS(k)===dia)return;LS(k,dia);uso({k:'f',f:f})}
  window.usoFuncion=funcion;
  var _m=window.medir;window.medir=function(paso){if(paso)funcion(String(paso).replace(/_[ab]$/,''));return _m.apply(this,arguments)};
  /* funciones que se ven en los pedidos al servidor (Nimbus, WhatsApp, reportes, informes, push) */
  if(window.fetch){var _f=window.fetch;window.fetch=function(u,o){try{var s=typeof u==='string'?u:(u&&u.url)||'',post=o&&o.method&&String(o.method).toUpperCase()==='POST',f=null;
    if(/\/api\/asistente\.php/.test(s)&&post)f='nimbus';else if(/\/api\/whatsapp\.php/.test(s)&&post)f='whatsapp';else if(/\/api\/reportes\.php/.test(s)&&post)f='reporte';
    else if(/\/api\/historial\.php\?informe/.test(s))f='informe';else if(/\/api\/historial\.php\?temporada/.test(s))f='temporada';else if(/\/api\/push\.php$/.test(s)&&post)f='push_alta';
    if(f)funcion(f)}catch(e){}return _f.apply(this,arguments)}}
  /* qué vista usa (14/12): la mini (vista en vivo, en un marco: html.vvOn) o la clásica. Una vez por día cada una, y cada vez que cambia. */
  function vista(){return document.documentElement.classList.contains('vvOn')?'mini':'clasica'}
  try{new MutationObserver(function(){funcion('vista_'+vista())}).observe(document.documentElement,{attributes:true,attributeFilter:['class']})}catch(e){}
  document.addEventListener('visibilitychange',function(){if(!document.hidden)abrir('directo')});
  function iniciar(){conf();window.medir('visita');
    setTimeout(function(){abrir(fuente())},1500)}   /* 1,5 s: da tiempo a que la app marque Premium y la cuenta */
  if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',iniciar);else iniciar();
})();
