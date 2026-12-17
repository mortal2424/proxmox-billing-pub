#!/bin/sh
set -eu
[ -t 0 ] || { echo "Требуется интерактивная SSH-сессия" >&2; exit 1; }
exec docker exec -it pdns-admin-uwsgi python3 -c '
from getpass import getpass
from run import app
from powerdnsadmin.models.user import User, db
with app.app_context():
    user = User.query.filter_by(username="admin").one()
    password = getpass("Новый пароль admin: ")
    if not 12 <= len(password.encode()) <= 72:
        raise SystemExit("Требуется от 12 до 72 байт UTF-8")
    if password != getpass("Повторите пароль: "):
        raise SystemExit("Ввод не совпал. Пароль не изменён.")
    user.password = user.get_hashed_password(password).decode()
    db.session.flush()
    db.session.refresh(user)
    probe = User(username="admin", plain_text_password=password)
    if not probe.check_password(user.password):
        db.session.rollback()
        raise SystemExit("Проверка не пройдена. Изменения отменены.")
    db.session.commit()
    print("Пароль admin изменён и проверен.")
'
