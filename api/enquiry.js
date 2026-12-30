const {createHash}=require('node:crypto')
module.exports=async(req,res)=>{
 const {RESEND_API_KEY:key,CINQ_FROM:from,CINQ_TO:to,TURNSTILE_SECRET:secret,TURNSTILE_SITE_KEY:site}=process.env
 const ready=!!(key&&from&&to&&secret&&site)
 res.setHeader('Cache-Control','no-store')
 const send=(code,obj)=>res.status(code).json(obj)
 if(req.method==='GET')return send(200,{ready,site:ready?site:null})
 if(req.method!=='POST')return send(405,{error:'Method not allowed'})
 if(!ready)return send(503,{error:'Email is not enabled. Save a draft instead.'})
 if(!req.headers['content-type']?.includes('application/json'))return send(415,{error:'JSON required'})
 const b=req.body||{}, fields=['kind','unit','person','business','email','fit','size','date','phone','token']
 if(fields.some(k=>typeof b[k]!=='string'||b[k].length>(k==='token'?2048:k==='size'?1200:200)))return send(400,{error:'Check field lengths.'})
 const {kind,unit,person,business,email,fit,size,date,phone,token}=b
 if(!['Viewing request','Leasing enquiry'].includes(kind)||!unit.trim()||!person.trim()||!business.trim()||(size!==''&&(!Number.isFinite(Number(size))||Number(size)<1))||!token||b.consent!==true||!/^\S+@[^\s@]+\.\w+$/.test(email)||/[\s,;<>]/.test(email)||fields.some(k=>/[\r\n]/.test(b[k])))return send(400,{error:'Check your details.'})
 if(kind==='Viewing request'&&(!/^\d{4}-\d\d-\d\d$/.test(date)||isNaN(Date.parse(date))||new Date(date).toISOString().slice(0,10)!==date||date<new Date(Date.now()+3600000).toISOString().slice(0,10)))return send(400,{error:'Choose a valid viewing date.'})
 try{
 const result=await fetch('https://challenges.cloudflare.com/turnstile/v0/siteverify',{method:'POST',body:new URLSearchParams({secret,response:token}),signal:AbortSignal.timeout(5000)})
 const check=await result.json()
 if(!check.success||check.hostname!==req.headers.host?.split(':')[0])return send(403,{error:'Please repeat the verification.'})
 const hash=createHash('sha256').update(JSON.stringify([kind,unit,person,business,email,fit,size,date,phone,new Date().toISOString().slice(0,10)])).digest('hex')
 const ref='CINQ-'+hash.slice(0,10).toUpperCase()
 const reply=await fetch('https://api.resend.com/emails/batch',{method:'POST',signal:AbortSignal.timeout(8000),headers:{Authorization:'Bearer '+key,'Content-Type':'application/json','Idempotency-Key':hash},body:JSON.stringify([
 {from,to:[to],reply_to:email,subject:kind+' | '+ref,text:[ref,kind,'Intended space use: '+unit,'Full name: '+person,'Business name: '+business,'Email: '+email,'Phone: '+phone,'Fit-out: '+fit,'Preferred date: '+date,'Size (m²): '+size].join('\n')},
 {from,to:[email],reply_to:to,subject:'CINQ Plaza | '+ref,text:'Thank you for your interest in CINQ Plaza, Kaduna. Your '+kind.toLowerCase()+' has been received. Your reference is '+ref+'. The leasing team will review your request. A viewing or lease is only confirmed after management contacts you. No payment is required through this form.'}
 ])})
 if(!reply.ok||(await reply.json()).data?.length!==2)throw Error()
 return send(200,{ref})
 }catch{return send(502,{error:'Delivery could not be confirmed. Save your draft and try again later.'})}
}
