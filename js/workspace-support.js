(() => {
    const page=document.querySelector('.workspace.support-page');if(!page)return;
    for(const input of page.querySelectorAll('input[type="file"]')){
        const list=document.createElement('span');list.className='support-file-list';list.setAttribute('aria-live','polite');input.after(list);
        input.addEventListener('change',()=>{const files=[...input.files];const large=files.some(file=>file.size>5*1024*1024);input.setCustomValidity(large?'Размер каждого файла должен быть не более 5 МБ.':'');list.textContent=files.map(file=>file.name+' · '+(file.size/1024/1024).toLocaleString('ru-RU',{maximumFractionDigits:2})+' МБ').join('\n');if(large)input.reportValidity();});
    }
    for(const input of page.querySelectorAll('textarea[maxlength]')){
        const count=document.createElement('small');count.className='support-character-count';input.after(count);const update=()=>{count.textContent=Array.from(input.value).length+' / '+input.maxLength;};input.addEventListener('input',update);update();
    }
    for(const form of page.querySelectorAll('form[method="post"]'))form.addEventListener('submit',event=>{if(form.dataset.submitting){event.preventDefault();return;}form.dataset.submitting='true';event.submitter?.setAttribute('aria-busy','true');});
})();
