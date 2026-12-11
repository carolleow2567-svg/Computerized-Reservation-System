(()=>{'use strict';
const cfg=window.SEAT_INVENTORY_CONFIG||{},$=id=>document.getElementById(id);
const el={train:$('trainSelect'),schedule:$('scheduleSelect'),from:$('fromSelect'),to:$('toSelect'),cls:$('classSelect'),coach:$('coachSelect'),status:$('statusSelect'),search:$('seatSearch'),tabs:$('coachTabs'),map:$('seatMap'),info:$('seatInfo'),actions:$('seatActions'),table:$('coachTable'),msg:$('inventoryMessage'),route:$('routeNote')};
if(!el.schedule)return;
let seats=[],coaches=[],classes=[],activeCoach=0,selectedSeat=0;
const url=o=>cfg.api+'?'+new URLSearchParams(o);
async function request(u,opt={}){const r=await fetch(u,{credentials:'same-origin',...opt}),d=await r.json();if(!r.ok||!d.success)throw Error(d.message||'Request failed.');return d;}
function message(t,err=false){el.msg.textContent=t||'';el.msg.classList.toggle('is-error',err);}
async function loadStops(){const d=await request(url({action:'options',schedule_id:el.schedule.value}));el.from.replaceChildren();el.to.replaceChildren();d.stops.forEach((s,i)=>{el.from.add(new Option(s.station_name,s.station_id,i===0,i===0));el.to.add(new Option(s.station_name,s.station_id,i===d.stops.length-1,i===d.stops.length-1));});classes=d.classes||[];const old=el.cls.value;el.cls.replaceChildren(new Option('All classes',''));classes.forEach(c=>el.cls.add(new Option(c,c)));if(classes.includes(old))el.cls.value=old;const oldCoach=el.coach.value;el.coach.replaceChildren(new Option('All coaches',''));(d.coaches||[]).forEach(c=>el.coach.add(new Option(c.coach_code,c.coach_id)));if((d.coaches||[]).some(c=>String(c.coach_id)===oldCoach))el.coach.value=oldCoach;routeLabel();}
function routeLabel(){el.route.textContent='Viewing: '+el.train.selectedOptions[0]?.textContent+' · '+el.schedule.selectedOptions[0]?.textContent+' · '+el.from.selectedOptions[0]?.textContent+' → '+el.to.selectedOptions[0]?.textContent;}
function visibleSeats(){const status=el.status.value,q=el.search.value.trim().toLowerCase();return seats.filter(s=>(!status||s.seat_status===status)&&(!q||s.seat_number.toLowerCase().includes(q)||s.coach_code.toLowerCase().includes(q)));}
function render(){const view=visibleSeats(),counts={total:view.length,available:0,occupied:0,reserved:0,unavailable:0};view.forEach(s=>counts[s.seat_status]++);Object.keys(counts).forEach(k=>$(k).textContent=counts[k]);
el.tabs.replaceChildren();coaches.forEach(c=>{const b=document.createElement('button');b.type='button';b.className='inventory-tab'+(Number(c.coach_id)===activeCoach?' active':'');b.textContent=c.coach_code+' · '+c.class_name;b.onclick=()=>{activeCoach=Number(c.coach_id);selectedSeat=0;render();};el.tabs.append(b);});
el.map.replaceChildren();
const coach=coaches.find(c=>Number(c.coach_id)===activeCoach);
if(coach){
 const rear=document.createElement('div');rear.className='inventory-coach-end';rear.innerHTML='<span>←</span> REAR OF TRAIN';el.map.append(rear);
 const mine=view.filter(s=>Number(s.coach_id)===activeCoach),rows={};
 mine.forEach(s=>{const m=s.seat_number.match(/^(\d+)([A-D])$/i);if(m)(rows[m[1]]??=[]).push(s);});
 Object.keys(rows).sort((a,b)=>Number(a)-Number(b)).forEach(n=>{
  const row=document.createElement('div');row.className='inventory-seat-row';
  ['A','B'].forEach(letter=>{
   const s=rows[n].find(x=>x.seat_number.toUpperCase()===n+letter);
   if(!s){const blank=document.createElement('span');blank.className='inventory-seat-empty';row.append(blank);return;}
   const btn=document.createElement('button');btn.type='button';btn.className='inventory-seat '+s.seat_status+(Number(s.seat_id)===selectedSeat?' selected':'');btn.textContent=s.seat_number;btn.title=s.coach_code+' '+s.seat_number+' — '+s.seat_status;btn.setAttribute('aria-label','Seat '+s.seat_number+', '+s.seat_status);btn.onclick=()=>{selectedSeat=Number(s.seat_id);render();};row.append(btn);
  });
  const aisle=document.createElement('span');aisle.className='inventory-aisle';aisle.textContent=n;aisle.setAttribute('aria-label','Row '+n);row.append(aisle);
  ['C','D'].forEach(letter=>{
   const s=rows[n].find(x=>x.seat_number.toUpperCase()===n+letter);
   if(!s){const blank=document.createElement('span');blank.className='inventory-seat-empty';row.append(blank);return;}
   const btn=document.createElement('button');btn.type='button';btn.className='inventory-seat '+s.seat_status+(Number(s.seat_id)===selectedSeat?' selected':'');btn.textContent=s.seat_number;btn.title=s.coach_code+' '+s.seat_number+' — '+s.seat_status;btn.setAttribute('aria-label','Seat '+s.seat_number+', '+s.seat_status);btn.onclick=()=>{selectedSeat=Number(s.seat_id);render();};row.append(btn);
  });
  el.map.append(row);
 });
 const front=document.createElement('div');front.className='inventory-coach-end';front.innerHTML='FRONT OF TRAIN <span>→</span>';el.map.append(front);
}else el.map.textContent='No coaches available.';
const selected=seats.find(s=>Number(s.seat_id)===selectedSeat);el.info.replaceChildren();el.actions.replaceChildren();if(!selected){el.info.textContent='No seat selected';el.info.classList.add('is-empty');}else{el.info.classList.remove('is-empty');const strong=document.createElement('strong');strong.textContent=selected.coach_code+' · Seat '+selected.seat_number;el.info.append(strong);[['Class',selected.class_name],['Status',selected.seat_status]].forEach(([k,v])=>{const p=document.createElement('p');p.textContent=k+': '+v;el.info.append(p);});if(['occupied','reserved'].includes(selected.seat_status)){const p=document.createElement('p');p.className='inventory-readonly-note';p.textContent='This status is derived from an active booking or seat hold and cannot be changed manually.';el.actions.append(p);}else['available','unavailable'].forEach(st=>{const b=document.createElement('button');b.type='button';b.className=st==='available'?'btn-primary':'btn-deactivate';b.textContent=st==='available'?'Mark available':'Mark unavailable';b.disabled=st===selected.seat_status;b.onclick=()=>updateStatus(selected.seat_id,st);el.actions.append(b);});}
el.table.replaceChildren();if(!coaches.length){const tr=document.createElement('tr'),td=document.createElement('td');td.colSpan=5;td.className='empty';td.textContent='No coaches found.';tr.append(td);el.table.append(tr);}coaches.forEach(c=>{const tr=document.createElement('tr');[c.coach_code,c.class_name,c.total_rows,c.seat_count].forEach(v=>{const td=document.createElement('td');td.textContent=v;tr.append(td);});const td=document.createElement('td'),b=document.createElement('button');b.type='button';b.className='btn-edit';b.textContent='Edit';b.onclick=()=>editCoach(c);td.append(b);tr.append(td);el.table.append(tr);});
}
async function load(){try{message('Loading seat inventory…');const d=await request(url({action:'inventory',schedule_id:el.schedule.value,from_station_id:el.from.value,to_station_id:el.to.value,class_name:el.cls.value,coach_id:el.coach.value}));seats=d.seats;coaches=d.coaches;classes=d.classes||classes;if(!coaches.some(c=>Number(c.coach_id)===activeCoach))activeCoach=Number(coaches[0]?.coach_id||0);if(!seats.some(s=>Number(s.seat_id)===selectedSeat))selectedSeat=0;render();message(seats.length?'':'No seats match the selected filters.');routeLabel();}catch(e){seats=[];coaches=[];render();message(e.message,true);}}
async function post(data){return request(cfg.api,{method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded;charset=UTF-8'},body:new URLSearchParams({...data,csrf_token:cfg.csrfToken})});}
async function updateStatus(id,status){try{const d=await post({action:'update_status',seat_id:id,status});message(d.message);await load();}catch(e){message(e.message,true);}}
function chooseClass(current=''){if(!classes.length){message('No train classes are configured for this train.',true);return null;}const v=prompt('Class ('+classes.join(', ')+'):',current||classes[0]);if(v===null)return null;if(!classes.includes(v.trim())){message('Choose a configured train class.',true);return null;}return v.trim();}
async function addCoach(){const code=prompt('Enter coach code (e.g. G2):');if(code===null||!code.trim())return;const cls=chooseClass();if(!cls)return;const rows=Number(prompt('Number of seat rows (1–20):','12'));if(!Number.isInteger(rows)||rows<1||rows>20){message('Enter a whole number from 1 to 20.',true);return;}try{const d=await post({action:'add_coach',train_id:cfg.trainId,coach_code:code.trim(),class_name:cls,total_rows:rows});message(d.message);await loadStops();await load();}catch(e){message(e.message,true);}}
async function editCoach(c){const code=prompt('Coach code:',c.coach_code);if(code===null||!code.trim())return;const cls=chooseClass(c.class_name);if(!cls)return;try{const d=await post({action:'edit_coach',train_id:cfg.trainId,coach_id:c.coach_id,coach_code:code.trim(),class_name:cls});message(d.message);await loadStops();await load();}catch(e){message(e.message,true);}}
function filterTrain(){const id=el.train.value;let first='';[...el.schedule.options].forEach(o=>{o.hidden=o.dataset.train!==id;if(!o.hidden&&!first)first=o.value;});if(el.schedule.selectedOptions[0]?.hidden)el.schedule.value=first;cfg.trainId=Number(id);}
el.train.addEventListener('change',async()=>{filterTrain();el.coach.value='';activeCoach=0;selectedSeat=0;await loadStops();await load();});
el.schedule.addEventListener('change',async()=>{cfg.trainId=Number(el.schedule.selectedOptions[0].dataset.train);el.coach.value='';activeCoach=0;selectedSeat=0;await loadStops();await load();});
[el.from,el.to,el.cls,el.coach].forEach(x=>x.addEventListener('change',()=>{selectedSeat=0;load();}));el.status.addEventListener('change',render);el.search.addEventListener('input',render);
$('resetFiltersBtn')?.addEventListener('click',()=>{el.cls.value='';el.coach.value='';el.status.value='';el.search.value='';el.from.selectedIndex=0;el.to.selectedIndex=el.to.options.length-1;selectedSeat=0;load();});
$('addCoachBtn')?.addEventListener('click',addCoach);$('addCoachTableBtn')?.addEventListener('click',addCoach);
(async()=>{filterTrain();await loadStops();await load();})();
})();