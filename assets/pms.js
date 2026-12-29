(() => {
    'use strict';
    const root=document.querySelector('.pms');
    if(!root)return;
    const find=selector=>root.querySelector(selector);
    const importer=find('[data-pm-import]');
    const panel=find('#pm-import');
    importer?.addEventListener('click',()=>{
        panel.hidden=!panel.hidden;
        importer.setAttribute('aria-expanded',String(!panel.hidden));
        if(!panel.hidden)panel.querySelector('input[type=file]').focus();
    });
    const month=find('[data-pm-month]');
    if(month){
        find('[data-pm-load]').hidden=true;
        month.addEventListener('change',()=>month.form.requestSubmit());
    }
    const download=find('.pm-export');
    if(download){
        document.addEventListener('click',e=>{if(!download.contains(e.target)||e.target.closest('a'))download.open=false;});
        download.addEventListener('keydown',e=>{if(e.key==='Escape'){download.open=false;download.querySelector('summary').focus();}});
    }
    const roster=find('[data-pm-roster]');
    if(!roster)return;
    const teams=find('[data-pm-teams]');
    const buttons=[...root.querySelectorAll('[data-pm-view]')];
    const query=find('[data-pm-query]');
    const team=find('[data-pm-team]');
    const entries=[...roster.querySelectorAll('details[data-pm-group]')];
    const searchText=entries.map(e=>e.querySelector('.pm-name').textContent.toLowerCase());
    let mode='teams';
    function filter(){
        const q=query.value.trim().toLowerCase();
        let count=0;
        entries.forEach((e,i)=>{
            const inView=mode==='check'?e.dataset.review==='1':mode===e.dataset.pmGroup;
            e.hidden=!inView||(team.value!==''&&team.value!==e.dataset.team)||!searchText[i].includes(q);
            if(!e.hidden)count++;
        });
        find('[data-pm-count]').textContent=count+(count===1?' entry':' entries');
        find('[data-pm-empty]').hidden=count>0;
    }
    function show(view,group=''){
        mode=view;
        buttons.forEach(b=>b.setAttribute('aria-pressed',String(b.dataset.pmView===view)));
        teams.hidden=view!=='teams';
        roster.hidden=!teams.hidden;
        if(roster.hidden)return;
        root.querySelectorAll('[data-pm-help]').forEach(e=>e.hidden=e.dataset.pmHelp!==view);
        team.hidden=mode==='management';
        team.querySelector('option[value="management"]').hidden=mode!=='check';
        find('[data-pm-prod]').textContent=mode==='management'?'Team score':mode==='check'?'Output / team score':'Productivity';
        query.value='';
        team.value=group;
        for(const e of entries)e.open=false;
        filter();
    }
    buttons.forEach(b=>b.addEventListener('click',()=>show(b.dataset.pmView)));
    root.querySelectorAll('[data-pm-drill]').forEach(b=>b.addEventListener('click',()=>{
        show('staff',b.dataset.pmDrill);
        query.focus({preventScroll:true});
        find('.pm-results').scrollIntoView({block:'start'});
    }));
    query.addEventListener('input',filter);
    team.addEventListener('change',filter);
    const target=entries.find(e=>'#'+e.id===location.hash);
    if(target){
        show(target.dataset.pmGroup);
        target.open=true;
        target.querySelector('summary').focus({preventScroll:true});
        target.scrollIntoView({block:'center'});
    }
})();
