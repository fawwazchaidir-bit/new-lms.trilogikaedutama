// Audit tampilan HP L-16. Hanya untuk database LOKAL. Pemakaian: lihat README.md
const {chromium}=require('playwright');const fs=require('fs');const S=process.env.OUT||'keluaran-l16';
const B=process.env.BASE||'http://127.0.0.1:8000',PW=process.env.SANDI_UJI,c1='/courses/full-stack-web-dev-react-node',c2='/courses/python-data-science-bootcamp';
const uuid=process.argv[2];
const pages={
 guest:{home:'/',courses:'/courses',program:c1,checkout:'/checkout/graphic-design-masterclass',login:'/login',register:'/register',forgot:'/forgot-password',about:'/about',help:'/help-center',certval:'/certificate/validate/'+uuid,privasi:'/kebijakan-privasi'},
 student1:{dash:'/dashboard',video:c1+'/learn/what-is-full-stack-development-1-igbux',text:c1+'/learn/setting-up-the-environment-1-pb0n8',pdf:c1+'/learn/materi-pdf-uji',task:c1+'/learn/tugas-praktik-uji',quiz:c1+'/learn/intro-quiz-1-fga8j',posttest:c1+'/learn/post-test',final:c1+'/learn/final-assignment',pretest:c2+'/learn/pre-test',profile:'/profile',payment:'/payment/TRX-UJI1',waiting:'/checkout/menunggu/TRX-UJI1',success:'/checkout/success/TRX-UJI2',completed:'/courses/digital-marketing-fundamentals-2026/completed'},
 superadmin:{adash:'/admin/dashboard',acourses:'/admin/courses',acurr:'/admin/courses/1/curriculum',aedit:'/admin/courses/1/edit',aposttest:'/admin/courses/1/post-test',apretest:'/admin/courses/2/pre-test',agrades:'/admin/courses/1/grades',asub:'/admin/courses/1/submissions',ausers:'/admin/users',atrx:'/admin/transactions',aenr:'/admin/enrollments',apromo:'/admin/promo-codes',acat:'/admin/categories',afms:'/admin/fms-outbox',aart:'/admin/help-center/articles'}};
const metric=()=>{const W=document.documentElement.clientWidth;const vis=e=>{const r=e.getBoundingClientRect(),s=getComputedStyle(e);return r.width>0&&r.height>0&&s.visibility!='hidden'&&s.opacity!=='0'&&r.right>0};
 const d=e=>e.tagName.toLowerCase()+(e.id?'#'+e.id:'')+' "'+(e.innerText||e.getAttribute('aria-label')||e.title||e.name||'').trim().replace(/\s+/g,' ').slice(0,28)+'"';
 const scrollX=e=>{for(let p=e.parentElement;p;p=p.parentElement){const o=getComputedStyle(p).overflowX;if((o=='auto'||o=='scroll')&&p.scrollWidth>p.clientWidth+1)return p==document.body?0:1}return 0};
 const all=[...document.querySelectorAll('body *')].filter(vis);
 const clip=all.filter(e=>{const r=e.getBoundingClientRect();return r.right>W+2&&r.left<W&&!scrollX(e)&&!e.closest('svg')});
 const leaf=clip.filter(e=>!clip.some(o=>o!==e&&e.contains(o)));
 const hs=all.filter(e=>{const o=getComputedStyle(e).overflowX;return(o=='auto'||o=='scroll')&&e.scrollWidth>e.clientWidth+4}).map(e=>e.tagName.toLowerCase()+'.'+String(e.className).slice(0,40)+' '+e.scrollWidth+'>'+e.clientWidth);
 const taps=[...document.querySelectorAll('a[href],button,input:not([type=hidden]),select,textarea,[role=button]')].filter(vis).filter(e=>{const r=e.getBoundingClientRect();return r.left<W});
 const t=e=>{const l=e.closest('label');return(l||e).getBoundingClientRect()};
 const s24=taps.filter(e=>{const r=t(e);return Math.min(r.width,r.height)<24&&getComputedStyle(e).display!='inline'}),s44=taps.filter(e=>t(e).height<44&&getComputedStyle(e).display!='inline');
 const inp=[...document.querySelectorAll('input:not([type=hidden]):not([type=checkbox]):not([type=radio]):not([type=file]),select,textarea')].filter(vis).filter(e=>parseFloat(getComputedStyle(e).fontSize)<16);
 const tiny=all.filter(e=>[...e.childNodes].some(n=>n.nodeType==3&&n.textContent.trim())&&parseFloat(getComputedStyle(e).fontSize)<12);
 const noname=taps.filter(e=>/^(A|BUTTON)$/.test(e.tagName)&&!(e.innerText||'').trim()&&!e.getAttribute('aria-label')&&!e.title&&!e.querySelector('img[alt]:not([alt=""]),.sr-only'));
 return{docW:document.documentElement.scrollWidth,W,h:document.documentElement.scrollHeight,clip:leaf.slice(0,5).map(d),nclip:leaf.length,hs:hs.slice(0,3),taps:taps.length,s24:s24.length,s24x:s24.slice(0,4).map(d),s44:s44.length,inp:inp.length,inpx:inp.slice(0,3).map(d),tiny:tiny.length,noname:noname.length}};
(async()=>{fs.mkdirSync(S+'/shots',{recursive:true});const b=await chromium.launch();const out={};
await Promise.all(Object.entries(pages).map(async([who,ps])=>{const x=await b.newContext({viewport:{width:360,height:640},deviceScaleFactor:1,isMobile:true,hasTouch:true,userAgent:'Mozilla/5.0 (Linux; Android 13; Pixel 5) AppleWebKit/537.36 Chrome/120 Mobile Safari/537.36'});
 await x.route(u=>!u.href.startsWith(B),r=>r.abort());const p=await x.newPage();const errs=[];p.on('pageerror',e=>errs.push(e.message.slice(0,80)));
 if(who!='guest'){await p.goto(B+'/login');await p.fill('input[name=email]',who+'@trilogika.id');await p.fill('input[name=password]',PW);await p.press('input[name=password]','Enter');await p.waitForURL(u=>!u.pathname.includes('login'),{timeout:15000}).catch(()=>console.log('LOGIN GAGAL',who))}
 for(const[n,u]of Object.entries(ps)){errs.length=0;try{const r=await p.goto(B+u,{waitUntil:'load',timeout:20000});await p.waitForTimeout(900);await p.screenshot({path:`${S}/shots/${n}.png`});const m=await p.evaluate(metric);out[n]={st:r.status(),url:p.url().replace(B,'').slice(0,50),...m,errs:[...new Set(errs)]}}catch(e){out[n]={err:e.message.slice(0,120)}}}}));
await b.close();fs.writeFileSync(S+'/audit.json',JSON.stringify(out,null,1));
for(const[n,m]of Object.entries(out))console.log(n,m.err||`${m.st} doc${m.docW} h${m.h} clip${m.nclip} ${JSON.stringify(m.clip)} hs${JSON.stringify(m.hs)} tap${m.taps}/<24:${m.s24}/<44:${m.s44} inp<16:${m.inp} tiny${m.tiny} noname${m.noname} ${m.errs.length?'ERR '+m.errs[0]:''} ${m.url}`)})()
