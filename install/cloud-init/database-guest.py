"""Fixed guest operations passed by the node. Input never contains command text."""
import base64
import json
import os
from pathlib import Path
import re
import shutil
import subprocess
import sys
import time

os.umask(0o077)
p=json.load(sys.stdin)
op=p['operation']
engine=Path('/etc/homevlad-engine').read_text().strip()
pg=engine=='pgsql'
if engine!=p['engine'] or engine not in ('pgsql','mysql'):
    raise ValueError()
state=Path('/etc/homevlad-db.json')
if op=='init' and not state.exists():
    data={k:p[k] for k in ('mac','address','engine','login','database','password')}
    subprocess.run(['/usr/bin/python3','-I','/usr/local/sbin/homevlad-db','init'],input=json.dumps(data).encode(),
                   check=True,capture_output=True,timeout=300)
original=json.loads(state.read_bytes())
if not Path('/var/lib/homevlad-db-ready').exists() or any(original[k]!=p[k] for k in ('mac','address','engine')):
    raise ValueError()
host=p['address'].rsplit('.',1)[0]+'.0/255.255.255.0'
def sql(query):
    cmd=['runuser','-u','postgres','--','psql','-X','-At','-v','ON_ERROR_STOP=1'] if pg else ['mysql','-N','-B','--protocol=socket','-uroot']
    return subprocess.run(cmd,input=query,text=True,capture_output=True,check=True,timeout=30).stdout.strip()

def valid(value):
    if not re.fullmatch('[a-z][a-z0-9_]{0,31}',value) or re.match('^(pg_|mysql|root$|sys$|admin$|postgres$|template[01]$|public$|information_schema$|performance_schema$)',value):
        raise ValueError()
    return value

def status():
    if pg:
        values=sql("SELECT count(*)||','||sum(numbackends)||','||sum(xact_commit+xact_rollback)||','||sum(pg_database_size(datname)) FROM pg_stat_database WHERE datname IS NOT NULL").split(',')
        connections,queries,size=map(int,values[1:])
    else:
        stats=dict(line.split('\t') for line in sql("SHOW GLOBAL STATUS WHERE Variable_name IN ('Threads_connected','Questions');").splitlines())
        connections=int(stats['Threads_connected'])
        queries=int(stats['Questions'])
        size=int(sql('SELECT COALESCE(SUM(data_length+index_length),0) FROM information_schema.tables;'))
    disk=shutil.disk_usage('/')
    return dict(connections=max(0,connections-1),queries=queries,bytes=size,free=disk.free,total=disk.total,boot=Path('/proc/sys/kernel/random/boot_id').read_text().strip())

def account():
    user=valid(p['login'])
    db=valid(p['database'])
    if op in ('add','remove','restore') and (user==original['login'] or db==original['database']):
        raise ValueError()
    if op=='remove':
        if pg:
            sql(f'DROP DATABASE "{db}";\nDROP ROLE "{user}";')
        else:
            sql(f"DROP DATABASE {chr(96)}{db}{chr(96)}; DROP USER '{user}'@'{host}';")
        return
    pw=p['password']
    if not re.fullmatch('[a-f0-9]{48}',pw):
        raise ValueError()
    action='ALTER' if op=='rotate' else 'CREATE'
    if pg:
        sql(f"""{action} ROLE "{user}" LOGIN PASSWORD '{pw}';""")
        if action=='CREATE':
            sql(f'CREATE DATABASE "{db}" OWNER "{user}";\nREVOKE CONNECT ON DATABASE "{db}" FROM PUBLIC;\nGRANT CONNECT ON DATABASE "{db}" TO "{user}";')
            with open('/etc/postgresql/16/main/pg_hba.conf','a') as f:
                f.write(f"\nhostssl {db} {user} {host.split('/')[0]}/24 scram-sha-256\n")
            sql('SELECT pg_reload_conf();')
    else:
        sql(f"{action} USER '{user}'@'{host}' IDENTIFIED BY '{pw}' REQUIRE SSL;")
        if action=='CREATE':
            quoted=db.replace('_',r'\_')
            sql(f"CREATE DATABASE \x60{db}\x60; GRANT ALL ON \x60{quoted}\x60.* TO '{user}'@'{host}';")

path=Path('/var/lib/homevlad-transfer')
result={'ok':True}
if op in ('status','init'):
    for i in range(20):
        try:
            result=status()
            break
        except subprocess.CalledProcessError:
            if i==19: raise
            time.sleep(2)
elif op in ('add','rotate','remove'):
    account()
elif op=='dump':
    import resource
    db=valid(p['database'])
    cmd=['runuser','-u','postgres','--','pg_dump','-Fc','--no-acl','--no-owner',db] if pg else ['mysqldump','--single-transaction','--no-tablespaces','--set-gtid-purged=OFF','--skip-triggers','--hex-blob',db]
    def limit():
        resource.setrlimit(resource.RLIMIT_FSIZE,(67108864,67108864))
    with path.open('wb') as stream:
        subprocess.run(cmd,stdout=stream,stderr=subprocess.PIPE,check=True,timeout=180,preexec_fn=limit)
    result={'size':path.stat().st_size}
elif op=='read':
    with path.open('rb') as stream:
        stream.seek(p['offset'])
        result={'data':base64.b64encode(stream.read(49152)).decode()}
elif op=='write':
    with path.open('ab' if p['offset'] else 'wb') as stream:
        if stream.tell()!=p['offset'] or stream.tell()>=67108864:
            raise ValueError()
        stream.write(base64.b64decode(p['data'],validate=True))
elif op=='restore':
    account()
    env=os.environ.copy()
    env['PGPASSWORD' if pg else 'MYSQL_PWD']=p['password']
    cmd=(['pg_restore','--exit-on-error','--no-owner','--no-acl','-h',p['address'],'-U',p['login'],'-d',p['database']]
         if pg else ['mysql','--binary-mode','--local-infile=0','--ssl-mode=REQUIRED','-h',p['address'],'-u',p['login'],p['database']])
    time.sleep(1)
    with path.open('rb') as stream:
        subprocess.run(cmd,stdin=stream,capture_output=True,env=env,check=True,timeout=180)
elif op=='cleanup':
    path.unlink(missing_ok=True)
else:
    raise ValueError()
print(json.dumps(result))
