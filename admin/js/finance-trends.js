(() => {
    const root = document.querySelector('#fin-trends');
    if (!root) return;
    const form = root.querySelector('form'), grid = root.querySelector('.ft-grid');
    const status = root.querySelector('[role=status]'), tabs = [...root.querySelectorAll('nav button')];
    const groups = [
        [['cpu','CPU','%'],['ram','RAM','%'],['disk','Локальные диски','%']],
        [['paid_cpu','Платные vCPU','%'],['paid_ram','Платная RAM','%'],['paid_disk','Платные диски','%']],
        [['cpuCost','1 vCPU','₽/ч'],['ramCost','1 ГиБ RAM','₽/ч'],['diskCost','1 ГиБ диска','₽/ч']],
        [['profit','Прибыль за 720 ч','₽'],['margin','Маржа','%'],['cost','Затраты за 720 ч','₽']]
    ];
    const colors = ['#219b85','#5688dc','#a673de'];
    let group = 0, result, request, charts = [];
    const fmt = (n,d=2) => n.toLocaleString('ru-RU',{maximumFractionDigits:d});
    function chart([key,name,unit], color) {
        const card=document.createElement('article');
        const head=document.createElement('small');
        head.textContent=name;
        card.append(head);
        grid.append(card);
        const data=result.points, values=data.map(p=>p[key]).filter(Number.isFinite);
        if (!values.length) {
            const note=document.createElement('p');
            note.textContent=!data.some(p=>p.samples) || group<2 ? 'Нет замеров за период'
                : !result.configured ? 'Заполните затраты ноды за этот период'
                : group===3 && !result.priced ? 'Нет истории выбранного тарифа за этот период'
                : 'Недостаточно данных для расчёта';
            card.append(note);
            return;
        }
        const digits=group===2?6:2;
        const value=document.createElement('strong');
        value.textContent=fmt(values.at(-1),digits)+' '+unit;
        value.title='Последняя точка · '+data.filter(p=>Number.isFinite(p[key])).at(-1).time;
        const canvas=document.createElement('canvas'), tip=document.createElement('output');
        canvas.tabIndex=0;
        canvas.setAttribute('aria-label',name+' · '+value.textContent+' · стрелки для просмотра');
        tip.hidden=true;
        card.append(value,canvas,tip);
        let index=-1;
        const ctx=canvas.getContext('2d');
        const low=Math.min(0,...values), high=Math.max(group<2?100:0,...values);
        const top=high===low?high+1:high;
        const tick=n=>fmt(n,digits);
        const when=p=>result.step===900?p.time.slice(11,16):p.time.slice(8,10)+'.'+p.time.slice(5,7)+(result.step===3600?' '+p.time.slice(11,16):'');
        let left,right;
        function draw() {
            const w=canvas.clientWidth,h=canvas.clientHeight, ratio=devicePixelRatio||1;
            if(!w) return;
            canvas.width=Math.round(w*ratio);canvas.height=Math.round(h*ratio);ctx.scale(ratio,ratio);
            const style=getComputedStyle(root);
            ctx.font='11px system-ui';
            const ticks=Array.from({length:5},(_,i)=>low+(top-low)*i/4);
            left=Math.min(w/2,Math.max(...ticks.map(n=>ctx.measureText(tick(n)).width))+9);right=w-6;
            const x=i=>left+(right-left)*i/Math.max(data.length-1,1);
            const y=n=>h-25-(h-36)*(n-low)/(top-low);
            const rule=(a,b,c,d,stroke)=>{
                ctx.strokeStyle=stroke;ctx.beginPath();ctx.moveTo(a,b);ctx.lineTo(c,d);ctx.stroke();
            };
            ctx.fillStyle=style.getPropertyValue('--muted');
            ctx.textAlign='right';
            for(const n of ticks) {
                ctx.fillText(tick(n),left-7,y(n)+4);
                rule(left,y(n),right,y(n),style.getPropertyValue('--line'));
            }
            if(low<0 && top>0) rule(left,y(0),right,y(0),'#e78273');
            if(group<2 && high>100) {
                ctx.setLineDash([3,3]);rule(left,y(100),right,y(100),'#e78273');ctx.setLineDash([]);
            }
            for (const i of [0,Math.floor(data.length/2),data.length-1]) {
                ctx.textAlign=i===0?'left':i===data.length-1?'right':'center';
                ctx.fillText(when(data[i]),x(i),h-5);
                if(data.length<3) break;
            }
            ctx.lineWidth=2;ctx.fillStyle=color;
            data.forEach((p,i)=>{
                if(!Number.isFinite(p[key])) return;
                if(Number.isFinite(data[i-1]?.[key])) rule(x(i-1),y(data[i-1][key]),x(i),y(p[key]),color);
                if(values.length<30 || i===index || (!Number.isFinite(data[i-1]?.[key]) && !Number.isFinite(data[i+1]?.[key]))) {
                    ctx.beginPath();ctx.arc(x(i),y(p[key]),i===index?4:2.7,0,2*Math.PI);ctx.fill();
                }
            });
            tip.hidden=index<0;
            if(index<0) return;
            rule(x(index),10,x(index),h-25,color);
            const p=data[index];
            tip.style[index>data.length/2?'right':'left']='auto';
            tip.style[index>data.length/2?'left':'right']='10px';
            tip.textContent=p.time.slice(0,16)+'\n'+(Number.isFinite(p[key])?fmt(p[key],digits)+' '+unit:'Нет данных')
                +(p.samples?' · замеров '+(key.startsWith('disk')?p.disk_samples:p.samples):'')
                +(group===3 && Number.isFinite(p.price)?'\nЦена '+fmt(p.price)+' ₽':'')
                +(group>=2 && p.manual?' · план':'');
        }
        canvas.onpointermove=e=>{
            const i=Math.round((e.clientX-canvas.getBoundingClientRect().left-left)/(right-left)*(data.length-1));
            index=Math.min(data.length-1,Math.max(0,i));draw();
        };
        canvas.onfocus=()=>{index=data.length-1;draw();};
        canvas.onkeydown=e=>{
            if(!['ArrowRight','ArrowLeft'].includes(e.key)) return;
            e.preventDefault();index=Math.min(data.length-1,Math.max(0,index+(e.key==='ArrowRight'?1:-1)));draw();
        };
        canvas.onpointerleave=canvas.onblur=()=>{index=-1;draw();};
        charts.push(draw);
    }
    function render(){
        charts=[];grid.replaceChildren();
        tabs.forEach((tab,i)=>tab.setAttribute('aria-pressed',String(group===i)));
        if(!result) return;
        groups[group].forEach((series,i)=>chart(series,colors[i]));
        charts.forEach(draw=>draw());
    }
    async function load(){
        request?.abort();
        const controller=request=new AbortController();
        const custom=form.elements.period.value==='custom';
        for(const key of ['from','to']) form.elements[key].parentElement.hidden=!custom;
        status.textContent='Загрузка…';result=null;render();
        const query=new URLSearchParams(new FormData(form));
        query.set('trends','1');
        try {
            const response=await fetch('/admin/finance.php?'+query,{signal:controller.signal,cache:'no-store'});
            const json=await response.json();
            if(controller.signal.aborted) return;
            if(!response.ok){status.textContent=json.error;return;}
            result=json;
            status.textContent=({900:'15 минут',3600:'Час',86400:'День'})[result.step]+' · интервалов с замерами '+result.points.filter(p=>p.samples).length+' / '+result.points.length;
            render();
        } catch(e){if(!controller.signal.aborted)status.textContent='Не удалось загрузить графики';}
    }
    tabs.forEach((tab,i)=>tab.onclick=()=>{group=i;render();});
    form.onsubmit=e=>{e.preventDefault();load();};
    form.onchange=e=>{if(e.target.tagName==='SELECT')load();};
    new ResizeObserver(()=>charts.forEach(draw=>draw())).observe(grid);
    new MutationObserver(()=>charts.forEach(draw=>draw())).observe(document.documentElement,{attributes:true,attributeFilter:['data-theme']});
    load();
})();
