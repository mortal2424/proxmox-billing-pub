(() => {
    const cells=[...document.querySelectorAll('[data-node-hardware]')];
    if(!cells.length)return;
    const refresh=document.getElementById('node-hardware-refresh');let running=false;
    const positive=value=>Number.isSafeInteger(value)&&value>0?new Intl.NumberFormat('ru-RU').format(value):'—';
    const count=value=>new Intl.NumberFormat('ru-RU').format(value);
    const gib=value=>value>0&&value/1073741824<.01?'менее 0,01 ГиБ':new Intl.NumberFormat('ru-RU',{maximumFractionDigits:2}).format(value/1073741824)+' ГиБ';
    const validBudget=budget=>budget&&['total_cpu','allocated_cpu','available_cpu','total_memory','allocated_memory','available_memory'].every(key=>Number.isSafeInteger(budget[key])&&budget[key]>=0)&&budget.total_cpu>0&&budget.total_memory>0;
    function resetCapacity(row){
        for(const key of ['cpu','memory']){
            row.querySelector('[data-capacity-'+key+'-allocated]').textContent='Выделено: —';
            row.querySelector('[data-capacity-'+key+'-available]').textContent='Для новых ВМ: —';
            row.querySelector('[data-capacity-'+key+']').classList.remove('overallocated');
        }
    }
    function policy(row,enabled){
        if(typeof enabled!=='boolean')return;
        const badge=row.querySelector('[data-node-policy]');badge.classList.toggle('enabled',enabled);
        badge.querySelector('i').className='fas '+(enabled?'fa-circle-check':'fa-circle-pause');
        badge.querySelector('span').textContent='Проверка: '+(enabled?'включена':'выключена');
        row.querySelector('[data-capacity-note]').textContent=enabled?'Остаток без переподписки CPU и RAM.':'Остаток без переподписки справочный: проверка выключена.';
    }
    async function load(cell){
        const row=cell.closest('tr'),state=cell.querySelector('.node-hardware-state'),capacityState=row.querySelector('[data-capacity-state]');
        state.textContent='Получаем конфигурацию…';resetCapacity(row);capacityState.textContent='Получаем выделенные ресурсы…';
        try{
            const response=await fetch('/admin/get_node_hardware.php?id='+encodeURIComponent(cell.dataset.nodeHardware),{headers:{Accept:'application/json'},signal:AbortSignal.timeout(25000)});
            const data=await response.json();policy(row,data.capacity_check_enabled);
            if(!response.ok||data.error)throw new Error('unavailable');
            cell.querySelector('[data-hardware-model]').textContent=typeof data.cpu_model==='string'&&data.cpu_model.trim()?data.cpu_model:'Модель CPU не получена';
            cell.querySelector('[data-hardware-cores]').textContent='Ядер: '+positive(data.cpu_cores)+' · потоков: '+positive(data.cpu_threads);
            cell.querySelector('[data-hardware-memory]').textContent='RAM: '+(Number.isSafeInteger(data.memory_total)&&data.memory_total>0?gib(data.memory_total):'—');
            state.textContent='';cell.title='Проверено '+new Date().toLocaleString('ru-RU');policy(row,data.capacity_check_enabled);
            if(validBudget(data.capacity)){
                const b=data.capacity;
                row.querySelector('[data-capacity-cpu-allocated]').textContent='Выделено: '+count(b.allocated_cpu)+' из '+count(b.total_cpu)+' vCPU';
                row.querySelector('[data-capacity-cpu-available]').textContent='Для новых ВМ: '+count(b.available_cpu)+' vCPU';
                row.querySelector('[data-capacity-memory-allocated]').textContent='Выделено: '+gib(b.allocated_memory)+' из '+gib(b.total_memory);
                row.querySelector('[data-capacity-memory-available]').textContent='Для новых ВМ: '+gib(b.available_memory);
                row.querySelector('[data-capacity-cpu]').classList.toggle('overallocated',b.allocated_cpu>b.total_cpu);
                row.querySelector('[data-capacity-memory]').classList.toggle('overallocated',b.allocated_memory>b.total_memory);
                row.querySelector('[data-capacity-memory]').title='Остаток учитывает выделенную гостям RAM и текущую свободную память хоста.';
                capacityState.textContent='';
            }else capacityState.textContent='Выделенные ресурсы недоступны. Повторите обновление.';
        }catch{state.textContent='Конфигурация недоступна. Повторите обновление.';capacityState.textContent='Выделенные ресурсы недоступны. Повторите обновление.';}
    }
    async function update(){
        if(running)return;running=true;if(refresh){refresh.disabled=true;refresh.setAttribute('aria-busy','true');}
        let index=0;async function worker(){while(index<cells.length){const cell=cells[index++];await load(cell);}}
        await Promise.all(Array.from({length:Math.min(3,cells.length)},worker));
        running=false;if(refresh){refresh.disabled=false;refresh.removeAttribute('aria-busy');}
    }
    refresh?.addEventListener('click',update);update();
})();
