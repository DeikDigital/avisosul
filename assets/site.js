/* abrir siempre arriba (el navegador recuerda la posición anterior), salvo enlaces a una sección */
try{if('scrollRestoration' in history)history.scrollRestoration='manual';if(!location.hash){window.scrollTo(0,0);window.addEventListener('load',function(){if(!location.hash&&window.scrollY<400)window.scrollTo(0,0)})}}catch(e){}
/* Dentro de la app de Google Play (TWA) no se pueden mostrar precios ni llevar a pagar afuera: se ocultan planes, precios y enlaces de compra. */
(function(){try{var t=(document.referrer||'').indexOf('android-app://com.avisosul.app')===0||/[?&]src=twa(&|$)/.test(location.search);if(t)sessionStorage.setItem('avisosul-twa','1');
  if(sessionStorage.getItem('avisosul-twa')!=='1')return;
  if(/^\/planos(\/|$)/.test(location.pathname)){location.replace('/app/');return}
  document.documentElement.setAttribute('data-twa','');
  var st=document.createElement('style');st.textContent='html[data-twa] a[href^="/planos"],html[data-twa] a[href*="hotmart.com"],html[data-twa] a[href*="mercadopago"],html[data-twa] .planes,html[data-twa] .preco,html[data-twa] section:has(.planes),html[data-twa] [data-venta]{display:none!important}';document.head.appendChild(st)}catch(e){}})();
/* Aviso Sul — pagina principal y paginas de servicio.
   Idioma: el texto en portugues esta en el HTML; el espanol va en data-es. Se comparte la eleccion con la app.
   En vivo: lee los mismos datos que la app (/vivo/, con respaldo en GitHub). */
