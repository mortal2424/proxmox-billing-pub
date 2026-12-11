(() => {
    const tabs=[...document.querySelectorAll('[data-as-tab]')];
    if(!tabs.length) return;
    const panels=[...document.querySelectorAll('.as-panel')];
    function select(key,focus=false){
        const active=tabs.find(tab=>tab.dataset.asTab===key)||tabs[0];
        tabs.forEach(tab=>{const selected=tab===active;tab.setAttribute('aria-selected',String(selected));tab.tabIndex=selected?0:-1;});
        panels.forEach(panel=>{panel.hidden=panel.id!==active.getAttribute('aria-controls');});
        if(focus) active.focus();
    }
    tabs.forEach((tab,index)=>{
        tab.addEventListener('click',()=>{select(tab.dataset.asTab);history.replaceState(null,'','#'+tab.dataset.asTab);});
        tab.addEventListener('keydown',event=>{
            let next;
            if(event.key==='ArrowRight')next=(index+1)%tabs.length;
            if(event.key==='ArrowLeft')next=(index-1+tabs.length)%tabs.length;
            if(event.key==='Home')next=0;
            if(event.key==='End')next=tabs.length-1;
            if(next!==undefined){event.preventDefault();select(tabs[next].dataset.asTab,true);history.replaceState(null,'','#'+tabs[next].dataset.asTab);}
        });
    });
    select(location.hash.slice(1));window.addEventListener('hashchange',()=>select(location.hash.slice(1)));
    const password=document.getElementById('as-new-password'),confirmPassword=document.getElementById('as-confirm-password');
    function validatePassword(){confirmPassword.setCustomValidity(confirmPassword.value && password.value!==confirmPassword.value?'Пароли не совпадают':'');}
    password.addEventListener('input',validatePassword);confirmPassword.addEventListener('input',validatePassword);
    document.querySelectorAll('[data-as-reveal]').forEach(button=>button.addEventListener('click',()=>{const input=button.previousElementSibling;const visible=input.type==='password';input.type=visible?'text':'password';button.setAttribute('aria-pressed',String(visible));button.setAttribute('aria-label',visible?'Скрыть пароль':'Показать пароль');button.querySelector('i').className=visible?'far fa-eye-slash':'far fa-eye';}));
    const file=document.getElementById('as-avatar-input'),preview=document.getElementById('as-avatar-preview'),error=document.getElementById('as-avatar-error'),remove=document.getElementById('as-avatar-remove');let objectUrl;
    function clearUrl(){if(objectUrl){URL.revokeObjectURL(objectUrl);objectUrl=undefined;}}
    file.addEventListener('change',()=>{
        const selected=file.files[0];if(!selected)return;
        if(!['image/jpeg','image/png','image/gif','image/webp'].includes(selected.type)||selected.size>5*1024*1024){error.textContent='Выберите JPG, PNG, GIF или WebP размером до 5 МБ.';error.hidden=false;file.value='';return;}
        error.hidden=true;remove.value='0';clearUrl();objectUrl=URL.createObjectURL(selected);const image=new Image();image.alt='Предпросмотр аватара';image.src=objectUrl;preview.replaceChildren(image);
    });
    document.getElementById('as-remove-avatar').addEventListener('click',()=>{clearUrl();file.value='';remove.value='1';const initial=document.createElement('span');initial.textContent=preview.dataset.initial;preview.replaceChildren(initial);error.hidden=true;});
    window.addEventListener('pagehide',clearUrl);
})();
