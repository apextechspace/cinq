(()=>{
 const el=id=>document.getElementById(id),form=el('request'),msg=el('statusText'),submit=el('sendRequest')
 const production=['cinqplaza.com','www.cinqplaza.com'].includes(location.hostname)
 const endpoint=production?'/api/enquiry.php':'/api/enquiry'
 const values=()=>({kind:el('purpose').value,unit:el('unit').value,floor:el('preferredFloor').hidden?'':el('preferredFloor').textContent,person:el('person').value,business:el('business').value,email:el('contact').value,phone:el('phone').value,fit:el('fit').value,size:el('areaSqm').value,date:el('purpose').selectedIndex?el('visitDate').value:'',consent:el('consent').checked})
 el('download').onclick=()=>{
 const {consent,...draft}=values()
 const a=document.createElement('a');a.href=URL.createObjectURL(new Blob(['CINQ Plaza, Kaduna\n'+Object.entries(draft).map(([k,v])=>(({unit:'INTENDED SPACE USE',person:'FULL NAME',business:'BUSINESS NAME',size:'SIZE (m²)'})[k]||k.toUpperCase())+': '+v).join('\n')],{type:'text/plain'}));a.download='CINQ-enquiry.txt';a.click();setTimeout(()=>URL.revokeObjectURL(a.href),3000);msg.textContent='Draft prepared. No information has been sent.'
 }
 let widget
 window.cinqConfig=fetch(endpoint,{cache:'no-store'}).then(r=>r.json()).catch(()=>({ready:false}))
 window.cinqConfig.then(c=>{
 if(!c.ready)return
 const tag=document.createElement('script');tag.src='https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit'
 tag.onload=()=>{widget=turnstile.render('#verification',{sitekey:c.site,size:'flexible'});el('notice').textContent='Send your details to the leasing team and receive an email acknowledgement. A request does not reserve a space.';submit.hidden=false;el('permission').hidden=false;el('consent').required=true}
 document.head.append(tag)
 }).catch(()=>{})
 form.onsubmit=async e=>{
 e.preventDefault()
 if(submit.hidden){el('download').click();return}
 const token=turnstile.getResponse(widget)
 if(!token){msg.textContent='Please complete verification.';return}
 submit.disabled=true;msg.textContent='Sending…'
 try{
 const r=await fetch(endpoint,{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({...values(),token})})
 const result=await r.json()
 if(!r.ok||!result.ref){msg.textContent=result.error||'Unable to confirm receipt.';return}
 form.reset();el('preferredFloor').hidden=true;el('purpose').onchange();msg.textContent='Request received. Reference '+result.ref+'. Your confirmation email has been queued.'
 }catch{msg.textContent='Unable to confirm delivery. Save a draft for your records.'}
 finally{submit.disabled=false;turnstile.reset(widget)}
 }
})()

