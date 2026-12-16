(() => {
 const select=document.getElementById('l3vpn-bridge');if(!select||select.disabled)return;
 const notice=document.getElementById('l3vpn-bridge-state');
 async function load(){
  notice.textContent='Получаем мосты Proxmox…';
  try{
   const response=await fetch('/admin/get_node_bridges.php?id='+encodeURIComponent(select.dataset.node),{credentials:'same-origin',cache:'no-store'});
   const data=await response.json();if(!response.ok||!Array.isArray(data.bridges))throw Error(data.error||'Не удалось получить мосты');
   const saved=select.value;select.replaceChildren(new Option('Не использовать для VLAN-сетей',''));
   for(const bridge of data.bridges){const option=new Option(bridge.name+(bridge.ports?' · '+bridge.ports:'')+(!bridge.active?' · не активен':''),bridge.name);option.disabled=!bridge.allowed;select.append(option);}
   if(saved&&!Array.from(select.options).some(option=>option.value===saved)){const missing=new Option(saved+' · отсутствует на ноде',saved);select.append(missing);}
   select.value=saved;notice.textContent='Выберите мост, через который VLAN должен выходить на внешнее сетевое оборудование. Его адрес и физические порты не изменяются.';
  }catch(error){notice.textContent=error.message+' Можно повторить загрузку.';}
 }
 document.getElementById('l3vpn-bridge-refresh').addEventListener('click',load);load();
})();
