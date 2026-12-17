(() => {
    const selector=document.getElementById('vm-settings-layout');
    const nav=document.querySelector('.vm-settings-navigation');
    const content=document.querySelector('.vm-settings-page .settings-grid');
    if(!selector||!nav||!content)return;
    let layout='tabs';
    const sections=[['resources-section','Ресурсы','fa-sliders'],['disks-section','Диски','fa-hard-drive'],['networks-section','Сеть','fa-network-wired'],['guest-password','Доступ','fa-key'],['guest-safety','Безопасность','fa-shield-halved']].filter(([id])=>document.getElementById(id));
    let selected=sections.some(([id])=>id===location.hash.slice(1))?location.hash.slice(1):sections[0][0];
    for(const[id,label,icon]of sections){
        const section=document.getElementById(id);content.append(section);
        const button=document.createElement('button');button.type='button';button.id='vm-nav-'+id;button.dataset.section=id;
        const glyph=document.createElement('i');glyph.className='fas '+icon;glyph.setAttribute('aria-hidden','true');button.append(glyph,document.createTextNode(label));
        button.addEventListener('click',()=>{selected=id;history.replaceState(null,'','#'+id);render();if(layout==='form')section.scrollIntoView({behavior:'smooth',block:'start'});});
        nav.insertBefore(button,nav.querySelector('.vm-console-link'));
    }
    function render(){
        const unified=layout==='form';document.body.dataset.vmSettingsLayout=layout;
        for(const button of selector.querySelectorAll('[data-layout]'))button.setAttribute('aria-pressed',String(button.dataset.layout===layout));
        document.body.dataset.vmSettingsSection=selected;
        nav.setAttribute('role',unified?'navigation':'tablist');
        nav.setAttribute('aria-orientation',layout==='sections'?'vertical':'horizontal');
        for(const[id]of sections){
            const section=document.getElementById(id);const button=document.getElementById('vm-nav-'+id);section.hidden=!unified&&id!==selected;
            button.setAttribute('role',unified?'button':'tab');button.setAttribute('aria-controls',id);button.setAttribute('aria-selected',String(id===selected));button.tabIndex=unified||id===selected?0:-1;
            section.setAttribute('aria-labelledby',button.id);section.setAttribute('role',unified?'region':'tabpanel');
        }
    }
    try{const saved=localStorage.getItem('homevlad-vm-settings-layout');if(['tabs','sections','form'].includes(saved))layout=saved;}catch{}
    for(const button of selector.querySelectorAll('[data-layout]'))button.addEventListener('click',()=>{layout=button.dataset.layout;try{localStorage.setItem('homevlad-vm-settings-layout',layout);}catch{}render();});
    nav.addEventListener('keydown',event=>{
        if(!['ArrowRight','ArrowLeft','ArrowUp','ArrowDown','Home','End'].includes(event.key)||layout==='form')return;
        const buttons=[...nav.querySelectorAll('button')];let index=buttons.indexOf(document.activeElement);if(index<0)return;
        event.preventDefault();index=event.key==='Home'?0:event.key==='End'?buttons.length-1:(index+(['ArrowRight','ArrowDown'].includes(event.key)?1:-1)+buttons.length)%buttons.length;
        buttons[index].click();buttons[index].focus();
    });
    addEventListener('hashchange',()=>{const id=location.hash.slice(1);if(sections.some(([key])=>key===id)){selected=id;render();}});
    document.body.classList.add('vm-settings-enhanced');render();
})();
