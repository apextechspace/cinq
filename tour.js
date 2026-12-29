(()=>{
const suite=document.createElement('dialog')
suite.id='suite'
suite.innerHTML=`<style>
#suite{padding:0;border:0;margin:0;width:100%;height:100%;max-width:none;max-height:none;background:#111c27;color:white;overflow:hidden}
#suite canvas{width:100%;height:100%;touch-action:none;cursor:grab}
#suite canvas:active{cursor:grabbing}
#suite .bar{position:absolute;left:0;right:0;display:flex;align-items:center;justify-content:space-between;gap:10px;padding:clamp(16px,4vw,56px);flex-wrap:wrap}
#suite .top{top:0;background:linear-gradient(#000b,transparent)}
#suite .bottom{bottom:0;background:linear-gradient(transparent,#000d);padding-top:50px}
#suite button{border-radius:40px;background:#101820ce;color:white;padding:13px 17px;border:1px solid #fff6;font-size:14px}
#suite .light{background:#fff9ec;color:#172339}
#suite h2{font-size:clamp(34px,5vw,78px);margin:8px 0}
#suite #door{position:absolute;top:51%;transform:translate(-50%,-50%);white-space:nowrap;box-shadow:0 0 0 7px #ffffff40}
#suite small{font-size:10px;line-height:1.5}
#suite .tools{display:flex;gap:6px;flex-wrap:wrap}
@media(max-height:480px){#suite .bar{padding:8px}#suite h2{font-size:23px}#suite small{display:none}}
</style><canvas tabindex="0" aria-label="Panorama. Drag or use arrow keys to look around"></canvas>
<div class="bar top"><button id="leave">← Plaza</button><small>Penthouse · AI concept</small><button id="plans">Floor plan</button></div>
<button id="door" class="light"></button>
<div class="bar bottom"><div><small>360° · Drag to look around</small><h2 id="place"></h2><span id="area"></span></div>
<div class="tools"><button id="turnL" aria-label="Look left">←</button><button id="turnR" aria-label="Look right">→</button><button id="swap"></button><button id="lease" class="light">Enquire ↗</button></div></div>`
document.body.append(suite)
const q=id=>suite.querySelector('#'+id),cv=suite.querySelector('canvas'),ctx=cv.getContext('2d')
let angle=0,tilt=0,drag=null,outside=false,view,origin,locked=false
function paint(){
 if(!suite.open||!view?.naturalWidth)return
 const w=cv.width,h=cv.height,W=view.width,H=view.height,f=Math.max(w*.39,h*.48),scale=H/Math.PI/f
 const sy=(H-h*scale)/2+tilt*H
 for(let x=0;x<w;x+=2){
 let u=(.5+(angle+Math.atan((x-w/2)/f))/(2*Math.PI))%1
 let sx=(u+1)%1*W
 ctx.drawImage(view,sx,sy,Math.min(W-sx,Math.max(1,W/Math.PI/f)),h*scale,x,0,2,h)
 }
 let pos=.5-Math.tan(angle)*f/w
 q('door').hidden=Math.cos(angle)<0||pos<.2||pos>.8
 q('door').style.left=pos*100+'%'
 q('door').style.top=(.53-tilt*H/(h*scale))*100+'%'
}
function sizeSuite(){if(!suite.open)return;let r=Math.min(devicePixelRatio,1800/Math.max(innerWidth,innerHeight));cv.width=innerWidth*r;cv.height=innerHeight*r;paint()}
window.addEventListener('resize',sizeSuite)
function visit(terrace){
 outside=terrace;angle=tilt=0
 q('place').textContent=terrace?'Roof terrace':'Wellness lounge'
 q('area').textContent=terrace?'60 m² outdoors':'40 m² indoors'
 q('swap').textContent=terrace?'Lounge':'Terrace'
 q('door').textContent=terrace?'Enter lounge ↑':'Step outside ↑'
 view=new Image();view.onload=()=>{paint();if(motion)gsap.fromTo(cv,{opacity:.25,scale:1.1},{opacity:1,scale:1,duration:.65})}
 view.onerror=()=>q('area').textContent='View unavailable. Try switching spaces.'
 view.src=terrace?'terrace.png':'lounge.png'
}
q('swap').onclick=q('door').onclick=()=>visit(!outside)
q('plans').onclick=()=>plan.showModal()
q('lease').onclick=()=>ask(true)
function pan(dx,dy=0){angle+=dx;tilt=Math.min(.14,Math.max(-.14,tilt+dy));paint()}
q('turnL').onclick=()=>pan(-.45);q('turnR').onclick=()=>pan(.45)
cv.onpointerdown=e=>{cv.setPointerCapture(e.pointerId);drag=e}
cv.onpointermove=e=>{if(drag){pan((drag.clientX-e.clientX)*.004,(drag.clientY-e.clientY)*.00065);drag=e}}
cv.onlostpointercapture=()=>drag=null
suite.onkeydown=e=>{if(e.key.startsWith('Arrow')){e.preventDefault();pan(({ArrowLeft:-.12,ArrowRight:.12})[e.key]||0,({ArrowUp:-.02,ArrowDown:.02})[e.key]||0)}}
function openSuite(){
 if(locked||suite.open)return
 locked=true;choose(5);origin=document.activeElement
 const reveal=()=>{locked=false;suite.showModal();document.body.style.overflow='hidden';sizeSuite();visit(false);cv.focus();if(motion)gsap.fromTo(suite,{opacity:0},{opacity:1,duration:.4})}
 if(motion)gsap.to('#building img',{scale:2.6,transformOrigin:'48% 12%',duration:.7,ease:'power2.in',onComplete:reveal});else reveal()
}
q('leave').onclick=()=>suite.close()
suite.onclose=()=>{document.body.style.overflow='';origin?.focus({preventScroll:true});if(motion)gsap.to('#building img',{scale:1,duration:.8,ease:'power3.out'})}
levels.children[1].onclick=pins.children[5].onclick=openSuite
levels.children[1].firstChild.textContent='Penthouse · 360° '

})();