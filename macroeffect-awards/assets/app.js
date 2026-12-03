(() => {
  'use strict';
  const app = document.getElementById('mae-app');
  const screen = document.getElementById('mae-screen');
  const api = (window.MAE2026_CONFIG?.api || '').replace(/\/$/, '');
  let state = null;
  let selected = [];
  let query = '';
  let surname = '';
  let busy = false;
  const esc = value => String(value ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
  const norm = value => String(value || '').normalize('NFC').toLocaleLowerCase('ru').replace(/ё/g,'е').replace(/[‐‑‒–—−]/g,'-').replace(/\s+/g,' ').trim();
  const personName = p => p.name || [p.first_name,p.last_name].filter(Boolean).join(' ');
  const icon = kind => ({
    atom:'<svg viewBox="0 0 100 100" fill="none"><ellipse cx="50" cy="50" rx="40" ry="17"/><ellipse cx="50" cy="50" rx="40" ry="17" transform="rotate(60 50 50)"/><ellipse cx="50" cy="50" rx="40" ry="17" transform="rotate(120 50 50)"/><circle cx="50" cy="50" r="8" fill="currentColor"/></svg>',
    harmony:'<svg viewBox="0 0 100 100" fill="none"><circle cx="35" cy="39" r="18"/><circle cx="65" cy="39" r="18"/><path d="M22 64c8-13 20-16 28-8 8-8 20-5 28 8M25 72c11 9 39 15 50 0"/></svg>',
    crystal:'<svg viewBox="0 0 100 100" fill="none"><path d="M50 7 82 34 71 77 50 93 29 77 18 34 50 7Z"/><path d="M18 34h64M50 7 39 34l11 59 11-59L50 7ZM29 77l10-43m32 43L61 34"/></svg>'
  })[kind] || '';
  const errorBox = message => '<p class="mae-error" role="alert">'+esc(message)+'</p>';
  const notice = message => {
    let node = document.querySelector('.mae-toast');
    if (!node) { node=document.createElement('div'); node.className='mae-toast'; node.setAttribute('role','status'); app.append(node); }
    node.textContent=message;
    clearTimeout(node.timer);
    node.timer=setTimeout(()=>node.remove(),3800);
  };
  async function request(path, method='GET', body=null) {
    const options={method,credentials:'same-origin',cache:'no-store',headers:{'Accept':'application/json'}};
    if (method!=='GET') {
      options.headers['Content-Type']='application/json';
      options.headers['X-Macro-CSRF']=state?.csrf || '';
      options.body=JSON.stringify(body || {});
    }
    let response;
    try { response=await fetch(api+path,options); }
    catch { throw new Error('Нет соединения с сервером. Проверьте интернет и попробуйте ещё раз.'); }
    let data;
    try { data=await response.json(); }
    catch { throw new Error('Сервер временно недоступен. Попробуйте ещё раз.'); }
    if (!response.ok) throw new Error(data.message || 'Не удалось выполнить запрос.');
    return data;
  }
  function localKey() { return state?.person ? 'mae2026:'+state.person.id+':'+state.stage : null; }
  function loadDraft() {
    selected=[];
    try {
      const saved=JSON.parse(localStorage.getItem(localKey()) || '[]');
      if(Array.isArray(saved)) selected=saved.filter(id=>Number.isInteger(id) && state.people.some(p=>p.id===id) && id!==state.person.id).slice(0,3);
    } catch {}
  }
  function saveDraft() { try { localStorage.setItem(localKey(),JSON.stringify(selected)); } catch {} }
  function clearDraft(stage=state?.stage) { try { localStorage.removeItem('mae2026:'+state.person.id+':'+stage); } catch {} }
  function render() {
    app.classList.toggle('mae-no-motion', state?.animations===false);
    if(state?.deadline_short)document.getElementById('mae-deadline-short').textContent=state.deadline_short;
    if (!state || state.kind==='welcome') return renderWelcome();
    if (state.kind==='closed') return renderClosed();
    if (state.kind==='already') return renderAlready();
    if (state.kind==='done') return renderDone();
    if (state.kind==='voting') return renderVote();
  }
  function renderWelcome(message='') {
    screen.innerHTML='<section class="mae-panel mae-welcome">'+
      '<p class="mae-kicker">Ваш выбор имеет значение</p>'+
      '<h1>Дорогие коллеги!</h1>'+
      '<p>Настоящая ценность института определяется не только научными достижениями, открытиями и разработками, но и людьми, которые стоят за ними.</p>'+
      '<p>Премия „МАКРОЭФФЕКТ — 2026“ — это возможность сказать коллегам спасибо за их профессионализм, человечность и вдохновение.</p>'+
      '<p>Предлагаем вам выбрать сотрудников, которые, по вашему мнению, достойны особого признания в трёх номинациях.</p>'+
      '<form id="mae-login"><label for="mae-surname">Введите вашу фамилию</label><input id="mae-surname" name="surname" autocomplete="family-name" placeholder="Ваша фамилия" required maxlength="100" value="'+esc(surname)+'"><button class="mae-primary" type="submit">Перейти к голосованию <span aria-hidden="true">→</span></button></form>'+
      '<p class="mae-fine">Три номинации. Девять голосов. Ваш выбор имеет значение.</p>'+
      '<p class="mae-deadline">Голосование открыто до '+esc(state?.deadline_label || '25 декабря 2026 года включительно')+'.<br>Результаты будут объявлены 28 декабря на новогоднем корпоративе института.</p>'+
      (message?errorBox(message):'')+'</section>';
    document.getElementById('mae-login').addEventListener('submit',async e=>{
      e.preventDefault(); if(busy)return;
      surname=e.target.surname.value; busy=true;
      const button=e.target.querySelector('button'); button.disabled=true;
      try {
        const result=await request('/login','POST',{surname});
        if(result.kind==='multiple') return renderMultiple(result.options);
        state=result; if(state.kind==='voting')loadDraft(); render();
      } catch(err) { renderWelcome(err.message); }
      finally { busy=false; }
    });
  }
  function renderMultiple(options) {
    screen.innerHTML='<section class="mae-panel"><p class="mae-kicker">Уточните выбор</p><h1>Найдено несколько сотрудников</h1><p>Выберите себя по имени, должности и подразделению.</p><div class="mae-options">'+options.map(p=>
      '<button class="mae-option" type="button" data-id="'+p.id+'"><strong>'+esc(p.name)+' '+esc(p.patronymic)+'</strong><span>'+esc(p.position)+'</span><small>'+esc(p.department)+'</small></button>'
    ).join('')+'</div><button class="mae-text-button" id="mae-back">Изменить фамилию</button><div id="mae-option-error"></div></section>';
    document.getElementById('mae-back').onclick=()=>renderWelcome();
    screen.querySelectorAll('.mae-option').forEach(button=>button.onclick=async()=>{
      if(busy)return; busy=true;
      try { state=await request('/login','POST',{surname,employee_id:Number(button.dataset.id)}); if(state.kind==='voting')loadDraft(); render(); }
      catch(err){document.getElementById('mae-option-error').innerHTML=errorBox(err.message);}
      finally {busy=false;}
    });
  }
  function renderClosed() {
    const paused=state.voting_state==='paused';
    screen.innerHTML='<section class="mae-panel mae-center"><p class="mae-kicker">'+(paused?'Пауза':'Приём голосов завершён')+'</p>'+
      '<h1>'+(paused?'ГОЛОСОВАНИЕ ПРИОСТАНОВЛЕНО':'ГОЛОСОВАНИЕ ЗАВЕРШЕНО')+'</h1>'+
      '<p>'+(paused?'Голосование временно приостановлено организатором. Пожалуйста, зайдите позже.':'Спасибо всем сотрудникам, принявшим участие в премии „МАКРОЭФФЕКТ — 2026“. Имена победителей будут объявлены 28 декабря на новогоднем корпоративе Института микробиологии НАН Беларуси.')+'</p></section>';
  }
  function renderAlready() {
    screen.innerHTML='<section class="mae-panel mae-center mae-done"><div class="mae-success-mark" aria-hidden="true">✓</div><h1>ГОЛОСОВАНИЕ ЗАВЕРШЕНО</h1>'+
      '<p><strong>'+esc(state.person.name)+', вы уже приняли участие в голосовании.</strong></p>'+
      '<p>Спасибо за ваш выбор!</p><p>Результаты премии „МАКРОЭФФЕКТ — 2026“ будут объявлены 28 декабря на новогоднем корпоративе Института микробиологии НАН Беларуси.</p></section>';
  }
  function renderDone() {
    const name=esc(state.person?.name || 'Коллеги');
    screen.innerHTML='<section class="mae-panel mae-center mae-done"><p class="mae-kicker">Все три этапа пройдены</p><div class="mae-success-mark" aria-hidden="true">✓</div><h1>ГОЛОСОВАНИЕ ЗАВЕРШЕНО</h1>'+
      '<p><strong>'+name+', спасибо за участие в голосовании!</strong></p>'+
      '<p>Ваши голоса успешно приняты и учтены. Вы сделали свой выбор во всех трёх номинациях премии „МАКРОЭФФЕКТ — 2026“.</p>'+
      '<p>Спасибо, что помогаете отметить людей, которые делают наш коллектив особенным.</p>'+
      '<ul class="mae-done-list"><li>✓ Катализатор года — голос принят</li><li>✓ Благоприятная среда — голос принят</li><li>✓ Золотой фонд института — голос принят</li></ul>'+
      '<div class="mae-big-date">28 ДЕКАБРЯ 2026</div>'+
      '<p>Результаты голосования будут объявлены на новогоднем корпоративе Института микробиологии Национальной академии наук Беларуси.</p>'+
      '<p class="mae-motto">До встречи на церемонии награждения!</p></section>';
  }
  function renderVote() {
    const stage=state.stage, nom=state.nominations[stage];
    screen.innerHTML='<section class="mae-vote">'+
      '<div class="mae-vote-top"><span>МАКРОЭФФЕКТ — 2026</span><span>'+esc(state.person.name)+'</span></div>'+
      '<div class="mae-progress">'+[1,2,3].map(n=>'<div class="'+(n<stage?'is-done':n===stage?'is-current':'')+'"><b>'+(n<stage?'✓':'0'+n)+'</b><span>'+esc(state.nominations[n].title)+'</span></div>').join('')+'</div>'+
      '<div class="mae-nomination-head"><div class="mae-nomination-icon">'+icon(nom.symbol)+'</div><p class="mae-kicker">Номинация 0'+stage+' / 03</p><h1>'+esc(nom.title)+'</h1><h2>'+esc(nom.subtitle)+'</h2></div>'+
      '<div class="mae-description">'+nom.paragraphs.map(p=>'<p>'+esc(p)+'</p>').join('')+'<p class="mae-question">'+esc(nom.question)+'</p><p class="mae-instruction">Выберите трёх сотрудников, достойных этой награды.</p></div>'+
      '<div class="mae-people-head"><div><p class="mae-kicker">Ваши коллеги</p><h2>Выберите троих</h2></div><label class="mae-search"><span class="mae-sr">Поиск сотрудников</span><input id="mae-search" type="search" placeholder="Имя, фамилия, должность или отдел" value="'+esc(query)+'"><button type="button" id="mae-clear-search" aria-label="Очистить поиск">×</button></label></div>'+
      '<div class="mae-grid" id="mae-grid"></div><div class="mae-sticky" id="mae-sticky"></div></section>';
    document.getElementById('mae-search').addEventListener('input',e=>{query=e.target.value; renderCards();});
    document.getElementById('mae-clear-search').onclick=()=>{query=''; const input=document.getElementById('mae-search');input.value='';input.focus();renderCards();};
    renderCards(); renderSticky();
  }
  function renderCards() {
    const people=state.people.filter(p=>norm([p.name,p.position,p.department].join(' ')).includes(norm(query)));
    const grid=document.getElementById('mae-grid');
    grid.innerHTML=people.length?people.map(p=>{
      const self=p.id===state.person.id, chosen=selected.includes(p.id), blocked=selected.length===3&&!chosen&&!self;
      return '<button type="button" class="mae-person '+(chosen?'is-selected ':'')+(self?'is-self':'')+'" data-id="'+p.id+'" aria-pressed="'+chosen+'" '+(blocked?'disabled':'')+'>'+
        '<span class="mae-person-mark">'+(chosen?'✓':self?'—':'+')+'</span><strong>'+esc(p.name)+'</strong><span>'+esc(p.position)+'</span><small>'+esc(p.department)+'</small>'+(self?'<em>Это вы</em>':'')+'</button>';
    }).join(''):'<p class="mae-empty">Сотрудники не найдены. Попробуйте изменить поисковый запрос.</p>';
    grid.querySelectorAll('.mae-person').forEach(button=>button.onclick=()=>{
      const id=Number(button.dataset.id);
      if(id===state.person.id){notice('В этой премии мы голосуем за коллег');return;}
      if(selected.includes(id))selected=selected.filter(x=>x!==id);
      else if(selected.length<3)selected.push(id);
      else {notice('Можно выбрать только трёх сотрудников');return;}
      saveDraft();renderCards();renderSticky();
    });
  }
  function renderSticky() {
    const box=document.getElementById('mae-sticky');
    box.innerHTML='<div class="mae-selection"><div><strong>Выбрано '+selected.length+' из 3</strong><div class="mae-segments">'+[0,1,2].map(n=>'<i class="'+(n<selected.length?'filled':'')+'"></i>').join('')+'</div></div><div class="mae-chips">'+selected.map(id=>{
      const person=state.people.find(p=>p.id===id);return '<button type="button" data-remove="'+id+'" aria-label="Убрать '+esc(person.name)+'">'+esc(person.name)+' ×</button>';
    }).join('')+'</div></div><button type="button" class="mae-primary" id="mae-confirm" '+(selected.length===3?'':'disabled')+'>Проголосовать в этой номинации</button>';
    box.querySelectorAll('[data-remove]').forEach(button=>button.onclick=()=>{selected=selected.filter(id=>id!==Number(button.dataset.remove));saveDraft();renderCards();renderSticky();});
    document.getElementById('mae-confirm').onclick=showConfirm;
  }
  function showConfirm() {
    if(selected.length!==3)return;
    const overlay=document.createElement('div');overlay.className='mae-modal-backdrop';
    overlay.innerHTML='<div class="mae-modal" role="dialog" aria-modal="true" aria-labelledby="mae-modal-title"><p class="mae-kicker">'+esc(state.nominations[state.stage].title)+'</p><h2 id="mae-modal-title">Подтвердите ваш выбор</h2><ul>'+selected.map(id=>{const p=state.people.find(x=>x.id===id);return '<li><strong>'+esc(p.name)+'</strong><span>'+esc(p.position)+'</span></li>';}).join('')+'</ul><p>После подтверждения изменить выбор в этой номинации будет нельзя.</p><div class="mae-modal-actions"><button type="button" class="mae-secondary" id="mae-cancel">Вернуться к выбору</button><button type="button" class="mae-primary" id="mae-send">Подтвердить голосование</button></div><div id="mae-modal-error"></div></div>';
    app.append(overlay);
    const cancel=()=>overlay.remove();
    overlay.addEventListener('click',e=>{if(e.target===overlay&&!busy)cancel();});
    overlay.addEventListener('keydown',e=>{if(e.key==='Escape'&&!busy)cancel();});
    overlay.querySelector('#mae-cancel').onclick=cancel;
    const send=overlay.querySelector('#mae-send');send.focus();
    send.onclick=async()=>{
      if(busy)return;busy=true;send.disabled=true;
      const oldStage=state.stage;
      try {
        const result=await request('/vote','POST',{stage:oldStage,choices:selected});
        clearDraft(oldStage);
        if(result.kind==='done')for(let n=1;n<=3;n++)clearDraft(n);
        state=result;selected=[];query='';overlay.remove();render();
        window.scrollTo({top:0,behavior:'smooth'});
      } catch(err) {
        overlay.querySelector('#mae-modal-error').innerHTML=errorBox(err.message);
        send.disabled=false;
      } finally {busy=false;}
    };
  }
  async function start() {
    try {state=await request('/state');if(state.kind==='voting')loadDraft();render();}
    catch(err){screen.innerHTML='<section class="mae-panel">'+errorBox(err.message)+'<button class="mae-primary" id="mae-retry">Повторить</button></section>';document.getElementById('mae-retry').onclick=start;}
  }
  start();
})();
