/* Aviso Sul / Alerta Sur · widget flotante para PC (Chrome y Edge en Windows y Mac).
   Usa Document Picture-in-Picture: una ventanita siempre arriba que la persona mueve y achica donde quiera.
   Lee lo que ya muestra la app (ciudad, riesgo, ahora, próxima hora, avisos) y se actualiza sola. */
(function(){
  if(!('documentPictureInPicture' in window))return;
  var fino=window.matchMedia&&matchMedia('(pointer:fine)').matches;if(!fino)return;
  var root=document.documentElement,pip=null,obs=null,tick=null,modo='siempre',chico=null;try{modo=localStorage.getItem('avisosul-widget')||'siempre'}catch(e){}
  var es=function(){return root.getAttribute('data-lang')==='es'};
  var tx=function(id){var e=document.getElementById(id);return e?(e.textContent||'').trim():''};
  var COL={0:'#6fe3c1',1:'#ffd23c',2:'#ff8a3c',3:'#ff4b3c'};
  var CSS='*{box-sizing:border-box}html,body{margin:0;height:100%}body{font:400 13px/1.3 "Segoe UI",system-ui,-apple-system,Roboto,sans-serif;color:#e9f1f8;background:#081221;cursor:pointer;user-select:none;overflow:hidden}'+
    /* fondo vivo: manchas de luz que se mueven lento, del color del riesgo; lluvia fina si hay riesgo */
    '.fx{position:fixed;inset:-30%;z-index:0;pointer-events:none}.fx i{position:absolute;border-radius:50%;filter:blur(8px);opacity:.55;will-change:transform}'+
    '.fx i:nth-child(1){width:55%;height:60%;left:5%;top:10%;background:radial-gradient(circle,var(--c,#6fe3c1),transparent 70%);animation:m1 19s ease-in-out infinite alternate}'+
    '.fx i:nth-child(2){width:60%;height:65%;right:0;top:30%;background:radial-gradient(circle,#2f6fd6,transparent 70%);animation:m2 23s ease-in-out infinite alternate}'+
    '.fx i:nth-child(3){width:40%;height:45%;left:35%;bottom:5%;background:radial-gradient(circle,#8fd0ff,transparent 70%);opacity:.35;animation:m3 29s ease-in-out infinite alternate}'+
    '@keyframes m1{to{transform:translate(28%,18%) scale(1.15)}}@keyframes m2{to{transform:translate(-30%,-14%) scale(.9)}}@keyframes m3{to{transform:translate(-22%,-26%) scale(1.25)}}'+
    '.ll{position:fixed;inset:0;z-index:0;pointer-events:none;opacity:0;background:repeating-linear-gradient(105deg,transparent 0 9px,rgba(190,220,255,.16) 9px 10px);background-size:200% 200%;animation:ll .9s linear infinite}.r .ll{opacity:1}'+
    '@keyframes ll{to{background-position:-40px 120px}}'+
    /* vidrio líquido: refracción con ondas suaves, brillo que se desliza y borde de luz */
    '.w{position:relative;z-index:1;height:calc(100% - 12px);margin:6px;display:flex;flex-direction:column;padding:10px 12px;border-radius:14px;overflow:hidden;'+
      'background:linear-gradient(135deg,rgba(255,255,255,.08),rgba(255,255,255,.02) 45%,rgba(255,255,255,.04)),rgba(8,18,33,.18);'+
      'backdrop-filter:url(#liq) blur(5px) saturate(155%) brightness(1.05);-webkit-backdrop-filter:blur(5px) saturate(155%);'+
      'box-shadow:inset 0 1px 0 rgba(255,255,255,.55),inset 0 -1px 0 rgba(255,255,255,.12),inset 1px 0 0 rgba(255,255,255,.18),inset 0 0 0 1px color-mix(in srgb,var(--c,#6fe3c1) 35%,transparent),inset 0 0 26px color-mix(in srgb,var(--c,#6fe3c1) 18%,transparent),0 8px 22px rgba(0,0,0,.45)}'+
    '.w::before{content:"";position:absolute;inset:0;border-radius:inherit;pointer-events:none;background:radial-gradient(110% 70% at 12% -10%,rgba(255,255,255,.22),transparent 50%)}'+
    '.w::after{content:"";position:absolute;top:-60%;bottom:-60%;width:38%;left:-60%;pointer-events:none;background:linear-gradient(100deg,transparent,rgba(255,255,255,.10) 45%,rgba(255,255,255,.18) 50%,rgba(255,255,255,.10) 55%,transparent);transform:rotate(12deg);animation:sh 9s ease-in-out infinite}'+
    '@keyframes sh{0%,55%{left:-60%}100%{left:140%}}'+
    '.w>*{position:relative;z-index:1;text-shadow:0 1px 2px rgba(0,0,0,.75),0 2px 10px rgba(0,0,0,.55)}.nx i svg{filter:drop-shadow(0 1px 2px rgba(0,0,0,.8)) drop-shadow(0 2px 6px rgba(0,0,0,.5))}'+
    '@media (prefers-reduced-motion:reduce){.fx i,.ll,.w::after{animation:none}}'+
    '.top{display:flex;align-items:baseline;gap:8px}.top b{font-size:14px;font-weight:700;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}.top span{margin-left:auto;color:#9fb2c8;font-size:12px;font-variant-numeric:tabular-nums}'+
    '.ry{margin-top:6px;font-size:15px;font-weight:700;color:var(--c,#6fe3c1)}.ry small{display:block;font-size:11px;font-weight:400;color:#9fb2c8}'+
    '.nx{display:flex;gap:14px;margin-top:8px}.nx div{display:flex;align-items:center;gap:6px}.nx i{width:22px;height:22px;display:inline-block}.nx i svg{width:100%;height:100%;fill:none;stroke:#dfe8f3;stroke-width:1.6;stroke-linecap:round;stroke-linejoin:round}.nx i .sol{stroke:#ffc34d}.nx i .agua{stroke:#8fc3ff}.nx i .rayo{fill:#ffc34d;stroke:none}.nx i .hielo{fill:#e9f4ff;stroke:none}'+
    '.nx b{font-size:20px;font-weight:700}.nx small{display:block;color:#9fb2c8;font-size:11px}'+
    '.w.calma{flex-direction:row;align-items:center;gap:10px;padding:6px 10px}.w.calma::after{animation-duration:16s}.w.calma .ry{margin:0;font-size:13px}.w.calma .ry small{display:none}'+
    '.md{position:absolute;right:8px;bottom:6px;font-size:10.5px;color:#7f93ab;cursor:pointer;border-bottom:1px dotted #7f93ab}.md:hover{color:#e9f1f8}'+
    '.av{margin-top:auto;padding-right:92px;padding-top:6px;font-size:12px;color:#c4d2e2;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}.av.on{color:var(--c)}';
  function datos(){var sel=document.getElementById('selCity'),ciu=sel&&sel.selectedIndex>=0?sel.options[sel.selectedIndex].text:'';
    var ry=document.getElementById('ryBig'),n=ry&&!ry.hidden?(+((/\bn(\d)\b/.exec(ry.className)||[])[1])||0):0;
    var ryT=ry&&!ry.hidden?((ry.querySelector('b')||{}).textContent||''):'';
    var li=document.getElementById('nowList'),av=li?[].filter.call(li.children,function(x){return (x.textContent||'').trim()}):[];
    var ico=function(id){var e=document.getElementById(id);return e?e.innerHTML:''};
    return {ciu:ciu,n:n,ry:ryT,t1:tx('wxTemp'),d1:tx('wxDs'),i1:ico('wxIco'),t2:tx('wxTemp2'),d2:tx('wxDs2'),i2:ico('wxIco2'),
      av:av.length?(av[0].textContent||'').trim().replace(/\s+/g,' '):'',nav:av.length,hora:new Date().toLocaleTimeString(es()?'es-AR':'pt-BR',{hour:'2-digit',minute:'2-digit'})}}
  var esc=function(s){return String(s==null?'':s).replace(/[&<>"]/g,function(c){return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c]})};
  function tam(c){if(chico===c)return;chico=c;try{pip.resizeTo(300,c?64:178)}catch(e){}}
  function pinta(){if(!pip)return;var d=datos(),E=es(),w=pip.document.getElementById('w');if(!w)return;w.style.setProperty('--c',COL[d.n]||COL[0]);pip.document.body.style.setProperty('--c',COL[d.n]||COL[0]);pip.document.body.classList.toggle('r',/lluvia|chuva|tormenta|tempestade|granizo/i.test(d.ry+' '+d.d1));
    var md='<span class="md" id="md">'+(modo==='riesgo'?(E?'Solo con riesgo':'Só com risco'):(E?'Siempre':'Sempre'))+'</span>';
    if(modo==='riesgo'&&!d.n&&!d.nav){w.className='w calma';w.innerHTML='<div class="ry">'+esc(d.ciu)+': '+(E?'sin riesgo ahora':'sem risco agora')+'</div>'+md;tam(true);pip.document.title=d.ciu;return}
    w.className='w';tam(false);
    w.innerHTML='<div class="top"><b>'+esc(d.ciu)+'</b><span>'+d.hora+'</span></div>'+
      '<div class="ry"><small>'+(E?'Riesgo ahora':'Risco agora')+'</small>'+esc(d.ry||(E?'Sin riesgo':'Sem risco'))+'</div>'+
      '<div class="nx"><div><i>'+d.i1+'</i><div><b>'+esc(d.t1)+'</b><small>'+esc(d.d1)+'</small></div></div><div><i>'+d.i2+'</i><div><b>'+esc(d.t2)+'</b><small>'+(E?'próxima hora':'próxima hora')+'</small></div></div></div>'+
      '<div class="av'+(d.nav?' on':'')+'">'+(d.nav?esc(d.av)+(d.nav>1?' (+'+(d.nav-1)+')':''):(E?'Sin avisos oficiales vigentes':'Sem avisos oficiais em vigor'))+'</div>'+md;
    pip.document.title=(d.ciu?d.ciu+' · ':'')+(d.ry||'')}
  function abrir(){if(pip){try{pip.focus()}catch(e){}return}
    documentPictureInPicture.requestWindow({width:300,height:178}).then(function(w){pip=w;
      var st=w.document.createElement('style');st.textContent=CSS;w.document.head.appendChild(st);
      w.document.body.innerHTML='<svg width="0" height="0" style="position:absolute"><filter id="liq" x="-10%" y="-10%" width="120%" height="120%"><feTurbulence type="fractalNoise" baseFrequency="0.012 0.018" numOctaves="2" seed="4" result="n"/><feDisplacementMap in="SourceGraphic" in2="n" scale="26" xChannelSelector="R" yChannelSelector="G"/></filter></svg><div class="fx"><i></i><i></i><i></i></div><div class="ll"></div><div class="w" id="w"></div>';w.document.body.title=es()?'Tocá para abrir Alerta Sur':'Toque para abrir o Aviso Sul';
      w.document.body.addEventListener('click',function(ev){if(ev.target.id==='md'){modo=modo==='riesgo'?'siempre':'riesgo';try{localStorage.setItem('avisosul-widget',modo)}catch(e){}chico=null;pinta();return}try{window.focus();window.scrollTo({top:0,behavior:'smooth'})}catch(e){}});
      pinta();obs=new MutationObserver(function(){clearTimeout(obs._t);obs._t=setTimeout(pinta,300)});
      var now=document.querySelector('.now');if(now)obs.observe(now,{subtree:true,childList:true,characterData:true,attributes:true,attributeFilter:['class','hidden']});
      tick=setInterval(pinta,30000);
      w.addEventListener('pagehide',function(){pip=null;if(obs)obs.disconnect();clearInterval(tick)});
      try{if(window.fbq)fbq('trackCustom','WidgetFlotante')}catch(e){}
    }).catch(function(){})}
  function boton(){var wr=document.querySelector('.tools .wrap');if(!wr||document.getElementById('bWid'))return;
    var b=document.createElement('button');b.type='button';b.className='tg';b.id='bWid';
    b.innerHTML='<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="4" width="18" height="14" rx="2"/><rect x="12" y="11" width="7" height="5" rx="1"/></svg><span class="pt">Widget flutuante</span><span class="es">Widget flotante</span>';
    b.title='Una ventanita siempre visible que podés mover a cualquier lugar de la pantalla';b.addEventListener('click',abrir);wr.appendChild(b)}
  if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',boton);else boton();
})();
