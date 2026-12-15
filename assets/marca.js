/* Marca del cliente empresa (B2B): con ?marca=<slug> (o la guardada) la vista muestra el logo, el nombre y el color de la
   asociación, aseguradora o cooperativa que le da el servicio a sus asociados. Las marcas están en /marcas/marcas.json. */
(function(){
  var K='avisosul-marca',q=new URLSearchParams(location.search),m=(q.get('marca')||'').toLowerCase().replace(/[^a-z0-9-]/g,'').slice(0,40);
  /* se guarda para las próximas visitas, salvo la demo y dentro de un iframe (la landing de empresas), para no dejarle la marca a quien solo mira */
  var fija=m&&m!=='demo'&&window.top===window;
  try{if(q.get('marca')==='')localStorage.removeItem(K);if(fija)localStorage.setItem(K,m);else if(!m)m=localStorage.getItem(K)||''}catch(e){}
  if(!m)return;
  fetch('/marcas/marcas.json',{cache:'no-cache'}).then(function(r){return r.json()}).then(function(d){
    var b=d&&d[m];if(!b||!b.nome)return;
    var L=(document.documentElement.lang||'pt').slice(0,2),cor=/^#[0-9a-f]{3,6}$/i.test(b.cor||'')?b.cor:'#142235';
    var T={pt:['Alertas oferecidos por','tecnologia Aviso Sul'],es:['Alertas ofrecidas por','tecnología Alerta Sur'],en:['Alerts provided by','powered by Hail Ahead']}[L]||['Alertas oferecidos por','tecnologia Aviso Sul'];
    var esc=function(s){return String(s).replace(/[&<>"]/g,function(c){return{'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c]})};
    var st=document.createElement('style');
    st.textContent='.mcBar{display:flex;align-items:center;gap:8px;margin:6px 0 2px;padding:7px 10px;border-radius:12px;background:var(--mc);color:#fff;font:600 13px/1.2 Inter,system-ui,sans-serif;text-decoration:none}.mcBar img{width:26px;height:26px;border-radius:7px;background:#fff;object-fit:contain;flex:none}.mcBar span{flex:1;min-width:0}.mcBar b{font-weight:700}.mcBar small{opacity:.75;font-weight:400;font-size:10.5px;white-space:nowrap}.mcOn #anual{display:none!important}';
    document.body.classList.add('mcOn');
    document.head.appendChild(st);
    var top=document.querySelector('.top');if(!top)return;
    var a=document.createElement(b.site||b.whats?'a':'div');a.className='mcBar';a.style.setProperty('--mc',cor);
    if(b.site||b.whats){a.href=b.whats||b.site;a.target='_blank';a.rel='noopener'}
    a.innerHTML=(b.logo?'<img src="'+esc(b.logo)+'" alt="">':'')+'<span>'+T[0]+' <b>'+esc(b.nome)+'</b></span><small>'+T[1]+'</small>';
    top.insertAdjacentElement('afterend',a);
    var mt=document.querySelector('meta[name=theme-color]');if(mt)mt.content=cor;
    document.title=b.nome+' · '+document.title;
  }).catch(function(){});
})();
