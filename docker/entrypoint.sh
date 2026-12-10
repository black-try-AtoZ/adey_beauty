#!/bin/sh
set -eu

port="${PORT:-10000}"
case "$port" in
    ''|*[!0-9]*)
        printf '%s\n' 'PORT must be a valid TCP port.' >&2
        exit 1
        ;;
esac
if [ "$port" -lt 1 ] || [ "$port" -gt 65535 ]; then
    printf '%s\n' 'PORT must be a valid TCP port.' >&2
    exit 1
fi

sed -i "s/__PORT__/$port/g" /etc/apache2/ports.conf /etc/apache2/sites-available/000-default.conf
exec "$@"