/* =====================================================================
   OpticFlow UI — shared behaviour for the static HTML handoff.
   In the Laravel + React build this file maps to:
     - layout()      → resources/js/Layouts/AppLayout.jsx (Sidebar + Topbar)
     - modals/tabs   → <Modal>, <Tabs> components (state in React, not the DOM)
     - toast()       → a ToastProvider fed by Inertia flash messages
   Nothing here talks to a server; every "save" is a visual demo only.
   ===================================================================== */
(function(){
const ICONS={
 dash:'M3 3h7v9H3zM14 3h7v5h-7zM14 12h7v9h-7zM3 16h7v5H3z',pos:'M4 4h16v11H4zM8 20h8M12 15v5',
 users:'M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2M9 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8zM22 21v-2a4 4 0 0 0-3-3.9M16 3.1a4 4 0 0 1 0 7.8',
 eye:'M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12zM12 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6z',
 lab:'M9 3h6M10 3v6L4.5 19a1.5 1.5 0 0 0 1.3 2h12.4a1.5 1.5 0 0 0 1.3-2L14 9V3M7 15h10',
 cal:'M3 5h18v16H3zM16 3v4M8 3v4M3 10h18',box:'M21 8l-9-5-9 5 9 5 9-5zM3 8v8l9 5 9-5V8M12 13v8',
 swap:'M7 7h13l-3-3M17 17H4l3 3',receipt:'M5 3h14v18l-3-2-2 2-2-2-2 2-2-2-3 2zM9 8h6M9 12h6',
 shield:'M12 3l8 3v6c0 5-3.5 8-8 9-4.5-1-8-4-8-9V6zM9 12l2 2 4-4',
 qr:'M3 3h7v7H3zM14 3h7v7h-7zM3 14h7v7H3zM14 14h3v3h-3zM18 18h3v3h-3zM18 14h3M14 18v3',
 chart:'M3 21h18M6 17v-6M11 17V6M16 17v-4M20 17V9',team:'M12 12a4 4 0 1 0 0-8 4 4 0 0 0 0 8zM4 21a8 8 0 0 1 16 0',
 key:'M15 7a4 4 0 1 1-3.9 5H3v3h3v3h3v-3h2.1',
 gear:'M12 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6zM19.4 15a1.7 1.7 0 0 0 .3 1.8l.1.1a2 2 0 1 1-2.8 2.8l-.1-.1a1.7 1.7 0 0 0-2.8 1.2V21a2 2 0 1 1-4 0v-.1a1.7 1.7 0 0 0-2.9-1.2l-.1.1a2 2 0 1 1-2.8-2.8l.1-.1a1.7 1.7 0 0 0-1.2-2.9H3a2 2 0 1 1 0-4h.1a1.7 1.7 0 0 0 1.2-2.9l-.1-.1a2 2 0 1 1 2.8-2.8l.1.1A1.7 1.7 0 0 0 10 3.1V3a2 2 0 1 1 4 0v.1a1.7 1.7 0 0 0 2.9 1.2l.1-.1a2 2 0 1 1 2.8 2.8l-.1.1a1.7 1.7 0 0 0 1.2 2.9H21a2 2 0 1 1 0 4h-.1a1.7 1.7 0 0 0-1.5 1z',
 layers:'M12 2l10 5-10 5L2 7zM2 17l10 5 10-5M2 12l10 5 10-5',plus:'M12 5v14M5 12h14',search:'M11 19a8 8 0 1 0 0-16 8 8 0 0 0 0 16zM21 21l-4.3-4.3',
 menu:'M4 6h16M4 12h16M4 18h16',x:'M18 6L6 18M6 6l12 12',check:'M20 6L9 17l-5-5',logout:'M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4M16 17l5-5-5-5M21 12H9',
 msg:'M21 11.5a8.4 8.4 0 0 1-12.4 7.4L3 21l2.1-5.6A8.4 8.4 0 1 1 21 11.5z',next:'M15 18l-6-6 6-6',prev:'M9 18l6-6-6-6',
 refresh:'M21 12a9 9 0 1 1-3-6.7L21 8M21 3v5h-5',ret:'M9 14L4 9l5-5M4 9h11a5 5 0 0 1 0 10h-3',
 bell:'M18 8a6 6 0 1 0-12 0c0 7-3 9-3 9h18s-3-2-3-9M13.7 21a2 2 0 0 1-3.4 0',copy:'M9 9h11v11H9zM5 15H4V4h11v1',
 clock:'M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18zM12 7v5l3 2',edit:'M4 20h4L19 9l-4-4L4 16zM14 6l4 4',trash:'M4 7h16M10 11v6M14 11v6M6 7l1 13h10l1-13M9 7V4h6v3',
 print:'M6 9V3h12v6M6 18H4v-7h16v7h-2M8 14h8v7H8z',download:'M12 3v12M7 10l5 5 5-5M4 21h16',upload:'M12 21V9M7 14l5-5 5 5M4 3h16',
 filter:'M3 5h18l-7 8v6l-4 2v-8z',more:'M12 6h.01M12 12h.01M12 18h.01',info:'M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18zM12 11v6M12 7h.01',
 alert:'M12 3l10 18H2zM12 10v5M12 18h.01',phone:'M5 4h4l2 5-2.5 1.5a11 11 0 0 0 5 5L15 13l5 2v4a2 2 0 0 1-2 2A16 16 0 0 1 3 6a2 2 0 0 1 2-2',
 code:'M8 7l-5 5 5 5M16 7l5 5-5 5',book:'M4 4h10a4 4 0 0 1 4 4v12H8a4 4 0 0 1-4-4zM18 20V8',store:'M3 9l2-5h14l2 5M4 9v11h16V9M3 9h18M9 20v-6h6v6'
};
window.I=(n,c='')=>`<svg class="ico ico-${n} ${c}" viewBox="0 0 24 24" aria-hidden="true"><path d="${ICONS[n]||''}"/></svg>`;

const NAV=[
 ['التشغيل',[['dashboard','نظرة عامة','dash','dashboard.html'],['pos','نقطة البيع','pos','pos.html'],['ready','جاهز لاختيار النظارة','eye','ready.html',3],['orders','طلبات النظارات','lab','orders.html',3],['appointments','مواعيد الفحص','cal','appointments.html',6]]],
 ['العيادة',[['customers','العملاء','users','customers.html'],['exams','فحص النظر','eye','exams.html']]],
 ['المخزون',[['inventory','الأصناف والأرصدة','box','inventory.html'],['purchases','فواتير الشراء','download','purchases.html'],['suppliers','الموردون','users','purchases.html#sup'],['transfers','التحويلات','swap','transfers.html']]],
 ['المالية',[['invoices','الفواتير والمرتجعات','receipt','invoices.html'],['insurance','التأمين','shield','insurance.html'],['zatca','زاتكا','qr','zatca.html',2],['reports','التقارير','chart','reports.html'],['cost-reports','التكاليف والأرباح','chart','cost-reports.html']]],
 ['الإدارة',[['team','الموظفون','team','team.html'],['roles','الأدوار والصلاحيات','key','roles.html'],['settings','إعدادات المحل','gear','settings.html']]]
];
/* Super Admin (platform owner) — a separate app area: admin.opticflow.sa. Shops never see this menu. */
const ADMIN_NAV=[
 ['المنصة',[['admin','لوحة المنصة','dash','admin.html'],['admin-tenants','المحلات المشتركة','store','admin-tenants.html'],['admin-billing','الاشتراكات والمدفوعات','receipt','admin-billing.html',2],['admin-plans','الباقات والأسعار','layers','admin-plans.html']]],
 ['التشغيل',[['admin-support','الدعم الفني','msg','admin-support.html',4],['admin-health','حالة الأنظمة','chart','admin-health.html']]],
 ['الإعدادات',[['admin-settings','إعدادات المنصة','gear','admin-settings.html'],['admin-team','فريق المنصة','key','admin-team.html']]]
];

function layout(){
 const page=document.body.dataset.page, admin=document.body.dataset.area==='admin';
 if(admin)document.documentElement.style.setProperty('--brand','#2B3A55');
 const rail=document.getElementById('rail'), top=document.getElementById('topbar');
 const nav=(admin?ADMIN_NAV:NAV).map(([g,items])=>`<div class="grp">${g}</div>`+items.map(([id,l,ic,href,c])=>`<a class="${page===id||(document.body.dataset.parent===id)?'on':''}" href="${href}">${I(ic)}<span>${l}</span>${c?`<span class="count">${c}</span>`:''}</a>`).join('')).join('');
 if(rail){
  rail.className='rail';rail.setAttribute('aria-label','القائمة الرئيسية');
  rail.innerHTML=admin
   ?`<div class="tenant"><div class="logo">OF</div><div><b>OpticFlow</b><small>إدارة المنصة · Super Admin</small></div></div>
    <nav class="nav">${nav}</nav>
    <div class="rail-foot"><div class="plan"><span>البيئة</span><span class="pill ok">الإنتاج</span></div><a class="btn ghost sm" href="admin-login.html">${I('logout')} تسجيل الخروج</a></div>`
   :`<div class="tenant"><div class="logo">ن</div><div><b>نظارات النخبة</b><small>مدعوم من OpticFlow</small></div></div>
    <nav class="nav">${nav}</nav>
    <div class="rail-foot"><div class="plan"><span>باقة احترافية</span><span class="num">3/5 فروع</span></div><a class="btn ghost sm" href="login.html">${I('logout')} تسجيل الخروج</a></div>`;
  rail.insertAdjacentHTML('afterend','<div class="scrim" data-nav></div>');
 }
 if(top&&admin){
  top.className='top';
  top.innerHTML=`<button class="icon-btn menu" data-nav aria-label="فتح القائمة">${I('menu')}</button>
   <div class="search"><input type="search" placeholder="ابحث عن محل أو مالك أو فاتورة اشتراك" aria-label="بحث"><span>${I('search')}</span></div>
   <div class="grow"></div>
   <a class="icon-btn" href="admin-support.html" aria-label="تذاكر الدعم">${I('bell')}<span class="dot"></span></a>
   <div class="me"><div class="who"><div style="font-weight:600;font-size:.84rem;line-height:1.2">حازم فوزي</div><div class="muted" style="font-size:.72rem">مالك المنصة</div></div><div class="avatar">ح</div></div>`;
  return;
 }
 if(top){
  top.className='top';
  top.innerHTML=`<button class="icon-btn menu" data-nav aria-label="فتح القائمة">${I('menu')}</button>
   <select class="inp" style="width:auto" aria-label="الفرع الحالي" id="branchSwitch"><option>كل الفروع</option><option selected>فرع العليا · الرياض</option><option>فرع التحلية · جدة</option><option>فرع الخبر</option></select>
   <div class="search"><input type="search" placeholder="ابحث عن عميل أو فاتورة أو طلب  (Ctrl+K)" aria-label="بحث عام"><span>${I('search')}</span></div>
   <div class="grow"></div>
   <button class="icon-btn" aria-label="التنبيهات" data-toast="3 تنبيهات جديدة: طلب متأخر، شهادة زاتكا، مخزون منخفض">${I('bell')}<span class="dot"></span></button>
   <div class="me"><div class="who"><div style="font-weight:600;font-size:.84rem;line-height:1.2">عبدالرحمن السالم</div><div class="muted" style="font-size:.72rem">مالك المحل</div></div><div class="avatar">ع</div></div>`;
 }
}

function toast(m){let w=document.getElementById('toasts');if(!w){w=document.createElement('div');w.id='toasts';document.body.appendChild(w)}const t=document.createElement('div');t.className='toast';t.textContent=m;w.appendChild(t);setTimeout(()=>t.remove(),3200)}
window.toast=toast;

function devFab(){
 if(!document.querySelector('.devnotes'))return;
 const b=document.createElement('button');b.className='btn dev-fab';b.innerHTML=I('code','sm')+' ملاحظات المطوّر';b.setAttribute('aria-pressed','false');
 b.onclick=()=>{const on=document.body.classList.toggle('dev');b.setAttribute('aria-pressed',on);try{localStorage.setItem('of-dev',on?'1':'')}catch(e){}};
 document.body.appendChild(b);
 try{if(localStorage.getItem('of-dev')==='1'){document.body.classList.add('dev');b.setAttribute('aria-pressed','true')}}catch(e){}
}

document.addEventListener('click',e=>{
 const t=e.target;
 const nav=t.closest('[data-nav]'); if(nav){document.querySelector('.shell')?.classList.toggle('nav-open');return}
 const op=t.closest('[data-open]'); if(op){e.preventDefault();const m=document.getElementById(op.dataset.open);if(m){m.hidden=false;m.querySelector('input,select,textarea,button')?.focus()}return}
 const cl=t.closest('[data-close]'); if(cl){cl.closest('.ov').hidden=true;return}
 if(t.classList.contains('ov')){t.hidden=true;return}
 const tb=t.closest('[data-tab]'); if(tb){e.preventDefault();
   // a [data-tab] link outside its tab bar (e.g. "change number") activates the matching tab button
   const g=tb.closest('[data-tabs]')||document.querySelector(`[data-tabs] [data-tab="${tb.dataset.tab}"]`)?.closest('[data-tabs]');if(!g)return;
   const scopeEl=document.querySelector(`[data-tabset="${g.dataset.tabs}"]`)||document;
   g.querySelectorAll('[data-tab]').forEach(x=>x.classList.toggle('on',x.dataset.tab===tb.dataset.tab&&(x===tb||!tb.closest('[data-tabs]'))));
   scopeEl.querySelectorAll(':scope [data-panel]').forEach(p=>p.hidden=p.dataset.panel!==tb.dataset.tab);return}
 const sg=t.closest('.seg button,.chips .chip'); if(sg&&!sg.closest('[data-multi]')){sg.parentElement.querySelectorAll('button').forEach(x=>x.classList.toggle('on',x===sg))}
 else if(sg){sg.classList.toggle('on')}
 /* qty stepper: <div class="qty"><button>+</button><span>1</span><button>−</button></div> */
 const qb=t.closest('.qty button'); if(qb&&!qb.disabled&&!qb.closest('[data-cart]')){const sp=qb.parentElement.querySelector('span');const up=qb.textContent.trim()==='+';const max=+(qb.parentElement.dataset.max||999);sp.textContent=Math.max(+(qb.parentElement.dataset.min||0),Math.min(max,(+sp.textContent||0)+(up?1:-1)));qb.parentElement.dispatchEvent(new Event('qtychange',{bubbles:true}));return}
 /* navigate: data-go="page.html" */
 const gb=t.closest('[data-go]'); if(gb){location.href=gb.dataset.go;return}
 /* one-shot action that changes state: data-done="label" [data-done-class] [data-status="new status|pillclass"] */
 const db=t.closest('[data-done]'); if(db){const row=db.closest('tr,.li,.job,.card,.unit');
   if(db.dataset.status&&row){const [txt,cls]=db.dataset.status.split('|');const st=row.querySelector('[data-st]');if(st)st.innerHTML=`<span class="pill ${cls||''}">${txt}</span>`}
   if(db.dataset.toast)toast(db.dataset.toast);
   db.outerHTML=`<span class="pill ${db.dataset.doneClass||'ok'}">${db.dataset.done}</span>`;return}
 /* remove a row: data-remove */
 const rb=t.closest('[data-remove]'); if(rb){const r=rb.closest('tr,.li,.line');if(r){r.remove();toast(rb.dataset.remove||'حُذف')}return}
 const ts=t.closest('[data-toast]'); if(ts){toast(ts.dataset.toast)}
 const rw=t.closest('tr[data-href]'); if(rw&&!t.closest('a,button,input')){location.href=rw.dataset.href}
});
/* show/hide blocks from a choice: <select data-show="grp"> or seg buttons with data-show-grp="grp" data-val="x"; blocks have data-when="grp:x" */
function applyShow(grp,val){document.querySelectorAll(`[data-when^="${grp}:"]`).forEach(el=>{el.hidden=!el.dataset.when.split(':')[1].split(',').includes(val)})}
document.addEventListener('click',e=>{const b=e.target.closest('[data-show-grp]');if(b)applyShow(b.dataset.showGrp,b.dataset.val)});
document.addEventListener('change',e=>{const t=e.target;
 if(t.matches('select[data-show]'))applyShow(t.dataset.show,t.value);
 if(t.matches('input[type=checkbox][data-show]'))applyShow(t.dataset.show,t.checked?'on':'off');
 if(t.matches('input[type=file]')){const lab=t.closest('label');const n=[...t.files].map(f=>f.name).join('، ');if(lab&&n){const s=lab.querySelector('.file-name')||lab.appendChild(Object.assign(document.createElement('span'),{className:'file-name xs'}));s.textContent=n}toast(t.files.length+' ملف جاهز للرفع')}
});
/* OTP boxes: auto-advance and backspace */
document.addEventListener('input',e=>{const t=e.target;if(t.closest('.otp')&&t.value){const n=t.nextElementSibling;if(n&&n.tagName==='INPUT')n.focus()}});
document.addEventListener('keydown',e=>{const t=e.target;if(e.key==='Backspace'&&t.closest('.otp')&&!t.value){const p=t.previousElementSibling;if(p&&p.tagName==='INPUT')p.focus()}});
document.addEventListener('keydown',e=>{
 if(e.key==='Escape'){document.querySelectorAll('.ov:not([hidden])').forEach(o=>o.hidden=true);document.body.classList.remove('dev')}
 if((e.ctrlKey||e.metaKey)&&e.key.toLowerCase()==='k'){const s=document.querySelector('.top .search input');if(s){e.preventDefault();s.focus()}}
});
document.addEventListener('submit',e=>{e.preventDefault();const f=e.target;if(f.hasAttribute('data-custom'))return;let ok=true;
 f.querySelectorAll('[required]').forEach(i=>{const bad=!i.value.trim()||(i.pattern&&!new RegExp('^(?:'+i.pattern+')$').test(i.value));i.classList.toggle('is-invalid',bad);const h=i.closest('.field')?.querySelector('.help.err');if(h)h.hidden=!bad;if(bad)ok=false});
 toast(ok?(f.dataset.ok||'تم الحفظ'):'راجع الحقول المظللة بالأحمر');
 if(ok&&f.closest('.ov'))f.closest('.ov').hidden=true;
 if(ok&&f.dataset.next)document.querySelector(`[data-tabs] [data-tab="${f.dataset.next}"]`)?.click();
});

/* Static Saudi e-invoice QR look-alike (the real QR is generated server-side from the TLV payload). */
window.fakeQR=el=>{let s=0;const n=25,seed=[...(el.dataset.qr||'x')].reduce((a,c)=>a+c.charCodeAt(0),7);let r='';
 const origins=[[0,0],[n-7,0],[0,n-7]];
 const finder=(x,y)=>{for(const [ox,oy] of origins){const lx=x-ox,ly=y-oy;if(lx>=-1&&lx<=7&&ly>=-1&&ly<=7){if(lx<0||ly<0||lx>6||ly>6)return 0;return (lx===0||lx===6||ly===0||ly===6||(lx>=2&&lx<=4&&ly>=2&&ly<=4))?1:0}}return -1};
 for(let y=0;y<n;y++)for(let x=0;x<n;x++){s=(s*1103515245+seed+x*31+y*17)%2147483647;
  const f=finder(x,y), on=f===-1?s%3===0:f===1;
  if(on)r+=`<rect x="${x}" y="${y}" width="1" height="1"/>`}
 el.innerHTML=`<svg viewBox="-1 -1 ${n+2} ${n+2}" fill="#111" shape-rendering="crispEdges" aria-label="رمز QR للفاتورة">${r}</svg>`};

/* <i data-i="plus"></i> → inline SVG icon. In React use lucide-react with the same names. */
document.querySelectorAll('i[data-i]').forEach(el=>{el.outerHTML=I(el.dataset.i,el.className)});
/* Our own inline Arabic error messages replace the browser's validation bubbles (same as Inertia `errors` in the real app) */
document.querySelectorAll('form').forEach(f=>f.noValidate=true);
layout();devFab();
document.querySelectorAll('[data-qr]').forEach(window.fakeQR);
})();
