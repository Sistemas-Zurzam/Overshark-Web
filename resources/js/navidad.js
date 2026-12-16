// Campaña de Navidad: pausa de animaciones, música opcional y escenografía (nieve, adornos). Lo carga web/partials/xmas-santa.blade.php.
(() => {
 const hero=document.querySelector('.bh .os-xmas-wrap .os-xmas')
 if(!hero || hero.parentElement.querySelector('.xm-motion'))return
 const body=document.body, reduce=matchMedia('(prefers-reduced-motion: reduce)')
 const control=document.createElement('button')
 control.type='button'
 control.className='xm-motion'
 hero.parentElement.append(control)
 let paused=false
 try{paused=localStorage.getItem('overshark-navidad-pausa')==='1'}catch{}
 function update(){
  const stop=paused||reduce.matches
  body.classList.toggle('xm-playing',!stop)
  body.classList.toggle('xm-still',stop)
  const film=hero.querySelector('video')
  if(film){
   if(stop)film.pause()
   else film.play().catch(()=>{})
  }
  control.title=stop?'Activar animaciones navideñas':'Pausar animaciones navideñas'
  control.setAttribute('aria-label',control.title)
  control.innerHTML='<svg aria-hidden="true" viewBox="0 0 20 20"><path d="'+(stop?'M4 2L18 10 4 18Z':'M4 2H8V18H4ZM12 2H16V18H12Z')+'"/></svg>'
 }
 control.onclick=()=>{
  paused=!paused
  try{localStorage.setItem('overshark-navidad-pausa',paused?'1':'0')}catch{}
  update()
 }
 reduce.addEventListener('change',update)
 update()
 const observer=new IntersectionObserver(entries=>{
  entries.forEach(({target,isIntersecting})=>target.classList.toggle('xm-on',isIntersecting))
 },{threshold:.04})
 const targets='.os-xmas,.os-benefits,.os-rack,.os-cat-image,.os-campaign,.os-offer-image,.girls-outfit-teaser,.feat-media,.feat-copy,.trust-head,.brand-family,.brand-family-card'
 document.querySelectorAll('.bh :is('+targets+'),footer.os-footer,footer.os-m-footer').forEach(el=>{
  observer.observe(el)
  if(!el.matches('.os-xmas,.os-campaign,.girls-outfit-teaser,.brand-family'))return
  const layer=document.createElement('span')
  layer.className='xm-dust'
  layer.setAttribute('aria-hidden','true')
  const main=el===hero
  for(let i=0;i<(main?36:20);i++){
   const dot=document.createElement('i'),edge=i%4<2,spark=i%3===1
   const x=edge?(i%2?96:1)+Math.random()*3:Math.random()*94+3
   const travel=edge?'min(78cqw, 470px)':main?'min(11cqw, 92px)':'78px'
   dot.style.cssText='--left:'+x+'%;--size:'+(spark?8+Math.random()*7:2+Math.random()*2)+'px;--travel:'+travel+';--speed:'+(edge?7+Math.random()*5:3+Math.random()*3)+'s;--delay:-'+(Math.random()*12)+'s'
   if(spark)dot.className='xm-spark'
   layer.append(dot)
  }
  el.append(layer)
 })
})()

// Música opcional, independiente de la animación.
;(() => {
 const banner=document.querySelector('.bh .os-xmas-wrap')
 if(!banner || !banner.dataset.music || banner.querySelector('.xm-music'))return
 const track=new Audio()
 track.preload='none'
 track.loop=true
 track.volume=.29
 track.src=banner.dataset.music
 const button=document.createElement('button')
 button.type='button'
 button.className='xm-music'
 button.innerHTML='<svg aria-hidden="true" viewBox="0 0 24 24"><path fill="currentColor" d="M9 4 21 2v14a4 3.5 0 1 1-2-3V7l-8 1.4V18a4 3.5 0 1 1-2-3Z"/><path class="xm-slash" d="M3 3 21 21" stroke="currentColor" stroke-width="2.3" stroke-linecap="round"/></svg><span></span>'
 banner.append(button)
 let outside=false
 function render(error=false){
  const on=!track.paused
  button.classList.toggle('xm-floating',outside&&on)
  button.setAttribute('aria-pressed',String(on))
  button.setAttribute('aria-label','Música navideña')
  button.title=error?'No se pudo reproducir. Volver a intentar':on?'Pausar música navideña':'Escuchar música navideña'
  button.querySelector('span').textContent=error?'Reintentar':on?'Pausar':'Música'
 }
 button.onclick=async()=>{
  if(!track.paused){track.pause();return}
  try{await track.play()}catch(error){if(error.name!=='AbortError')render(true)}
 }
 track.onplay=track.onpause=()=>render()
 track.onerror=()=>render(true)
 new IntersectionObserver(([entry])=>{
  outside=!entry.isIntersecting
  render()
 }).observe(banner)
 window.addEventListener('pagehide',()=>track.pause())
 render()
})()

// Escenografía de campaña
;(()=>{
 const root=document.querySelector('.bh:has(.os-xmas-wrap)')
 if(!root||root.querySelector('.fiesta'))return
 const name={os:'Overshark',girls:'Overshark Girls',bravos:'Bravos Urban'}[root.dataset.theme]
 const band=document.createElement('div')
 band.className='fiesta'
 band.innerHTML='<div class="fiesta-titulo"><span>Navidad</span><strong>'+name+'</strong></div>'
 const scene=root.querySelector('.santa')
 const ornament=(host,kind)=>{
  const item=document.createElement('span')
  item.className='adorno '+kind
  item.setAttribute('aria-hidden','true')
  host.append(item)
 }
 const stage=host=>['arbol','paquetes','pino izquierda','pino derecha'].forEach(k=>ornament(host,k))
 stage(band)
 const snow=document.createElement('span')
 snow.className='nieve'
 snow.setAttribute('aria-hidden','true')
 for(let i=0;i<60;i++){
   const flake=document.createElement('i')
   flake.style.cssText='left:'+Math.random()*100+'%;top:'+Math.random()*100+'%;width:'+(1+Math.random()*4)+'px;animation-duration:'+(4+Math.random()*7)+'s;animation-delay:-'+Math.random()*11+'s'
   snow.append(flake)
 }
 scene.append(snow)
 root.querySelectorAll('.os-categories .section-head,.os-featured .section-head,.trust-head').forEach((host,i)=>ornament(host,i===1?'arbol':'paquetes'))
 root.querySelectorAll('.os-campaign,.girls-outfit-teaser,.brand-family').forEach(host=>['pino izquierda','pino derecha'].forEach(k=>ornament(host,k)))
 document.querySelectorAll('.os-footer,.os-m-footer').forEach(f=>{
  const end=document.createElement('div')
  end.className='fiesta despedida'
  end.innerHTML='<span>¡Feliz Navidad!</span>'
  stage(end)
  f.prepend(end)
 })
})()

