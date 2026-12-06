#!/bin/sh

CURRENT_GW=$(ip route show default | awk '{ print $3 }')

if [ "$CURRENT_GW" != "$DEFAULT_GATEWAY" ]; then
    ip route replace default via "$DEFAULT_GATEWAY"
fi

exec lighttpd -D -f /config/lighttpd.d/server.conf
