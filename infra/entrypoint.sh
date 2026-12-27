#!/bin/sh
# Your keys are read from /keys (your .ssh folder, read-only). SSH refuses keys that others can read, hence the copy,
# which disappears with this container.
set -eu
umask 077
mkdir -p /root/.ssh
for file in known_hosts myflow_admin myflow_admin.pub myflow_github.pub; do
    if [ -f "/keys/$file" ]; then tr -d '\r' < "/keys/$file" > "/root/.ssh/$file"; fi
done
if [ ! -f /root/.ssh/myflow_admin ]; then
    echo "The key .ssh/myflow_admin is missing: see docs/deploy.md, step 1." >&2
    exit 1
fi
eval "$(ssh-agent -s)" > /dev/null
ssh-add /root/.ssh/myflow_admin
exec ansible-playbook "$@"
