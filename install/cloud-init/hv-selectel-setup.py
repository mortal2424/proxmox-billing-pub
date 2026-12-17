#!/opt/hv-selectel/bin/python
import getpass
import os
import tempfile
import sys

if os.geteuid() != 0 or not sys.stdin.isatty():
    sys.exit("Используйте интерактивную SSH-сессию root")
os.umask(0o077)
folder = '/etc/hv-acme'
os.makedirs(folder, mode=0o700, exist_ok=True)
values = {
    'account_id': input('Номер аккаунта Selectel: ').strip(),
    'project_name': input('Название проекта Selectel: ').strip(),
    'username': input('Логин сервисного пользователя: ').strip(),
    'password': getpass.getpass('Пароль сервисного пользователя: ')
}
if not values['account_id'].isdigit() or any(not v or '\n' in v or '\r' in v for v in values.values()):
    sys.exit('Неверные данные. Файл не изменён.')
with tempfile.NamedTemporaryFile('w',dir=folder, delete=False) as f:
    from configobj import ConfigObj
    config=ConfigObj(interpolation=False)
    for name,value in values.items(): config['dns_selectel_api_v2_'+name]=value
    f.write('\n'.join(config.write())+'\n')
os.replace(f.name, folder+'/selectel.ini')
print('Настройки Selectel сохранены.')
if not os.path.exists('/etc/letsencrypt/live/dns.dvcloud.ru/fullchain.pem'):
    print('Запускаю проверку DNS и выпуск сертификата. Подождите до 3 минут.', flush=True)
    os.execl('/usr/local/sbin/hv-dns-issue','hv-dns-issue')
