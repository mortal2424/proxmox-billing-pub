(() => {
    const cells=[...document.querySelectorAll('[data-node-hardware]')];
    if(!cells.length)return;
    const refresh=document.getElementById('node-hardware-refresh');let running=false;
    const number=value=>Number.isSafeInteger(value)&&value>0?new Intl.NumberFormat('ru-RU').format(value):'—';
    async function load(cell){
        const state=cell.querySelector('.node-hardware-state');state.textContent='Получаем конфигурацию…';
        try{
            const response=await fetch('/admin/get_node_hardware.php?id='+encodeURIComponent(cell.dataset.nodeHardware),{headers:{Accept:'application/json'},signal:AbortSignal.timeout(15000)});
            if(!response.ok)throw new Error('unavailable');const data=await response.json();
            if(data.error)throw new Error('unavailable');
            cell.querySelector('[data-hardware-model]').textContent=typeof data.cpu_model==='string'&&data.cpu_model.trim()?data.cpu_model:'Модель CPU не получена';
            cell.querySelector('[data-hardware-cores]').textContent='Ядер: '+number(data.cpu_cores)+' · потоков: '+number(data.cpu_threads);
            cell.querySelector('[data-hardware-memory]').textContent='RAM: '+(Number.isSafeInteger(data.memory_total)&&data.memory_total>0?new Intl.NumberFormat('ru-RU',{maximumFractionDigits:2}).format(data.memory_total/1073741824)+' ГиБ':'—');
            state.textContent='';cell.title='Проверено '+new Date().toLocaleString('ru-RU');
        }catch{state.textContent='Конфигурация недоступна. Повторите обновление.';}
    }
    async function update(){
        if(running)return;running=true;if(refresh){refresh.disabled=true;refresh.setAttribute('aria-busy','true');}
        let index=0;async function worker(){while(index<cells.length){const cell=cells[index++];await load(cell);}}
        await Promise.all(Array.from({length:Math.min(3,cells.length)},worker));
        running=false;if(refresh){refresh.disabled=false;refresh.removeAttribute('aria-busy');}
    }
    refresh?.addEventListener('click',update);update();
})();
