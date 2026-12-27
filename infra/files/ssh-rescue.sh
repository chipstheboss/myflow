#!/bin/sh
# Started 10 minutes after the SSH or firewall settings begin to change, unless the playbook proved that you can still connect.
# Gives back the settings from before, so that nobody stays locked out.
rm -f /etc/ssh/sshd_config.d/00-myflow.conf
systemctl reload ssh
ufw --force disable
logger -t myflow "SSH and firewall settings were given back: the last change was not confirmed"
