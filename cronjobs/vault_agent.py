"""CLI only. Request on stdin, key material only on the private stdout pipe."""
import datetime
import json
import os
import re
import subprocess
import sys
import time
from pathlib import Path
from cryptography import x509
from cryptography.hazmat.primitives import hashes, serialization as ser
from cryptography.hazmat.primitives.asymmetric import rsa, ec, ed25519

ROOT = Path(__file__).resolve().parents[2] / '.node-setup'


def ssh_key():
    key = ed25519.Ed25519PrivateKey.generate()
    return dict(value=key.private_bytes(ser.Encoding.PEM, ser.PrivateFormat.OpenSSH, ser.NoEncryption()).decode(),
                public=key.public_key().public_bytes(ser.Encoding.OpenSSH, ser.PublicFormat.OpenSSH).decode())


def change(record, action):
    cmd = ['/usr/bin/ssh','-T','-F','/dev/null','-o','BatchMode=yes','-o','IdentitiesOnly=yes',
           '-o','ConnectTimeout=8','-o','StrictHostKeyChecking=yes',
           '-o','UserKnownHostsFile='+str(ROOT/'dns_hosts'),'-i',str(ROOT/'dns_publish'),
           os.getenv('HV_DNS_SSH') or 'root@10.178.57.26']
    reply = subprocess.run(cmd,input=json.dumps(dict(record,action=action)),capture_output=True,
                           timeout=55,check=True,text=True)
    if reply.stdout.strip()!='ok':
        raise RuntimeError('DNS')


def clean(journal):
    if not journal.exists():
        return
    for entry in json.loads(journal.read_text()):
        change(entry,'remove')
    journal.unlink()


def issue(req):
    from acme import client, messages, challenges, errors
    import josepy
    domain, zone = req['domain'], req['zone']
    if not re.fullmatch(r'[a-z0-9][a-z0-9.-]{1,239}',domain) or not (domain==zone or domain.endswith('.'+zone)):
        raise ValueError()
    names=[domain]+(['*.'+domain] if req['wildcard'] else [])
    env='staging' if req['staging'] else 'production'
    host='acme-staging-v02' if req['staging'] else 'acme-v02'
    account_path=ROOT/('acme-'+env+'.pem')
    if not account_path.exists():
        key=rsa.generate_private_key(public_exponent=65537,key_size=3072)
        with account_path.open('xb') as stream:
            stream.write(key.private_bytes(ser.Encoding.PEM,ser.PrivateFormat.PKCS8,ser.NoEncryption()))
    account=josepy.JWKRSA(key=ser.load_pem_private_key(account_path.read_bytes(),password=None))
    net=client.ClientNetwork(account,timeout=20)
    acme=client.ClientV2(client.ClientV2.get_directory('https://'+host+'.api.letsencrypt.org/directory',net),net)
    try:
        net.account=acme.new_account(messages.NewRegistration.from_data(terms_of_service_agreed=True))
    except errors.ConflictError as conflict:
        net.account=acme.query_registration(messages.RegistrationResource(uri=conflict.location,body=messages.Registration()))
    key=ec.generate_private_key(ec.SECP256R1())
    csr=(x509.CertificateSigningRequestBuilder()
         .subject_name(x509.Name([x509.NameAttribute(x509.NameOID.COMMON_NAME,domain)] if len(domain)<=64 else []))
         .add_extension(x509.SubjectAlternativeName([x509.DNSName(n) for n in names]),False)
         .sign(key,hashes.SHA256()))
    journal=ROOT/'acme-cleanup.json'
    clean(journal)
    order=acme.new_order(csr.public_bytes(ser.Encoding.PEM))
    pending=[]
    entries=[]
    try:
        for auth in order.authorizations:
            if auth.body.status==messages.STATUS_VALID:
                continue
            if auth.body.identifier.value != domain:
                raise ValueError()
            item=next(c for c in auth.body.challenges if isinstance(c.chall,challenges.DNS01))
            response,token=item.response_and_validation(account)
            entries.append(dict(op='acme',zone=zone,domain=domain,token=token))
            pending.append((item,response))
        if entries:
            tmp=journal.with_suffix('.pending')
            tmp.write_text(json.dumps(entries))
            tmp.replace(journal)
            for entry in entries:
                change(entry,'add')
            for _ in range(24):
                result=subprocess.run(['/usr/bin/dig','-r','+time=2','+tries=1','+short','@8.8.8.8',
                                       '_acme-challenge.'+domain+'.','TXT'],capture_output=True,text=True,timeout=6)
                if all('"'+e['token']+'"' in result.stdout.splitlines() for e in entries):
                    break
                time.sleep(4)
            else:
                raise TimeoutError('DNS propagation')
            for challenge,response in pending:
                acme.answer_challenge(challenge,response)
        chain=acme.poll_and_finalize(order,deadline=datetime.datetime.now()+datetime.timedelta(seconds=150)).fullchain_pem
        leaf=x509.load_pem_x509_certificate(chain.encode())
        issued=leaf.extensions.get_extension_for_class(x509.SubjectAlternativeName).value.get_values_for_type(x509.DNSName)
        if set(issued)!=set(names) or leaf.public_key().public_numbers()!=key.public_key().public_numbers():
            raise ValueError()
        private=key.private_bytes(ser.Encoding.PEM,ser.PrivateFormat.PKCS8,ser.NoEncryption()).decode()
        return dict(value=chain.rstrip()+'\n'+private)
    finally:
        try:
            clean(journal)
        except Exception:
            print('cleanup pending',file=sys.stderr)


if __name__=='__main__':
    os.umask(0o077)
    try:
        request=json.load(sys.stdin)
        if request['op']=='cleanup':
            clean(ROOT/'acme-cleanup.json')
            result={}
        elif request['op']=='ssh':
            result=ssh_key()
        elif request['op']=='issue':
            result=issue(request)
        else:
            raise ValueError()
        print(json.dumps(result))
    except Exception as error:
        print(type(error).__name__, file=sys.stderr)
        sys.exit(1)
