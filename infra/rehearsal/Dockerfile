# A throwaway Ubuntu "server", like the one a provider gives: root, an SSH key and nothing else. Never published.
FROM ubuntu:24.04
RUN apt-get update && apt-get install -y systemd systemd-sysv openssh-server sudo python3 python3-apt python3-debian iproute2 curl ca-certificates openssl iptables rsyslog \
    && rm -f /etc/ssh/ssh_host_* && systemctl enable ssh && mkdir -p /root/.ssh \
    && printf 'PasswordAuthentication yes\nPermitRootLogin yes\n' > /etc/ssh/sshd_config.d/50-cloud-init.conf
VOLUME /var/lib/docker
VOLUME /var/lib/containerd
STOPSIGNAL SIGRTMIN+3
CMD ["/sbin/init"]
