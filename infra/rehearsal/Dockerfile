# A throwaway Ubuntu "server", like the one Azure gives: one user with a key. Never published.
FROM ubuntu:24.04
RUN apt-get update && apt-get install -y systemd systemd-sysv openssh-server sudo python3 python3-apt python3-debian iproute2 curl ca-certificates iptables kmod \
    && useradd -m -s /bin/bash myflow && install -d -m 700 -o myflow -g myflow /home/myflow/.ssh \
    && printf 'myflow ALL=(ALL) NOPASSWD:ALL\n' > /etc/sudoers.d/myflow \
    && printf 'PasswordAuthentication yes\nPermitRootLogin yes\n' > /etc/ssh/sshd_config.d/50-cloud-init.conf && systemctl enable ssh
VOLUME /var/lib/rancher
STOPSIGNAL SIGRTMIN+3
CMD ["/sbin/init"]
