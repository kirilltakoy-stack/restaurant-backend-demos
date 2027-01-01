#!/bin/sh
set -eu
umask 077

# Вместе с definitions брокер не создаёт пользователя по умолчанию, поэтому он описан там же.
# Пароль состоит из шестнадцатеричных цифр и не требует экранирования.
password=$(cat /run/secrets/events_rabbitmq_password)
sed "s/@PASSWORD@/$password/" /etc/rabbitmq/definitions.template.json > /tmp/definitions.json

exec docker-entrypoint.sh rabbitmq-server
