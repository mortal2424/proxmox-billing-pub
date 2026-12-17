"""Exercise the forced handler without Docker or access to a live zone."""
import runpy
import tempfile
import unittest
from unittest.mock import patch
from pathlib import Path

class ManagedZones(unittest.TestCase):
    def test_lifecycle(self):
        with patch.dict("sys.modules", {"fcntl": object()}):
            handler = runpy.run_path(str(Path(__file__).resolve().parents[1]/'install/cloud-init/pdns-create.py'))
        zones = {}
        def fake(*args):
            a,b,*p=args
            if b=='list-all':
                return '\n'.join(zones)
            if b=='create':
                self.assertNotIn(p[0],zones)
                zones[p[0]]={}
            elif b=='list':
                return '\n'.join(f'{name} 300 IN {kind} {v}' for (name,kind),values in zones[p[0]].items() for v in values)
            elif a=='rrset':
                z,name,kind,*values=p
                if b=='delete':
                    del zones[z][name,kind]
                else:
                    zones[z][name,kind]=values[1:]
            return ''
        with tempfile.TemporaryDirectory() as root:
            handler['sync'].__globals__.update(ROOT=Path(root),pdns=fake,refresh=lambda _:None)
            ns=['ns1.example.test']
            self.assertTrue(handler['create']('demo.test',ns))
            rev='2.0.192.in-addr.arpa'
            data=dict(id=1,zone='demo.test',label='vm',ips=['192.0.2.12','2001:db8::1'],verified=['192.0.2.12'],reverse=[rev],ns=ns)
            handler['sync'](data)
            handler['sync'](data)
            self.assertEqual(zones[rev]['12.'+rev+'.','PTR'],['vm.demo.test.'])
            self.assertEqual(zones['demo.test']['vm.demo.test.','AAAA'],['2001:db8::1'])
            with self.assertRaises(ValueError):
                handler['sync'](dict(data,id=2))
            handler['sync'](dict(data,ips=[],verified=[]))
            self.assertNotIn(('12.'+rev+'.','PTR'),zones[rev])
            zones['demo.test']['vm.demo.test.','A']=['192.0.2.99']
            with self.assertRaises(ValueError):
                handler['sync'](data)
            self.assertEqual(zones['demo.test']['vm.demo.test.','A'],['192.0.2.99'])

if __name__=='__main__':
    unittest.main()
