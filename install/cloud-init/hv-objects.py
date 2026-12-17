import asyncio as a, os,json,re,pathlib
base=pathlib.Path('/home/mortal/web/homevlad.ru/.node-setup')
routes=base/'object-routes'
slots=a.Semaphore(48)
async def pump(r,w):
    while True:
        b=await a.wait_for(r.read(65536),180)
        if not b: break
        w.write(b)
        await w.drain()
async def serve(r,w,f):
    p=None
    tasks=[]
    try:
        if slots.locked(): return
        async with slots:
            host,port,node,vm=json.loads(f.read_text())
            if not re.fullmatch('[A-Za-z0-9][A-Za-z0-9.-]*',host) or not re.fullmatch('[A-Za-z0-9_.-]+',node) or not 1<=int(port)<=65535 or not re.fullmatch('[1-9][0-9]{2,8}',str(vm)):return
            p=await a.create_subprocess_exec('/usr/bin/ssh','-T','-F','/dev/null','-i',str(base/'id_ed25519'),'-o','IdentitiesOnly=yes','-o','BatchMode=yes','-o','StrictHostKeyChecking=yes','-o','UserKnownHostsFile='+str(base/'known_hosts'),'-o','ConnectTimeout=6','-p',str(int(port)),'root@'+host,f'homevlad-storage {node} {vm}:{f.name}:stream',stdin=-1,stdout=-1)
            tasks=[a.create_task(pump(r,p.stdin)),a.create_task(pump(p.stdout,w))]
            await a.wait(tasks,return_when=a.FIRST_COMPLETED)
    finally:
        w.close()
        for t in tasks:t.cancel()
        await a.gather(*tasks,return_exceptions=True)
        if p and p.returncode is None:
            p.kill()
            await p.wait()
async def authorize(r,w):
    try:
        line=await a.wait_for(r.readline(),3)
        match=re.fullmatch(rb'GET /([a-f0-9]{32}) HTTP/1.[01]\r\n',line)
        ok=False
        if match:
            marker=match[1].decode()
            sock=pathlib.Path('/run/hv-objects/'+marker+'.sock')
            route=routes/marker
            ok=(not sock.is_symlink() and sock.is_socket() and sock.stat().st_uid==os.getuid()
                and route.is_file() and not route.is_symlink() and route.stat().st_uid==os.getuid())
        w.write(b'HTTP/1.0 '+(b'204 OK' if ok else b'403 Forbidden')+b'\r\nContent-Length: 0\r\n\r\n')
        await w.drain()
    finally:w.close()
async def main():
    auth=await a.start_unix_server(authorize,'/run/hv-objects/auth.sock')
    os.chmod('/run/hv-objects/auth.sock',0o660)
    servers={}
    while True:
        current={f for f in routes.iterdir() if re.fullmatch('[a-f0-9]{32}',f.name) and f.is_file() and not f.is_symlink()}
        for f in set(servers)-current:
            servers.pop(f).close()
            pathlib.Path('/run/hv-objects/'+f.name+'.sock').unlink(missing_ok=True)
        for f in current-set(servers):
            path='/run/hv-objects/'+f.name+'.sock'
            servers[f]=await a.start_unix_server(lambda r,w,f=f:serve(r,w,f),path)
            os.chmod(path,0o660)
        await a.sleep(1)
a.run(main())
