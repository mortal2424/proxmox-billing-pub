"""Verify the restricted importer with a temporary destination, no connection to PVE."""
from contextlib import redirect_stdout
import hashlib
import io
import json
from pathlib import Path
import runpy
import shutil
import subprocess
import sys
import tempfile
from unittest.mock import patch

data = b'local reference fixture'
digest = hashlib.sha256(data).hexdigest()
filename = 'hv-reference-windows-server-2022-'+digest[:12]+'.qcow2'
root = Path(__file__).resolve().parents[1]
with tempfile.TemporaryDirectory() as tmp:
    location = Path(tmp)
    program = location/'import-reference.py'
    shutil.copy(root/'install/cloud-init/import-reference.py',program)
    (location/'windows-references.json').write_text(json.dumps({'2022':{'sha256':digest,'bytes':len(data)}}))
    target = location/'import'/filename

    def result(args, **opts):
        if args[0]=='pvesh':
            return json.dumps([{'storage':'local','active':1,'content':'iso,import'}])
        if args[0]=='pvesm':
            assert args==('pvesm','path','local:import/'+filename)
            return str(target)
        assert args[0]=='qemu-img'
        return json.dumps({'virtual-size':50*1024**3})

    def transfer(body, request='2022:local:'+digest):
        stdout=io.StringIO()
        with patch.object(sys,'argv',[str(program),request]), patch.object(sys,'stdin',io.TextIOWrapper(io.BytesIO(body))), \
                patch.object(subprocess,'check_output',result), redirect_stdout(stdout):
            runpy.run_path(str(program))
        assert stdout.getvalue().strip()==filename

    def reject(body, request):
        try:
            transfer(body,request)
        except (ValueError,KeyError):
            return
        raise AssertionError('Bad transfer accepted')

    reject(b'invalid','2022:local:'+digest)
    reject(data,'2022:../local:'+digest)
    reject(data,'2022:local:'+'0'*64)
    assert not target.exists()
    transfer(data)
    transfer(b'')
    assert target.read_bytes()==data
    target.write_bytes(b'other')
    reject(data,'2022:local:'+digest)
    assert target.read_bytes()==b'other'
    print('PASS storage validation, pinned digest, complete transfer, repeat and conflict')
