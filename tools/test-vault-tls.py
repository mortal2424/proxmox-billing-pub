"""Offline checks. No production DNS, ACME account or VMs required."""
import importlib.util
from pathlib import Path
import tempfile
import unittest
from unittest.mock import patch

BASE = Path(__file__).resolve().parents[1] / 'install/cloud-init'


def module(name):
    spec = importlib.util.spec_from_file_location(name, BASE / (name+'.py'))
    obj = importlib.util.module_from_spec(spec)
    spec.loader.exec_module(obj)
    return obj


class VaultTests(unittest.TestCase):
    def test_txt_coexistence(self):
        with patch.dict('sys.modules', {'fcntl': object()}):
            dns = module('pdns-create')
        with tempfile.TemporaryDirectory() as work:
            dns.ROOT = Path(work)
            (dns.ROOT/'example.test.json').write_text('{}')
            data = dict(zone='example.test', domain='www.example.test', token='a'*43, action='remove')
            with patch.object(dns, 'listed', return_value=['"existing"', '"'+data['token']+'"']), \
                    patch.object(dns, 'pdns') as cli, patch.object(dns, 'refresh'):
                dns.acme(data)
                cli.assert_any_call('rrset','replace','example.test','_acme-challenge.www.example.test.','TXT','60','"existing"')
                with self.assertRaises(ValueError):
                    dns.acme(dict(data, domain='other.test'))
                with self.assertRaises(ValueError):
                    dns.acme(dict(data, token='invalid'))

    def test_listener(self):
        lb = module('haproxy-appliance')
        data = dict(marker='a'*32,mac='02:aa:aa:aa:aa:aa',address='10.42.0.251',bridge='vmbr123456789',
                    mode='http',port=443,algorithm='roundrobin',path='/',subnet='10.42.0.0/24',
                    targets={'1':dict(ip='10.42.0.10',port=80,weight=1)})
        self.assertNotIn(' ssl ', lb.render(data))
        data['tls_file']='hv-'+'f'*64+'.pem'
        self.assertIn('bind 10.42.0.251:443 ssl crt /etc/haproxy/hv-',lb.render(data))
        with self.assertRaises(ValueError):
            lb.render(dict(data,mode='tcp'))
        with self.assertRaises(ValueError):
            lb.render(dict(data,tls_file='../bad.pem'))
        with patch.object(lb,'run',return_value='name: wrong-guest\ndescription: unrelated\n') as run:
            with self.assertRaises(ValueError):
                lb.node('123',dict(mode='https',tls_update=True,marker=data['marker'],mac=data['mac'],bridge=data['bridge']))
            self.assertEqual(run.call_count,1)


if __name__ == '__main__':
    unittest.main()
