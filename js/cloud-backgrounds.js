(() => {
    'use strict';
    const root=document.documentElement;
    if(root.dataset.cloudBackgroundRotation)return;
    root.dataset.cloudBackgroundRotation='hourly';
    const hourMs=60*60*1000;
    let timer,loadedHour,pendingHour;
    function refresh(){
        clearTimeout(timer);
        const now=Date.now(),hour=Math.floor(now/hourMs);
        timer=setTimeout(refresh,hourMs-now%hourMs+100);
        if(hour===loadedHour||hour===pendingHour)return;
        pendingHour=hour;
        const index=hour%12+1;
        const url='/img/cloud-backgrounds/cloud-'+String(index).padStart(2,'0')+'.webp';
        const picture=new Image();
        picture.onload=()=>{
            if(pendingHour!==hour)return;
            pendingHour=undefined;
            if(Math.floor(Date.now()/hourMs)!==hour){refresh();return;}
            root.style.setProperty('--cloud-background-image','url("'+url+'")');
            root.dataset.cloudBackground=String(index);
            loadedHour=hour;
        };
        picture.onerror=()=>{
            if(pendingHour!==hour)return;
            pendingHour=undefined;
            clearTimeout(timer);
            timer=setTimeout(refresh,Math.min(60000,hourMs-Date.now()%hourMs+100));
        };
        picture.src=url;
    }
    document.addEventListener('visibilitychange',()=>{if(!document.hidden)refresh();});
    window.addEventListener('pageshow',refresh);
    refresh();
})();
