#!/usr/bin/python3
"""Guest-only first boot and private interface setup for HomeVlad database clones."""
import ipaddress
import json
import os
import re
import subprocess
import sys
from pathlib import Path

STATE = Path('/etc/homevlad-db.json')
READY = Path('/var/lib/homevlad-db-ready')
ENGINE = Path('/etc/homevlad-engine').read_text().strip()


def run(*cmd, sql=None):
    return subprocess.run(cmd, input=sql, text=True, capture_output=True, check=True, timeout=120).stdout


def validate(data):
    ip = ipaddress.IPv4Address(data['address'])
    if not any(ip in ipaddress.ip_network(net) for net in ['10.0.0.0/8','172.16.0.0/12','192.168.0.0/16']) or int(ip)%256 not in range(251,255):
        raise ValueError('private address')
    if not re.fullmatch('[0-9a-f]{2}(:[0-9a-f]{2}){5}',data['mac']):
        raise ValueError('mac')
    for key in ['database','login']:
        if not re.fullmatch('[a-z][a-z0-9_]{0,31}',data[key]) or re.match('^(pg_|mysql|sys$|root$|postgres$|public$|template[01]$|information_schema$|performance_schema$|admin$|current_user$|session_user$)',data[key]):
            raise ValueError('name')
    if ENGINE not in ('pgsql','mysql') or data['engine']!=ENGINE:
        raise ValueError('engine')


def network(data):
    links = [i for i in json.loads(run('ip','-j','link')) if i['ifname']!='lo']
    if len(links)!=1 or links[0]['address']!=data['mac']:
        raise ValueError('interface')
    dev=links[0]['ifname']
    run('ip','link','set',dev,'up')
    ip=data['address']
    addresses=json.loads(run('ip','-j','-4','address','show','dev',dev))
    if not any(a['local']==ip for i in addresses for a in i['addr_info']):
        run('arping','-D','-c','3','-w','5','-I',dev,ip)
        run('ip','addr','add',ip+'/24','dev',dev)


def initialize(data,password):
    ip=data['address']
    subnet=ip.rsplit('.',1)[0]
    db=data['database']
    user=data['login']
    if not re.fullmatch('[a-zA-Z0-9_-]{32,80}',password):
        raise ValueError('password')
    if run('findmnt','-n','-o','SOURCE','/').strip()!='/dev/sda1':
        raise RuntimeError('unexpected root disk')
    run('growpart','/dev/sda','1')
    run('resize2fs','/dev/sda1')
    if ENGINE=='pgsql':
        run('make-ssl-cert','generate-default-snakeoil','--force-overwrite')
        run('pg_createcluster','16','main')
        conf=Path('/etc/postgresql/16/main')
        with (conf/'postgresql.conf').open('a') as f:
            f.write("\nlisten_addresses = '"+ip+"'\nssl = on\npassword_encryption = 'scram-sha-256'\n")
        with (conf/'pg_hba.conf').open('a') as f:
            f.write(f'\nhostssl {db} {user} {subnet}.0/24 scram-sha-256\n')
        run('systemctl','start','postgresql@16-main')
        run('runuser','-u','postgres','--','psql','-X','-v','ON_ERROR_STOP=1',
            sql=f"""CREATE ROLE "{user}" LOGIN PASSWORD '{password}';
CREATE DATABASE "{db}" OWNER "{user}";
REVOKE CONNECT ON DATABASE "{db}" FROM PUBLIC;
GRANT CONNECT ON DATABASE "{db}" TO "{user}";""")
    else:
        conf=Path('/etc/mysql/mysql.conf.d/zz-homevlad.cnf')
        # Bootstrap only an empty clone, with TCP disabled until local root uses socket auth.
        if any(Path('/var/lib/mysql').iterdir()):
            raise RuntimeError('nonempty data directory')
        conf.write_text('[mysqld]\nskip-networking\nmysqlx=OFF\n')
        conf.chmod(0o644)
        run('mysqld','--initialize-insecure','--user=mysql','--skip-networking')
        run('systemctl','start','mysql')
        run('mysql','--protocol=socket','-uroot',sql="""INSTALL PLUGIN auth_socket SONAME 'auth_socket.so';
ALTER USER 'root'@'localhost' IDENTIFIED WITH auth_socket;""")
        conf.write_text(f'[mysqld]\nbind-address={ip}\nmysqlx=OFF\nrequire_secure_transport=ON\n')
        conf.chmod(0o644)
        run('systemctl','restart','mysql')
        host=subnet+'.0/255.255.255.0'
        grant=db.replace('_',r'\_')
        run('mysql','--protocol=socket','-uroot',
            sql=f"""CREATE DATABASE \x60{db}\x60;
CREATE USER '{user}'@'{host}' IDENTIFIED BY '{password}' REQUIRE SSL;
GRANT ALL ON \x60{grant}\x60.* TO '{user}'@'{host}';""")
    READY.touch()


if __name__=='__main__':
    os.umask(0o077)
    if sys.argv[1]=='init' and not STATE.exists() and not READY.exists():
        data=json.loads(sys.stdin.buffer.read(2048))
        password=data.pop('password')
        validate(data)
        network(data)
        STATE.write_text(json.dumps({k:data[k] for k in ['address','mac','database','login','engine']}))
        initialize(data,password)
        print('ready')
    elif sys.argv[1]=='boot' and READY.exists():
        data=json.loads(STATE.read_text())
        validate(data)
        network(data)
        run('systemctl','--no-block','start','mysql' if ENGINE=='mysql' else 'postgresql@16-main')
    else:
        sys.exit(1)
