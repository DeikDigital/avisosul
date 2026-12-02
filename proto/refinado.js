/* Aviso Sul · íconos dibujados en lugar de emojis + marca de Premium bloqueado (prototipo) */
(function(){
var C='<path d="M7 17.5h9.8a3.7 3.7 0 0 0 .5-7.37A5.6 5.6 0 0 0 6.4 11.2 3.2 3.2 0 0 0 7 17.5z"/>';
var CS='<path d="M8 18.5h9a3.5 3.5 0 0 0 .4-6.98A5.3 5.3 0 0 0 7.5 12.6 3 3 0 0 0 8 18.5z"/>';
var SOL='<g class="sol"><circle cx="8" cy="8" r="3"/><path d="M8 2.5v1.2M8 12.3v1.2M2.5 8h1.2M12.3 8h1.2M4.1 4.1l.9.9M11 11l.9.9M11 5l.9-.9M4.1 11.9l.9-.9"/></g>';
var I={
 sol:'<g class="sol"><circle cx="12" cy="12" r="4.2"/><path d="M12 3v2M12 19v2M3 12h2M19 12h2M5.6 5.6l1.4 1.4M17 17l1.4 1.4M17 7l1.4-1.4M5.6 18.4L7 17"/></g>',
 solnube:SOL+CS, nube:C,
 niebla:'<path d="M4 9h16M6 13h13M4 17h14"/>',
 llovizna:CS+'<g class="agua"><path d="M9 20.5v.8M13 20.5v.8M17 20.5v.8"/></g>'+SOL.replace('class="sol"','class="sol" opacity=".9"'),
 lluvia:C+'<g class="agua"><path d="M9 19.5l-1 2.5M13 19.5l-1 2.5M17 19.5l-1 2.5"/></g>',
 tormenta:C+'<path class="rayo" d="M12.6 15.5h2.6l-2 3.2h2l-4.3 4.8 1.3-3.6H10z"/>',
 nieve:C+'<path d="M9 20.5h.01M13 21.5h.01M17 20.5h.01" stroke-width="2.6"/>',
 granizo:C+'<circle class="hielo" cx="9" cy="20.6" r="1.3"/><circle class="hielo" cx="13" cy="21.8" r="1.3"/><circle class="hielo" cx="17" cy="20.6" r="1.3"/>',
 luna:'<path class="luna" d="M19 14.5A7.5 7.5 0 1 1 9.5 5a6 6 0 0 0 9.5 9.5z"/>',
 viento:'<path d="M3 9h11a2.5 2.5 0 1 0-2.5-2.5M3 13h15a2.5 2.5 0 1 1-2.5 2.5M3 17h8"/>',
 auto:'<path d="M5 16.5V13l1.7-4.2A2 2 0 0 1 8.6 7.5h6.8a2 2 0 0 1 1.9 1.3L19 13v3.5M5 13h14M7 16.5v1.5M17 16.5v1.5"/><circle cx="8" cy="14.7" r=".6"/><circle cx="16" cy="14.7" r=".6"/>'};
var M={'☀️':'sol','☀':'sol','🌤️':'solnube','🌤':'solnube','⛅':'solnube','🌥️':'solnube','☁️':'nube','☁':'nube','🌫️':'niebla','🌫':'niebla','🌦️':'llovizna','🌦':'llovizna','🌧️':'lluvia','🌧':'lluvia','⛈️':'tormenta','⛈':'tormenta','🌩️':'tormenta','🌨️':'nieve','❄️':'nieve','🧊':'granizo','🌙':'luna','💨':'viento','🚗':'auto'};
function svg(k){return '<svg class="rfi" viewBox="0 0 24 24" aria-hidden="true">'+I[k]+'</svg>'}
function cambiar(el){var t=(el.textContent||'').trim();if(!t||el.querySelector('svg'))return;var k=M[t];if(k){el.setAttribute('data-em',t);el.innerHTML=svg(k)}}
function pasar(){document.querySelectorAll('#wxIco,#wxIco2,.hr i,#bCar>span[aria-hidden]').forEach(cambiar)}
pasar();new MutationObserver(pasar).observe(document.body,{subtree:true,childList:true,characterData:true});
function prem(){var p=false;try{p=typeof esPremium==='function'?esPremium():localStorage.getItem('avisosul-plan')==='premium'}catch(e){}document.documentElement.classList.toggle('rf-sinprem',!p)}
prem();setInterval(prem,3000);
/* pronóstico de 7 días: MET Norway (CC BY 4.0), agrupado por día local */
(function(){var slug=(location.pathname.split('/')[1]||'').replace(/[^a-z]/g,'');if(!slug)return;
 var SYM=function(s){s=s||'';if(/thunder/.test(s))return'tormenta';if(/sleet|snow/.test(s))return'nieve';if(/heavyrain/.test(s)||/^rain/.test(s)||/rainshowers/.test(s))return/light/.test(s)?'llovizna':'lluvia';if(/lightrain/.test(s))return'llovizna';if(/fog/.test(s))return'niebla';if(/cloudy/.test(s)&&!/partly/.test(s))return'nube';if(/partly|fair/.test(s))return'solnube';if(/clearsky/.test(s))return'sol';return'nube'};
 fetch('/ciudades.json').then(function(r){return r.json()}).then(function(L){var c=L.filter(function(x){return x.slug===slug})[0];if(!c)return;
  return fetch('https://api.met.no/weatherapi/locationforecast/2.0/compact?lat='+c.lat.toFixed(3)+'&lon='+c.lon.toFixed(3)).then(function(r){return r.json()})}).then(function(j){if(!j)return;
  var D={},o=[];(j.properties.timeseries||[]).forEach(function(t){var d=new Date(new Date(t.time).getTime()-3*3600e3),k=d.toISOString().slice(0,10),h=d.getUTCHours(),a=t.data.instant.details.air_temperature;
   if(!D[k]){D[k]={mx:-99,mn:99,s:null,sh:99,p:0,d:d};o.push(k)}var x=D[k];x.mx=Math.max(x.mx,a);x.mn=Math.min(x.mn,a);
   var n=t.data.next_6_hours||t.data.next_1_hours;if(n){var dist=Math.abs(h-13);if(n.summary&&dist<x.sh){x.sh=dist;x.s=n.summary.symbol_code}if(t.data.next_6_hours&&t.data.next_6_hours.details)x.p+=t.data.next_6_hours.details.precipitation_amount||0}});
  var es=document.documentElement.getAttribute('data-lang')==='es',dn=es?['dom','lun','mar','mié','jue','vie','sáb']:['dom','seg','ter','qua','qui','sex','sáb'];
  var html='<h3>'+(es?'Próximos 7 días':'Próximos 7 dias')+'</h3><ol>'+o.slice(0,7).map(function(k,i){var x=D[k];return'<li>'+(i?dn[x.d.getUTCDay()]:(es?'hoy':'hoje'))+'<i>'+svg(SYM(x.s))+'</i><b>'+Math.round(x.mx)+'°</b>'+Math.round(x.mn)+'°</li>'}).join('')+'</ol>';
  var hr=document.getElementById('hrs');if(!hr)return;var e=document.createElement('div');e.className='rf7';e.innerHTML=html;hr.parentNode.insertBefore(e,hr.nextSibling)}).catch(function(){})})();

})();