(function(){
  var root=document.documentElement;
  function LS(k,v){try{if(v===undefined)return localStorage.getItem('avisosul-'+k);localStorage.setItem('avisosul-'+k,v)}catch(e){return null}}
  function esc(t){return String(t).replace(/[&<>"]/g,function(m){return{'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[m]})}
  function safe(f){try{f()}catch(e){if(window.console)console.warn(e)}}

  /* ---- idioma ---- */
  var q=/[?&]lang=(es|pt)\b/.exec(location.search);if(q){LS('lang',q[1]);LS('langM','1')}
  function langAuto(){var ls=(navigator.languages||[navigator.language||'']).map(function(x){return String(x).toLowerCase()});
    for(var i=0;i<ls.length;i++){if(ls[i].indexOf('pt')===0)return 'pt';if(ls[i].indexOf('es')===0)return 'es'}
    var tz='';try{tz=Intl.DateTimeFormat().resolvedOptions().timeZone||''}catch(e){}return /Argentina|Montevideo|Asuncion|Santiago|Lima|Bogota|La_Paz/.test(tz)?'es':'pt'}
  var lang=LS('lang')==='es'||LS('lang')==='pt'?LS('lang'):langAuto();
  function T(pt,es){return lang==='es'?es:pt}
  function aplicarIdioma(){
    root.lang=lang==='es'?'es':'pt-BR';
    var AR=root.getAttribute('data-pais')==='ar';   /* Argentina: textos propios (SMN, Córdoba) en data-ar */
    document.querySelectorAll('[data-es]').forEach(function(e){if(e.dataset.pt===undefined)e.dataset.pt=e.innerHTML;e.innerHTML=lang==='es'?(AR&&e.dataset.ar!==undefined?e.dataset.ar:e.dataset.es):e.dataset.pt});
    document.querySelectorAll('[data-es-aria]').forEach(function(e){if(e.dataset.ptAria===undefined)e.dataset.ptAria=e.getAttribute('aria-label')||'';e.setAttribute('aria-label',lang==='es'?e.dataset.esAria:e.dataset.ptAria)});
    document.querySelectorAll('.idi button').forEach(function(b){b.setAttribute('aria-pressed',b.dataset.l===lang?'true':'false')});
    if(document.body.dataset.titEs){if(!document.body.dataset.titPt)document.body.dataset.titPt=document.title;document.title=lang==='es'?(AR&&document.body.dataset.titAr?document.body.dataset.titAr:document.body.dataset.titEs):document.body.dataset.titPt}
    safe(pintarVivo);safe(videosIdioma);safe(marcaPais);
  }
  function marcaPais(){if(root.getAttribute('data-pais')!=='ar')return;var w=document.createTreeWalker(document.body,NodeFilter.SHOW_TEXT,null),n;while(n=w.nextNode()){if(n.nodeValue.indexOf('Aviso Sul')>-1&&!/^(SCRIPT|STYLE)$/.test(n.parentNode.nodeName))n.nodeValue=n.nodeValue.replace(/Aviso Sul/g,'Alerta Sur')}}
  function videosIdioma(){document.querySelectorAll('video.pv').forEach(function(v){var src=root.getAttribute('data-pais')==='ar'&&v.dataset.srcAr?v.dataset.srcAr:v.dataset['src'+(lang==='es'?'Es':'Pt')];if(!src||v.dataset.cur===src)return;v.dataset.cur=src;v.src=src;v.muted=true;var pr=v.play();if(pr&&pr.catch)pr.catch(function(){})})}
  document.querySelectorAll('.idi button').forEach(function(b){b.addEventListener('click',function(){lang=b.dataset.l;LS('lang',lang);LS('langM','1');aplicarIdioma()})});

  /* ---- datos en vivo ---- */
  var WEB=location.protocol==='http:'||location.protocol==='https:',LOCAL=location.hostname==='localhost';
  function getJ(rel){var a=LOCAL?['/'+rel]:['/vivo/'+rel,'https://raw.githubusercontent.com/DeikDigital/avisosul/main/'+rel];
    function go(i){return fetch(a[i]+'?'+Date.now(),{cache:'no-store'}).then(function(r){if(!r.ok)throw r.status;return r.json()}).catch(function(e){if(i+1<a.length)return go(i+1);throw e})}
    return go(0)}
  function hhmm(iso){var d=new Date(iso);return isNaN(d)?'':('0'+d.getHours()).slice(-2)+':'+('0'+d.getMinutes()).slice(-2)}
  var CIDS=[['foz','Foz do Iguaçu',-25.5478,-54.5882],['chapeco','Chapecó',-27.1004,-52.6152],['florianopolis','Florianópolis',-27.5954,-48.548],['curitiba','Curitiba',-25.4284,-49.2733],['portoalegre','Porto Alegre',-30.0346,-51.2177]];
  var ORD={amarillo:1,naranja:2,rojo:3},COL={amarillo:'#f5d000',naranja:'#ff8a1f',rojo:'#ff3b30'};
  var NIV={amarillo:['Amarelo','Amarillo'],naranja:['Laranja','Naranja'],rojo:['Vermelho','Rojo']};
  var ZONAS=null,EST={};
  function pintarVivo(){
    var n=document.getElementById('vN');if(!n)return;
    if(!ZONAS){return}
    var av=ZONAS.avisos||[],c={amarillo:0,naranja:0,rojo:0};av.forEach(function(a){if(c[a.nivel]!==undefined)c[a.nivel]++});
    n.textContent=av.length;
    document.getElementById('vTxt').textContent=av.length===1?T('aviso oficial do INMET em vigor no Sul agora','aviso oficial del INMET vigente en el Sur ahora'):T('avisos oficiais do INMET em vigor no Sul agora','avisos oficiales del INMET vigentes en el Sur ahora');
    document.getElementById('vNiv').innerHTML=['rojo','naranja','amarillo'].map(function(k){return '<span><i style="background:'+COL[k]+'"></i>'+c[k]+' '+NIV[k][lang==='es'?1:0].toLowerCase()+'</span>'}).join('');
    var box=document.getElementById('vCid');box.innerHTML='';
    CIDS.forEach(function(x){var e=EST[x[0]],a=e&&e.avisos&&e.avisos.length?e.avisos.slice().sort(function(p,q){return(ORD[q.nivel]||0)-(ORD[p.nivel]||0)})[0]:null;
      var el=document.createElement('a');el.className='cid '+(a?a.nivel:'');el.href='/'+x[0]+'/';
      el.innerHTML='<i></i><b>'+esc(x[1])+'</b><span>'+(e?(a?esc(T(a.titulo_pt,a.titulo_es).replace(/ — .*/,''))+' · '+NIV[a.nivel][lang==='es'?1:0]:T('Sem aviso','Sin aviso')):'…')+'</span>';box.appendChild(el)});
    var u=document.getElementById('vAt');if(u&&ZONAS.actualizado)u.textContent=T('Atualizado às ','Actualizado a las ')+hhmm(ZONAS.actualizado)+T(' · Fonte: INMET',' · Fuente: INMET');
    var m=document.getElementById('mNota');if(m)m.textContent=av.length?T('Toque numa área para ver o aviso oficial.','Tocá una zona para ver el aviso oficial.'):T('Nenhum aviso oficial em vigor no Sul agora.','Ningún aviso oficial vigente en el Sur ahora.');
    safe(mapaZonas);
  }
  function cargar(){
    if(!WEB||!document.getElementById('vN'))return;
    getJ('datos/zonas.json').then(function(j){ZONAS=j;pintarVivo()}).catch(function(){var t=document.getElementById('vTxt');if(t)t.textContent=T('Não foi possível carregar os avisos agora.','No se pudieron cargar los avisos ahora.')});
    CIDS.forEach(function(x){getJ('datos/'+x[0]+'.json').then(function(j){EST[x[0]]=j;pintarVivo()}).catch(function(){})});
  }

  /* ---- mapa en vivo (Leaflet servido desde el propio sitio) ---- */
  var MAPA=null;
  function mapaZonas(){if(!MAPA||!ZONAS||!window.L)return;if(MAPA.capa)MAPA.m.removeLayer(MAPA.capa);var g=L.featureGroup();
    (ZONAS.avisos||[]).slice().sort(function(a,b){return(ORD[a.nivel]||0)-(ORD[b.nivel]||0)}).forEach(function(a){var c=COL[a.nivel]||COL.amarillo;
      (a.poligonos||[]).forEach(function(p){L.polygon(p,{color:c,weight:2,fillColor:c,fillOpacity:.22}).bindPopup('<b>'+esc(T(a.titulo_pt,a.titulo_es))+'</b><br>'+T('Até as ','Hasta las ')+hhmm(a.hasta)+(a.descripcion?'<br><small>'+esc(a.descripcion.slice(0,180))+(a.descripcion.length>180?'…':'')+'</small>':'')+'<br><a href="'+esc(a.url)+'" target="_blank" rel="noopener">'+T('Ver no INMET','Ver en INMET')+'</a>').addTo(g)})});
    g.addTo(MAPA.m);MAPA.capa=g}
  function mapaIniciar(){if(MAPA||!WEB)return;MAPA={};
    var c=document.createElement('link');c.rel='stylesheet';c.href='/lib/leaflet/leaflet.css';document.head.appendChild(c);
    var s=document.createElement('script');s.src='/lib/leaflet/leaflet.js';s.onload=function(){safe(function(){
      MAPA.m=L.map('mapa',{scrollWheelZoom:false}).setView([-27.3,-51.6],6);
      L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png',{maxZoom:10,attribution:'&copy; <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener">OpenStreetMap</a>'}).addTo(MAPA.m);
      /* lluvia estimada por el satélite GOES-19 (agente_lluvia.py), en lugar de RainViewer (12/12/2026: su API gratis es solo para uso personal) */
      var RAMA='https://raw.githubusercontent.com/DeikDigital/avisosul/rayos/';
      fetch(RAMA+'lluvia.json?t='+Date.now(),{cache:'no-store'}).then(function(r){return r.ok?r.json():null}).then(function(j){if(!j||!j.b||Date.now()/1000-j.t>3*3600)return;
        L.imageOverlay(RAMA+'lluvia.png?t='+j.t,j.b,{opacity:.65,interactive:false,attribution:'Lluvia: NOAA GOES-19'}).addTo(MAPA.m)}).catch(function(){});
      CIDS.forEach(function(x){L.circleMarker([x[2],x[3]],{radius:6,color:'#fff',weight:2,fillColor:'#f5b301',fillOpacity:1}).bindTooltip(x[1]).addTo(MAPA.m)});
      mapaZonas()})};document.head.appendChild(s)}
  safe(function(){var m=document.getElementById('mapa');if(!m)return;
    if(!('IntersectionObserver' in window)){mapaIniciar();return}
    var io=new IntersectionObserver(function(e){if(e[0].isIntersecting){io.disconnect();mapaIniciar()}},{rootMargin:'300px'});io.observe(m)});

  /* idioma segun el pais de la conexion, si nunca se eligio a mano */
  if(WEB&&!LS('langM'))fetch('https://get.geojs.io/v1/ip/geo.json').then(function(r){return r.json()}).then(function(j){var p=String(j.country_code||'').toUpperCase(),l2=p==='BR'?'pt':(p==='AR'||p==='UY'||p==='PY'||p==='BO')?'es':null;
    if(l2&&l2!==lang){lang=l2;LS('lang',lang);aplicarIdioma()}}).catch(function(){});
  /* con qué cuenta paga: Brasil (Hotmart, R$) o Argentina (Mercado Pago, $). Turistas y doble nacionalidad eligen. */
  var pq=/[?&]pago=(ar|br)\b/.exec(location.search);if(pq){LS('pagoPais',pq[1]);LS('pagoM','1')}
  var PAGOP=LS('pagoPais')==='ar'||LS('pagoPais')==='br'?LS('pagoPais'):(function(){var tz='';try{tz=Intl.DateTimeFormat().resolvedOptions().timeZone||''}catch(e){}return /^America\/(Argentina\/|Buenos_Aires|Cordoba|Mendoza|Catamarca|Jujuy|Rosario)/.test(tz)?'ar':'br'})();
  root.setAttribute('data-pago',PAGOP);
  (function(){var tz='';try{tz=Intl.DateTimeFormat().resolvedOptions().timeZone||''}catch(e){}root.setAttribute('data-pais',/^America\/(Argentina\/|Buenos_Aires|Cordoba|Mendoza|Catamarca|Jujuy|Rosario)/.test(tz)?'ar':'br')})();
  var ARS={mensal:['$ 9.980','$ 4.990',' /mês',' /mes','Pagamento único por 1 mês. Não renova sozinho.','Pago único por 1 mes. No se renueva solo.'],
    temporada:['$ 29.980','$ 14.990','','',null,null],
    anual:['$ 59.980','$ 29.990',' /ano',' /año','Sai por $ 2.499 por mês. Pagamento único, não renova sozinho.','Sale $ 2.499 por mes. Pago único, no se renueva solo.']};
  var TXT={br:['Pagamento seguro pela <b>Hotmart</b> com <b>Pix, cartão ou boleto</b>. Você tem <b>7 dias de garantia</b>: se não servir, devolvemos o dinheiro. Para ativar o Premium, pague com o mesmo e-mail da sua conta no app.','Pago seguro por <b>Hotmart</b> con <b>Pix, tarjeta o boleto</b>. Tenés <b>7 días de garantía</b>: si no te sirve, te devolvemos el dinero. Para activar Premium, pagá con el mismo email de tu cuenta en la app.'],
    ar:['Pagamento seguro pelo <b>Mercado Pago</b>, em pesos: <b>dinheiro em conta, débito ou cartão</b>. Cada plano é um pagamento único pelo período. Para ativar o Premium, entre no app com a sua conta antes de pagar.','Pago seguro con <b>Mercado Pago</b>, en pesos: <b>dinero en cuenta, débito o tarjeta</b>. Cada plan es un pago único por el período: no se renueva solo. Para activar Premium, entrá a la app con tu cuenta antes de pagar.']};
  var PLANES=[];document.querySelectorAll('.plan').forEach(function(pl){var b=pl.querySelector('[data-plano]'),pr=pl.querySelector('.preco'),q=pl.querySelector('.q');if(!b||!pr)return;
    PLANES.push({k:b.dataset.plano,pr:pr,q:q,prBr:pr.innerHTML,qPt:q?q.innerHTML:'',qEs:q?q.getAttribute('data-es'):''})});
  /* precios desde el motor del servidor (/api/precios.php): campaña de temporada o relámpago si hay temporal en la ciudad */
  var PREC=null,CORTO={lanzamiento:['Lançamento','Lanzamiento'],verano:['Verão','Verano'],nino:['El Niño','El Niño'],nino_br:['El Niño','El Niño'],relampago:['⚡ Relâmpago','⚡ Relámpago']};
  function promoFin(){if(!PREC||!PREC.ok)return;var P=PREC[PAGOP],pp=PREC.por_pais&&PREC.por_pais[PAGOP],c=pp?pp.campana:PREC.campana,rl=pp?pp.relampago:PREC.relampago,lb=c?(CORTO[c.id]||[c.pt,c.es]):null;
    PLANES.forEach(function(x){var v=P&&P[x.k];if(!v)return;var sm=x.k==='mensal'?['/mês','/mes']:x.k==='anual'?['/ano','/año']:null,
      pt=(v.desc&&lb?'<s class="preg">'+v.fmax+'</s><span class="p50" data-es="-'+v.desc+'% '+lb[1]+'">-'+v.desc+'% '+lb[0]+'</span><br>':'')+v.fprecio+(sm?'<small data-es=" '+sm[1]+'"> '+sm[0]+'</small>':'');x.pr.innerHTML=pt;
      if(x.q&&x.k==='anual'){var qp=PAGOP==='ar'?'Sai por '+v.fmes+' por mês. Pagamento único, não renova sozinho.':'Sai por '+v.fmes+' por mês.',qe=PAGOP==='ar'?'Sale '+v.fmes+' por mes. Pago único, no se renueva solo.':'Sale '+v.fmes+' por mes.';x.q.innerHTML=qp;x.q.dataset.pt=qp;x.q.setAttribute('data-es',qe)}});
    document.querySelectorAll('.promo-t').forEach(function(e){var d=P&&P.anual?P.anual.desc:(P&&P.mensal?P.mensal.desc:0);if(!c||!d){e.hidden=true;return}e.hidden=false;
      var f=c.hasta?c.hasta.split('-').reverse().join('/'):'',ic=rl?'⚡ ':'🔥 ',pt=ic+'<b>'+c.pt+': '+d+'% de desconto'+(f?' até '+f:'')+'.</b>',es=ic+'<b>'+c.es+': '+d+' % de descuento'+(f?' hasta el '+f:'')+'.</b>';
      e.innerHTML=pt;e.dataset.pt=pt;e.setAttribute('data-es',es)})}
  if(/^\/planos/.test(location.pathname))setTimeout(function(){window.medir&&window.medir('premium_ver','ViewContent',{content_name:'Premium'})},1500);
  if(document.querySelector('.plan .preco'))fetch('/api/precios.php?c='+encodeURIComponent(LS('c')||'')).then(function(r){return r.json()}).then(function(j){PREC=j;pintarPago()}).catch(function(){});
  function pintarPago(){root.setAttribute('data-pago',PAGOP);
    document.querySelectorAll('.pagopais [data-pp]').forEach(function(b){b.setAttribute('aria-checked',b.dataset.pp===PAGOP?'true':'false')});
    PLANES.forEach(function(x){var a=ARS[x.k];if(!a)return;
      x.pr.innerHTML=PAGOP==='ar'?'<s class="preg">'+a[0]+'</s><span class="p50" data-es="-50% Lanzamiento">-50% Lançamento</span><br>'+a[1]+(a[2]?'<small data-es="'+a[3]+'">'+a[2]+'</small>':''):x.prBr;
      if(x.q){var pt=PAGOP==='ar'&&a[4]?a[4]:x.qPt,es=PAGOP==='ar'&&a[5]?a[5]:x.qEs;x.q.innerHTML=pt;x.q.dataset.pt=pt;x.q.setAttribute('data-es',es)}});
    document.querySelectorAll('.plan .preco').forEach(function(p){if(/^(R\$ |\$ )0$/.test(p.textContent.trim()))p.textContent=PAGOP==='ar'?'$ 0':'R$ 0'});
    document.querySelectorAll('.pagos:not(.promo-t)').forEach(function(p){var t=TXT[PAGOP];p.innerHTML=t[0];p.dataset.pt=t[0];p.setAttribute('data-es',t[1])});
    promoFin();aplicarIdioma()}
  safe(function(){var pls=document.querySelector('.planes');if(!pls||!PLANES.length)return;var d=document.createElement('div');d.className='pagopais';
    d.innerHTML='<span data-es="¿Con qué cuenta pagás?">Com qual conta você paga?</span><div role="radiogroup" aria-label="País de pago"><button type="button" role="radio" data-pp="br">🇧🇷 Brasil · R$</button><button type="button" role="radio" data-pp="ar">🇦🇷 Argentina · $</button></div><small data-es="Elegí según tu cuenta o tarjeta, no según dónde estés.">Escolha pela sua conta ou cartão, não por onde você está.</small>';
    pls.parentNode.insertBefore(d,pls);
    d.querySelectorAll('[data-pp]').forEach(function(b){b.addEventListener('click',function(){PAGOP=b.dataset.pp;LS('pagoPais',PAGOP);LS('pagoM','1');pintarPago()})});
    pintarPago();
    if(WEB&&!LS('pagoM'))fetch('https://get.geojs.io/v1/ip/geo.json').then(function(r){return r.json()}).then(function(j){var c=String(j.country_code||'').toUpperCase(),pp=c==='AR'?'ar':c==='BR'?'br':null;if(pp&&pp!==root.getAttribute('data-pais')){root.setAttribute('data-pais',pp);safe(aplicarIdioma)}if(pp&&pp!==PAGOP&&!LS('pagoM')){PAGOP=pp;pintarPago()}}).catch(function(){})});
  if(!PLANES.length)promoFin();
  /* "Quero": cuenta el interes por cada plan y abre la app con el plan y la cuenta de pago elegidos */
  document.querySelectorAll('[data-plano]').forEach(function(b){b.addEventListener('click',function(){
    fetch('/api/interesse.php',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({plano:b.dataset.plano,pais:PAGOP})}).catch(function(){});
    b.disabled=true;setTimeout(function(){location.href='/app/?plan='+encodeURIComponent(b.dataset.plano)+'&pago='+PAGOP+'#premium'},150)})});
  aplicarIdioma();cargar();setInterval(cargar,10*60000);
  /* barra fija del celular: aparece recién cuando los botones del inicio ya no se ven */
  safe(function(){var b=document.querySelector('.barra'),h=document.querySelector('.hero .btns');if(!b||!h||!window.IntersectionObserver)return;
    new IntersectionObserver(function(e){b.classList.toggle('on',!e[0].isIntersecting&&e[0].boundingClientRect.top<0)}).observe(h)});
})();
