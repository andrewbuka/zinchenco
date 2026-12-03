(() => {
  const config=window.MAE_ADMIN;
  const button=document.getElementById('mae-refresh');
  if(!config||!button)return;
  let loading=false;
  async function refresh(){
    if(loading)return;loading=true;button.disabled=true;
    try{
      const response=await fetch(config.url,{credentials:'same-origin',cache:'no-store',headers:{'X-WP-Nonce':config.nonce}});
      if(!response.ok)throw new Error('request failed');
      const data=await response.json(), s=data.stats;
      const values={total:s.total,finished:s.finished,started:s.started,not_started:s.not_started,turnout:s.turnout+'%',votes:s.votes,
        'nomination-1':s.nominations[1],'nomination-2':s.nominations[2],'nomination-3':s.nominations[3]};
      document.querySelectorAll('[data-mae-stat]').forEach(node=>{node.textContent=values[node.dataset.maeStat];});
      document.getElementById('mae-turnout-bar').style.width=s.turnout+'%';
      document.getElementById('mae-updated').textContent='Обновлено: '+data.updated_at;
      document.getElementById('mae-integrity').textContent=s.integrity_ok?'Проверка пройдена':'Обнаружено расхождение';
      document.getElementById('mae-stat-error').hidden=true;
    }catch{document.getElementById('mae-stat-error').hidden=false;}
    finally{loading=false;button.disabled=false;}
  }
  button.addEventListener('click',refresh);
  setInterval(refresh,15000);
})();
