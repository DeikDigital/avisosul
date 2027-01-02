/* Sala de control · pantalla grande (5/12/2026)
   Selector de países, banderas, globo 3D con cruz de coordenadas, estación del año, suscriptos por país,
   columna de banderas con alertas del día, contorno sutil del país / región / ciudad elegida y escala general.
   Se carga antes del script principal de la sala; este llama a SM.init(puente) al final. */
(function(){
  var $=function(i){return document.getElementById(i)};
  var P={
    ar:{n:'Argentina',geo:'Argentina',a3:'ARG',c:[-34,-64],b:[[-55.1,-73.6],[-21.8,-53.6]]},
    br:{n:'Brasil',geo:'Brazil',a3:'BRA',c:[-14,-52],b:[[-33.8,-74],[5.3,-34.8]]},
    au:{n:'Australia',geo:'Australia',a3:'AUS',c:[-26,134],b:[[-43.7,113.2],[-10.6,153.7]]},
    us:{n:'Estados Unidos',geo:'United States',a3:'USA',c:[39,-97],b:[[24.5,-125],[49.4,-66.9]]},
    ca:{n:'Canadá',geo:'Canada',a3:'CAN',c:[52,-100],b:[[42,-130],[56,-60]]},
    gb:{n:'Reino Unido',geo:'United Kingdom',a3:'GBR',c:[54.5,-3],b:[[49.9,-8.2],[58.7,1.8]]},
    ie:{n:'Irlanda',geo:'Ireland',a3:'IRL',c:[53.4,-8],b:[[51.4,-10.5],[55.4,-6]]},
    za:{n:'Sudáfrica',geo:'South Africa',a3:'ZAF',c:[-29,25],b:[[-34.8,16.5],[-22.1,32.9]]},
    uy:{n:'Uruguay',geo:'Uruguay',a3:'URY',c:[-32.8,-56],b:[[-35,-58.5],[-30,-53]]},
    py:{n:'Paraguay',geo:'Paraguay',a3:'PRY',c:[-23.4,-58.4],b:[[-27.6,-62.7],[-19.3,-54.2]]},
    bo:{n:'Bolivia',geo:'Bolivia',a3:'BOL',c:[-16.5,-64.7],b:[[-22.9,-69.7],[-9.7,-57.5]]},
    cl:{n:'Chile',geo:'Chile',a3:'CHL',c:[-33.5,-70.7],b:[[-41.6,-74.5],[-18.3,-67]]},
    /* 16/12/2026: estaban en ORD (PR 92 y siguientes) pero no en P; P[p].n tiraba error y la sala quedaba sin datos */
    pe:{n:'Perú',geo:'Peru',a3:'PER',c:[-9.2,-75],b:[[-18.4,-81.4],[0,-68.7]]},
    ec:{n:'Ecuador',geo:'Ecuador',a3:'ECU',c:[-1.5,-78.4],b:[[-5,-81.1],[1.5,-75.2]]},
    zm:{n:'Zambia',geo:'Zambia',a3:'ZMB',c:[-13.5,27.8],b:[[-18.1,21.9],[-8.2,33.7]]},
    zw:{n:'Zimbabue',geo:'Zimbabwe',a3:'ZWE',c:[-19,29.8],b:[[-22.4,25.2],[-15.6,33.1]]},
    mw:{n:'Malaui',geo:'Malawi',a3:'MWI',c:[-13.3,34.3],b:[[-17.2,32.6],[-9.3,36]]},
    mz:{n:'Mozambique',geo:'Mozambique',a3:'MOZ',c:[-18.7,35.5],b:[[-26.9,30.2],[-10.4,40.9]]},
    ao:{n:'Angola',geo:'Angola',a3:'AGO',c:[-12.3,17.5],b:[[-18.1,11.6],[-4.3,24.1]]}};   /* Chile (10/12/2026): solo monitoreo en la sala, sin campañas */
  var ORD=['ar','br','uy','py','bo','cl','pe','ec','au','us','ca','gb','ie','za','zm','zw','mw','mz','ao'];
  var S=null,pais='todos',K=.74,MAPA=null,MUNDO=null,TZC={},US=[],hl=null,hlFoco=null,last=null,totV=0,usL=null;
  try{pais=localStorage.getItem('sala-pais')||'todos';var k0=parseFloat(localStorage.getItem('sala-escala'));if(k0>=.45&&k0<=1.3)K=k0}catch(e){}
  if(pais!=='todos'&&!P[pais])pais='todos';
  document.documentElement.style.setProperty('--k',K);

  /* ---------- banderas en SVG (los emojis de bandera no se ven en Windows) ---------- */
  function flag(p,w){w=w||16;var h=Math.round(w*2/3),s='<span class="fl"><svg width="'+w+'" height="'+h+'" viewBox="0 0 30 20" aria-label="'+((P[p]||{}).n||p)+'">';
    if(p==='ar')s+='<rect width="30" height="20" fill="#74acdf"/><rect y="6.67" width="30" height="6.67" fill="#fff"/><circle cx="15" cy="10" r="2.4" fill="#f6b40e"/>';
    else if(p==='br')s+='<rect width="30" height="20" fill="#229e45"/><path d="M15 2.4 27.4 10 15 17.6 2.6 10z" fill="#f8e509"/><circle cx="15" cy="10" r="4.3" fill="#2b49a3"/><path d="M10.9 9.2q4-1.4 8.3.9" stroke="#fff" stroke-width=".8" fill="none"/>';
    else if(p==='au')s+='<rect width="30" height="20" fill="#012169"/><svg width="15" height="10" viewBox="0 0 60 40"><path d="M0 0l60 40M60 0L0 40" stroke="#fff" stroke-width="8"/><path d="M0 0l60 40M60 0L0 40" stroke="#c8102e" stroke-width="3"/><path d="M30 0v40M0 20h60" stroke="#fff" stroke-width="12"/><path d="M30 0v40M0 20h60" stroke="#c8102e" stroke-width="7"/></svg><circle cx="7.5" cy="15" r="2" fill="#fff"/><g fill="#fff"><circle cx="22.5" cy="4" r="1"/><circle cx="26.2" cy="8.6" r="1"/><circle cx="22.5" cy="16.2" r="1.1"/><circle cx="19.2" cy="9.4" r="1"/><circle cx="24.4" cy="11.6" r=".6"/></g>';
    else if(p==='us'){s+='<rect width="30" height="20" fill="#fff"/>';for(var i=0;i<13;i+=2)s+='<rect y="'+(i*20/13).toFixed(2)+'" width="30" height="'+(20/13).toFixed(2)+'" fill="#b22234"/>';s+='<rect width="12" height="10.77" fill="#3c3b6e"/><g fill="#fff">';for(var y=0;y<4;y++)for(var x=0;x<5;x++)s+='<circle cx="'+(1.4+x*2.3)+'" cy="'+(1.5+y*2.6)+'" r=".55"/>';s+='</g>'}
    else if(p==='ca')s+='<rect width="30" height="20" fill="#fff"/><rect width="7.5" height="20" fill="#d52b1e"/><rect x="22.5" width="7.5" height="20" fill="#d52b1e"/><path d="M15 4.5l1.2 2.4 1.4-.6-.5 3.3 1.8-1.6.4 1.3 1.9-.4-.7 2 1 .6-3.3 2.2.3 1.2-3.1-.4V18h-.8v-3.5l-3.1.4.3-1.2-3.3-2.2 1-.6-.7-2 1.9.4.4-1.3 1.8 1.6-.5-3.3 1.4.6z" fill="#d52b1e"/>';
    else if(p==='uy'){s+='<rect width="30" height="20" fill="#fff"/>';for(var u=1;u<9;u+=2)s+='<rect y="'+(u*20/9).toFixed(2)+'" width="30" height="'+(20/9).toFixed(2)+'" fill="#0038a8"/>';s+='<rect width="11" height="11.1" fill="#fff"/><circle cx="5.5" cy="5.5" r="2.6" fill="#fcd116"/>'}
    else if(p==='py')s+='<rect width="30" height="20" fill="#fff"/><rect width="30" height="6.67" fill="#d52b1e"/><rect y="13.33" width="30" height="6.67" fill="#0038a8"/><circle cx="15" cy="10" r="2" fill="none" stroke="#333" stroke-width=".5"/>';
    else if(p==='cl')s+='<rect width="30" height="20" fill="#fff"/><rect y="10" width="30" height="10" fill="#d52b1e"/><rect width="10" height="10" fill="#0039a6"/><path d="M5 2.6l.9 2.6h2.7l-2.2 1.6.8 2.6L5 7.8 2.8 9.4l.8-2.6-2.2-1.6h2.7z" fill="#fff"/>';
    else if(p==='pe')s+='<rect width="30" height="20" fill="#fff"/><rect width="10" height="20" fill="#d91023"/><rect x="20" width="10" height="20" fill="#d91023"/>';
    else if(p==='ec')s+='<rect width="30" height="20" fill="#034ea2"/><rect width="30" height="10" fill="#ffdd00"/><rect y="15" width="30" height="5" fill="#ed1c24"/><circle cx="15" cy="10" r="2.2" fill="#7a5c2e"/>';
    else if(p==='mz')s+='<rect width="30" height="20" fill="#007168"/><rect y="6.67" width="30" height="6.67" fill="#fff"/><rect y="7.6" width="30" height="4.8" fill="#000"/><rect y="13.33" width="30" height="6.67" fill="#fce100"/><path d="M0 0 12 10 0 20z" fill="#d21034"/>';
    else if(p==='ao')s+='<rect width="30" height="20" fill="#000"/><rect width="30" height="10" fill="#cc092f"/><circle cx="15" cy="10" r="3" fill="none" stroke="#ffcb00" stroke-width="1.2"/>';
    else if(p==='zm')s+='<rect width="30" height="20" fill="#198a00"/><rect x="18" y="8" width="4" height="12" fill="#de2010"/><rect x="22" y="8" width="4" height="12" fill="#000"/><rect x="26" y="8" width="4" height="12" fill="#ef7d00"/>';
    else if(p==='zw')s+='<rect width="30" height="20" fill="#006400"/><rect y="2.86" width="30" height="14.28" fill="#ffd200"/><rect y="5.71" width="30" height="8.57" fill="#d40000"/><rect y="8.57" width="30" height="2.86" fill="#000"/><path d="M0 0 13 10 0 20z" fill="#fff"/>';
    else if(p==='mw')s+='<rect width="30" height="20" fill="#000"/><rect y="6.67" width="30" height="6.67" fill="#ce1126"/><rect y="13.33" width="30" height="6.67" fill="#339e35"/><circle cx="15" cy="6.6" r="2.4" fill="#ce1126"/>';
    else if(p==='bo')s+='<rect width="30" height="20" fill="#007934"/><rect width="30" height="13.33" fill="#f9e300"/><rect width="30" height="6.67" fill="#d52b1e"/>';
    else if(p==='mx')s+='<rect width="30" height="20" fill="#fff"/><rect width="10" height="20" fill="#006847"/><rect x="20" width="10" height="20" fill="#ce1126"/><circle cx="15" cy="10" r="2.2" fill="#8c5a2b"/>';
    else if(p==='eu'){s+='<rect width="30" height="20" fill="#003399"/>';for(var k=0;k<12;k++)s+='<circle cx="'+(15+6*Math.cos(k*Math.PI/6)).toFixed(2)+'" cy="'+(10+6*Math.sin(k*Math.PI/6)).toFixed(2)+'" r=".9" fill="#ffcc00"/>'}
    else if(p==='ie')s+='<rect width="30" height="20" fill="#fff"/><rect width="10" height="20" fill="#169b62"/><rect x="20" width="10" height="20" fill="#ff883e"/>';
    else if(p==='gb')s+='<rect width="30" height="20" fill="#012169"/><path d="M0 0l30 20M30 0L0 20" stroke="#fff" stroke-width="4"/><path d="M0 0l30 20M30 0L0 20" stroke="#c8102e" stroke-width="1.6"/><path d="M15 0v20M0 10h30" stroke="#fff" stroke-width="6.6"/><path d="M15 0v20M0 10h30" stroke="#c8102e" stroke-width="4"/>';
    else if(p==='za')s+='<rect width="30" height="20" fill="#002395"/><rect width="30" height="10" fill="#de3831"/><path d="M0 0 13 10 0 20z" fill="#000"/><path d="M0 0l13 10L0 20" stroke="#ffb612" stroke-width="1.6" fill="none"/><path d="M0 -1 15 8.5H30v3H15L0 21" stroke="#fff" stroke-width="1.4" fill="none"/><path d="M4 10h26" stroke="#007a4d" stroke-width="3.2"/>';
    else s+='<rect width="30" height="20" fill="#2b3d58"/>';
    return s+'</svg></span>'}

  /* ---------- estación del año (meteorológica: dic-feb, mar-may, jun-ago, sep-nov) ---------- */
  var IC={
    verano:'<svg class="ic-sol" viewBox="0 0 24 24"><g class="ra" stroke="#ffd23c" stroke-width="1.6" stroke-linecap="round"><path d="M12 1.5v2.6M12 19.9v2.6M1.5 12h2.6M19.9 12h2.6M4.6 4.6l1.8 1.8M17.6 17.6l1.8 1.8M4.6 19.4l1.8-1.8M17.6 6.4l1.8-1.8"/></g><circle cx="12" cy="12" r="4.6" fill="#ffd23c"/></svg>',
    otono:'<svg viewBox="0 0 24 24"><g class="ic-hoja"><path d="M12 4c4.5 2.5 6.5 6.5 5.5 10.5-.8 3.2-3.3 5.2-5.5 5.5-2.2-.3-4.7-2.3-5.5-5.5C5.5 10.5 7.5 6.5 12 4z" fill="#ff8a3c"/><path d="M12 7v14" stroke="#7a3a12" stroke-width="1.1"/></g></svg>',
    invierno:'<svg class="ic-copo" viewBox="0 0 24 24"><g stroke="#bfe3ff" stroke-width="1.6" stroke-linecap="round" fill="none"><path d="M12 2v20M3.3 7l17.4 10M3.3 17L20.7 7"/><path d="M9.5 3.5 12 5.5l2.5-2M9.5 20.5 12 18.5l2.5 2"/></g></svg>',
    primavera:'<svg viewBox="0 0 24 24"><g class="ic-flor" fill="#f39bd0"><circle cx="12" cy="6.8" r="3.2"/><circle cx="17.2" cy="10.6" r="3.2"/><circle cx="15.2" cy="16.6" r="3.2"/><circle cx="8.8" cy="16.6" r="3.2"/><circle cx="6.8" cy="10.6" r="3.2"/><circle cx="12" cy="12" r="2.6" fill="#ffd23c"/></g></svg>'};
  var NOMEST={verano:'Verano',otono:'Otoño',invierno:'Invierno',primavera:'Primavera'};
  function estacion(lat,d){d=d||new Date();var m=d.getUTCMonth(),y=d.getUTCFullYear(),q=Math.floor(((m+1)%12)/3);
    var k=(lat<0?['verano','otono','invierno','primavera']:['invierno','primavera','verano','otono'])[q];
    var ini=new Date(Date.UTC(q===0&&m<2?y-1:y,[11,2,5,8][q],1));
    var fin=new Date(Date.UTC(ini.getUTCFullYear(),ini.getUTCMonth()+3,1)),dia=Math.floor((d-ini)/864e5)+1,tot=Math.round((fin-ini)/864e5);
    return {k:k,n:NOMEST[k],dia:dia,tot:tot,trop:Math.abs(lat)<23.4,hem:lat<0?'sur':'norte'}}

  /* ---------- geometría ---------- */
  function enAnillo(x,y,r){var c=false;for(var i=0,j=r.length-1;i<r.length;j=i++){var a=r[i],b=r[j];if((a[1]>y)!==(b[1]>y)&&x<(b[0]-a[0])*(y-a[1])/(b[1]-a[1])+a[0])c=!c}return c}
  function enGeo(g,lon,lat){var ps=g.type==='Polygon'?[g.coordinates]:g.coordinates;return ps.some(function(pg){return enAnillo(lon,lat,pg[0])&&!pg.slice(1).some(function(h){return enAnillo(lon,lat,h)})})}
  function feat(k,n){return MAPA?MAPA.features.filter(function(f){return f.properties.k===k&&f.properties.n===n})[0]:null}
  function region(c){if(!MAPA)return null;return MAPA.features.filter(function(f){return f.properties.k==='e'&&f.properties.c===c.p&&enGeo(f.geometry,c.lon,c.lat)})[0]||null}

  /* ---------- resalte sutil en el mapa: país, región (provincia/estado) y superficie de la ciudad ---------- */
  function resalta(){if(!S)return;var map=S.map;if(hl){map.removeLayer(hl);hl=null}var g=L.layerGroup(),c=S.foco()?S.ciu(S.foco()):null,p=c?c.p:(pais!=='todos'?pais:null);
    if(p&&P[p]){var f=feat('p',P[p].geo);if(f){L.geoJSON(f,{pane:'resalte',interactive:false,style:{color:'#ffd23c',weight:7,opacity:.06,fill:false}}).addTo(g);L.geoJSON(f,{pane:'resalte',interactive:false,style:{color:'#ffd23c',weight:1.2,opacity:.5,fill:true,fillColor:'#ffd23c',fillOpacity:c?0:.025}}).addTo(g)}}
    if(c){var r=region(c);if(r)L.geoJSON(r,{pane:'resalte',interactive:false,style:{color:'#ffd23c',weight:1,opacity:.55,dashArray:'3 3',fill:true,fillColor:'#ffd23c',fillOpacity:.07}}).addTo(g);
      L.circle([c.lat,c.lon],{pane:'resalte',interactive:false,radius:14000,color:'#ffd23c',weight:1,opacity:.7,fillColor:'#ffd23c',fillOpacity:.14}).addTo(g);
      L.circle([c.lat,c.lon],{pane:'resalte',interactive:false,radius:32000,stroke:false,fillColor:'#ffd23c',fillOpacity:.05}).addTo(g)}
    hl=g.addTo(map)}

  /* ---------- globo 3D (proyección ortográfica en canvas) con cruz de coordenadas ---------- */
  var gl={lon:-60,lat:-20,tl:null,tt:null,t0:0,cv:null,x:null,R:0,last:0};
  function glPrep(){gl.cv=$('glC');if(!gl.cv)return;var d=2;gl.cv.width=gl.cv.clientWidth*d||236;gl.cv.height=gl.cv.clientHeight*d||236;gl.x=gl.cv.getContext('2d');gl.R=gl.cv.width/2-6;requestAnimationFrame(glAnima)}
  function proj(lon,lat){var r=Math.PI/180,l=(lon-gl.lon)*r,f=lat*r,f0=gl.lat*r,cc=Math.sin(f0)*Math.sin(f)+Math.cos(f0)*Math.cos(f)*Math.cos(l);
    var x=Math.cos(f)*Math.sin(l),y=Math.cos(f0)*Math.sin(f)-Math.sin(f0)*Math.cos(f)*Math.cos(l);if(cc<0){var n=Math.hypot(x,y)||1;x/=n;y/=n}return [x,-y,cc>=0]}
  function glDibuja(){var x=gl.x,R=gl.R,W=gl.cv.width,cx=W/2,cy=W/2,t=performance.now();if(!x)return;x.clearRect(0,0,W,W);
    var gr=x.createRadialGradient(cx-R*.35,cy-R*.4,R*.1,cx,cy,R);gr.addColorStop(0,'#1c3352');gr.addColorStop(1,'#0a1626');x.beginPath();x.arc(cx,cy,R,0,7);x.fillStyle=gr;x.fill();
    x.save();x.beginPath();x.arc(cx,cy,R,0,7);x.clip();
    x.strokeStyle='rgba(159,178,200,.13)';x.lineWidth=1;for(var lo=-180;lo<180;lo+=30){x.beginPath();var on=false;for(var la=-90;la<=90;la+=5){var p=proj(lo,la);if(p[2]){on?x.lineTo(cx+p[0]*R,cy+p[1]*R):x.moveTo(cx+p[0]*R,cy+p[1]*R);on=true}else on=false}x.stroke()}
    for(la=-60;la<=60;la+=30){x.beginPath();on=false;for(lo=-180;lo<=180;lo+=5){p=proj(lo,la);if(p[2]){on?x.lineTo(cx+p[0]*R,cy+p[1]*R):x.moveTo(cx+p[0]*R,cy+p[1]*R);on=true}else on=false}x.stroke()}
    var sel=pais!=='todos'?P[pais].a3:(S&&S.foco()?(P[(S.ciu(S.foco())||{}).p]||{}).a3:null);
    if(MUNDO)MUNDO.features.forEach(function(f){var g=f.geometry,ps=g.type==='Polygon'?[g.coordinates]:g.coordinates,a=f.properties.a,srv=a==='ARG'||a==='BRA'||a==='AUS'||a==='USA';
      x.beginPath();var vis=false;ps.forEach(function(pg){var r=pg[0];for(var i=0;i<r.length;i++){var p=proj(r[i][0],r[i][1]);if(p[2])vis=true;i?x.lineTo(cx+p[0]*R,cy+p[1]*R):x.moveTo(cx+p[0]*R,cy+p[1]*R)}x.closePath()});
      if(!vis)return;x.fillStyle=a===sel?'rgba(255,210,60,.55)':(srv?'#3a5677':'#24384f');x.fill();if(a===sel){x.strokeStyle='#ffd23c';x.lineWidth=1.4;x.stroke()}});
    // ciudades con aviso: puntos que laten
    if(S&&S.D()){S.D().ciudades.forEach(function(c){if(!c.niv)return;var p=proj(c.lon,c.lat);if(!p[2])return;var k=(((t/1400+c.lat)%1)+1)%1,col=['','#ffd23c','#ff8a3c','#ff4b3c'][c.niv];
      x.beginPath();x.arc(cx+p[0]*R,cy+p[1]*R,3,0,7);x.fillStyle=col;x.fill();x.beginPath();x.arc(cx+p[0]*R,cy+p[1]*R,3+k*9,0,7);x.strokeStyle=col;x.globalAlpha=1-k;x.lineWidth=1.5;x.stroke();x.globalAlpha=1})}
    x.restore();
    // brillo del borde
    x.beginPath();x.arc(cx,cy,R,0,7);x.strokeStyle='rgba(159,178,200,.35)';x.lineWidth=1.2;x.stroke();
    // cruz de coordenadas
    var a=.55+.25*Math.sin(t/600);x.strokeStyle='rgba(255,210,60,'+a+')';x.lineWidth=1;x.setLineDash([4,4]);x.beginPath();x.moveTo(cx,cy-R-4);x.lineTo(cx,cy+R+4);x.moveTo(cx-R-4,cy);x.lineTo(cx+R+4,cy);x.stroke();x.setLineDash([]);
    x.beginPath();x.arc(cx,cy,9,0,7);x.strokeStyle='#ffd23c';x.lineWidth=1.6;x.stroke();x.beginPath();x.arc(cx,cy,2,0,7);x.fillStyle='#ffd23c';x.fill()}
  function glAnima(t){requestAnimationFrame(glAnima);if(t-gl.last<33)return;gl.last=t;if(!gl.x||document.hidden)return;
    if(gl.tl==null){gl.lon=(gl.lon+.12)%360;gl.lat+=(-12-gl.lat)*.02}
    else{var d=((gl.tl-gl.lon+540)%360)-180;gl.lon+=d*.07;gl.lat+=(gl.tt-gl.lat)*.07}
    if(gl.lon>180)gl.lon-=360;glDibuja();var e=$('glK');if(e)e.textContent=coord(gl.lat,gl.lon)}
  function coord(la,lo){lo=((lo+540)%360)-180;return Math.abs(la).toFixed(1).replace('.',',')+'° '+(la<0?'S':'N')+' · '+Math.abs(lo).toFixed(1).replace('.',',')+'° '+(lo<0?'O':'E')}

  /* ---------- panel derecho: globo + estación; panel izquierdo: suscriptos por país ---------- */
  function horaLocal(tz){try{return new Date().toLocaleTimeString('es-AR',{hour:'2-digit',minute:'2-digit',hour12:false,timeZone:tz})}catch(e){return ''}}
  var TZP={ar:'America/Argentina/Cordoba',br:'America/Sao_Paulo',au:'Australia/Sydney',us:'America/Chicago',ca:'America/Toronto',gb:'Europe/London',ie:'Europe/Dublin',za:'Africa/Johannesburg',uy:'America/Montevideo',py:'America/Asuncion',bo:'America/La_Paz',cl:'America/Santiago',pe:'America/Lima',ec:'America/Guayaquil',zm:'Africa/Lusaka',zw:'Africa/Harare',mw:'Africa/Blantyre',mz:'Africa/Maputo',ao:'Africa/Luanda'};
  function pintaGlobo(){var d=$('glD');if(!d)return;var c=S&&S.foco()?S.ciu(S.foco()):null,h='';
    if(c){var e=estacion(c.lat),r=region(c);gl.tl=c.lon;gl.tt=c.lat;
      h='<b>'+flag(c.p,14)+esc(c.n)+'</b>'+(r?'<span>'+esc(r.properties.n)+'</span><br>':'')+'<span class="co" id="glK"></span>'+estaH(e)+'<span>hora local '+horaLocal(TZC[c.s]||TZP[c.p])+'</span>'}
    else if(pais!=='todos'){var p=P[pais],e2=estacion(p.c[0]);gl.tl=p.c[1];gl.tt=p.c[0];
      h='<b>'+flag(pais,14)+p.n+(p.prep?' <span style="font-weight:400;color:#9fb2c8">· en preparación</span>':'')+'</b><span class="co" id="glK"></span>'+estaH(e2)+'<span>hora '+horaLocal(TZP[pais])+(pais==='au'||pais==='us'||pais==='ca'?' (varía por zona)':'')+'</span>'}
    else{gl.tl=null;h='<b>Todos los países</b><span class="co" id="glK"></span><div class="estas">'+ORD.map(function(p){var e=estacion(P[p].c[0]);return '<p>'+flag(p,13)+'<span>'+e.n+'</span>'+IC[e.k]+'</p>'}).join('')+'</div>'}
    d.innerHTML=h}
  function estaH(e){return '<div class="esta">'+IC[e.k]+'<div>'+e.n+(e.trop?' <small>zona tropical</small>':'')+'<small>hemisferio '+e.hem+', día '+e.dia+' de '+e.tot+'</small></div></div>'}
  var esc=function(s){return String(s==null?'':s).replace(/[&<>"]/g,function(c){return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c]})};
  function cuenta(el,de,a){var t0=performance.now(),dur=1200;(function f(t){var k=Math.min(1,(t-t0)/dur),v=Math.round(de+(a-de)*(1-Math.pow(1-k,3)));el.textContent=v.toLocaleString('es-AR');if(k<1)requestAnimationFrame(f)})(t0)}
  function pintaPaises(j){var el=$('ppL');if(!el)return;var t=j.tot||{},pp=j.paises||{};ORD.forEach(function(p){if(!pp[p])pp[p]={cuentas:t[p]||0,premium:0,hoy:0}});
    var mx=Math.max.apply(null,ORD.map(function(p){return pp[p].cuentas}).concat([1])),tot=ORD.reduce(function(a,p){return a+pp[p].cuentas},0),pr=ORD.reduce(function(a,p){return a+pp[p].premium},0);
    if(tot!==totV){cuenta($('ppN'),totV,tot);totV=tot}$('ppP').textContent=pr.toLocaleString('es-AR');
    el.innerHTML=ORD.map(function(p){var x=pp[p];return '<div class="fila'+(pais===p?' on':'')+(P[p].prep&&!x.cuentas?' prep':'')+'" data-p="'+p+'">'+flag(p,18)+'<span>'+(p==='us'?'EE.UU.':P[p].n)+'</span><div class="bar"><i style="width:'+(x.cuentas/mx*100)+'%"></i><u style="width:'+(x.premium/mx*100)+'%"></u></div><b>'+(P[p].prep&&!x.cuentas?'pronto':x.cuentas.toLocaleString('es-AR'))+'</b></div>'}).join('')}

  /* ---------- columna de banderas: países con alertas hoy ---------- */
  var giro={};
  function pintaBanderas(j){var el=$('bnd');if(!el)return;var por={};(j.ciudades||[]).forEach(function(c){var hoy=c.niv>0||c.prox>0||(c.av&&c.av.length);if(!hoy)return;var o=por[c.p]=por[c.p]||{n:0,niv:0};o.n++;o.niv=Math.max(o.niv,c.niv||c.prox||1)});
    var ps=ORD.filter(function(p){return por[p]}).sort(function(a,b){return por[b].niv-por[a].niv||por[b].n-por[a].n});
    el.innerHTML=ps.map(function(p){var o=por[p];return '<button class="n'+o.niv+(pais===p?' on':'')+'" data-p="'+p+'" title="'+P[p].n+': '+o.n+(o.n>1?' ciudades':' ciudad')+' con aviso hoy">'+flag(p,30)+'<b>'+o.n+'</b><small>'+p.toUpperCase()+'</small></button>'}).join('')}
  function alertadas(p){return (S.D().ciudades||[]).filter(function(c){return c.p===p&&(c.niv>0||c.prox>0||(c.av&&c.av.length))}).sort(function(a,b){return b.niv-a.niv||b.reg-a.reg})}

  /* ---------- selector de países ---------- */
  function pintaSel(){var el=$('selp');if(!el)return;el.innerHTML='<button data-p="todos" aria-pressed="'+(pais==='todos')+'"><svg class="gl" viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3c3 3 3 15 0 18M12 3c-3 3-3 15 0 18"/></svg>Todos</button>'+
    ORD.map(function(p){return '<button data-p="'+p+'" aria-pressed="'+(pais===p)+'">'+flag(p,18)+(p==='us'?'EE.UU.':P[p].n)+(P[p].prep?' <em>en preparación</em>':'')+'</button>'}).join('')}
  function elegir(p,desdeOrden){if(p!=='todos'&&!P[p])return;pais=p;try{localStorage.setItem('sala-pais',p)}catch(e){}pintaSel();if(last){pintaPaises(last);pintaBanderas(last)}puntosUS();if(S){S.general();}pintaGlobo();if(!desdeOrden&&S)S.cmd('pais',p)}
  function vuela(){if(!S)return;var map=S.map,pad={paddingTopLeft:[(14+300+60)*K,60*K],paddingBottomRight:[(14+268+20)*K,110*K],duration:1.3};
    if(pais==='todos'){map.flyTo([5,-10],Math.max(1.5,Math.log2(innerWidth/1024)+1.6),{duration:1.3});resalta();return true}
    var cs=(S.D()&&S.D().ciudades||[]).filter(function(c){return c.p===pais}).map(function(c){return [c.lat,c.lon]});if(pais==='us')cs=US.map(function(c){return [c.lat,c.lon]});
    map.flyToBounds(cs.length>1?cs:P[pais].b,pad);resalta();return true}
  function puntosUS(){if(!S)return;if(usL){S.map.removeLayer(usL);usL=null}if(pais!=='us'||!US.length)return;usL=L.layerGroup();
    US.forEach(function(c){L.marker([c.lat,c.lon],{interactive:false,icon:L.divIcon({className:'',html:'<div class="mk us" style="width:6px;height:6px"></div><div class="lb" style="opacity:.6">'+esc(c.nombre)+'</div>',iconSize:[0,0]})}).addTo(usL)});usL.addTo(S.map)}

  /* ---------- escala de todo lo que flota sobre el mapa ---------- */
  function escala(v){if(v==='mas')K=Math.min(1.3,K+.06);else if(v==='menos')K=Math.max(.45,K-.06);else if(+v)K=Math.max(.45,Math.min(1.3,+v));
    document.documentElement.style.setProperty('--k',K.toFixed(2));try{localStorage.setItem('sala-escala',K.toFixed(2))}catch(e){}if(S)S.redibuja()}

  /* ---------- puente con la sala ---------- */
  window.SM={flag:flag,estacion:estacion,P:P,
    k:function(){return K},
    en:function(c){return pais==='todos'||c.p===pais},
    pais:function(p){elegir(p,true)},
    elegido:function(){return pais},
    escala:escala,
    general:function(){return vuela()},
    foco:function(c){resalta();pintaGlobo()},
    sinFoco:function(){resalta();pintaGlobo()},
    tz:function(s){return TZC[s]},
    pinta:function(j){var nuevo=!last;last=j;pintaPaises(j);pintaBanderas(j);pintaGlobo();if(nuevo)resalta()},
    init:function(b){S=b;var map=S.map;var e=map.createPane('mundo');e.style.zIndex=395;e.style.pointerEvents='none';e=map.createPane('resalte');e.style.zIndex=402;e.style.pointerEvents='none';
      fetch('mundo.json').then(function(r){return r.json()}).then(function(g){MUNDO=g;var ya={ARG:1,BRA:1,AUS:1,USA:1,URY:1,PRY:1,BOL:1,CHL:1,PER:1};
        L.geoJSON({type:'FeatureCollection',features:g.features.filter(function(f){return !ya[f.properties.a]})},{pane:'mundo',interactive:false,style:{color:'#22344d',weight:.7,fill:true,fillColor:'#0f1b2c',fillOpacity:1}}).addTo(map)});
      fetch('mapa.json').then(function(r){return r.json()}).then(function(g){MAPA=g;resalta();pintaGlobo()});
      fetch('/ciudades.json').then(function(r){return r.json()}).then(function(l){l.forEach(function(c){if(c.tz)TZC[c.slug]=c.tz})}).catch(function(){});
      fetch('/ciudades_mundo.json').then(function(r){return r.json()}).then(function(j){US=[];puntosUS()   /* EE.UU. ya tiene ciudades reales en ciudades.json */}).catch(function(){});
      pintaSel();glPrep();setInterval(pintaGlobo,30000);
      $('selp').addEventListener('click',function(e){var x=e.target.closest('button');if(x)elegir(x.dataset.p)});
      $('ppL').addEventListener('click',function(e){var x=e.target.closest('.fila');if(x)elegir(pais===x.dataset.p?'todos':x.dataset.p)});
      $('bnd').addEventListener('click',function(e){var x=e.target.closest('button');if(!x)return;var p=x.dataset.p;if(pais!==p){elegir(p);return}
        var l=alertadas(p);if(!l.length)return;giro[p]=((giro[p]==null?-1:giro[p])+1)%l.length;S.enfocar(l[giro[p]].s)});
      document.addEventListener('keydown',function(e){if(e.target.closest&&e.target.closest('input,textarea,select'))return;
        if(e.key==='+'||e.key==='=')escala('mas');else if(e.key==='-'||e.key==='_')escala('menos');
        else if(e.key==='0')elegir('todos');else if(e.key.toLowerCase()==='p'){var l=['todos'].concat(ORD.filter(function(p){return !P[p].prep})),i=l.indexOf(pais);elegir(l[(i+1)%l.length])}})}};
})();
