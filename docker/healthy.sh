#!/bin/sh
# Asks this copy of the app if it is well: does it answer, with its database and its queue? Used by Kubernetes.
SCRIPT_NAME=/index.php SCRIPT_FILENAME=/srv/public/index.php REQUEST_URI=/health REQUEST_METHOD=GET HTTP_HOST=localhost \
    cgi-fcgi -bind -connect 127.0.0.1:9000 2>/dev/null | grep -q '"status":"ok"'
