#!/bin/sh
# Your key is read from /keys, read-only. SSH refuses a key that others can read, hence the copy, which disappears with this container.
set -eu
umask 077
mkdir -p /root/.ssh
tr -d '\r' < "/keys/${SSH_KEY_NAME:-myflow_admin}" > /root/.ssh/myflow_admin
exec ansible-playbook "$@"
