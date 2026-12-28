# Ansible, so that nothing has to be installed on the PC.
FROM python:3.13-slim@sha256:8ecf205d1da0963036b80808e1d91b2a92c6eb305ecf9e663b5b4934e33d0f1f
RUN apt-get update && apt-get install -y --no-install-recommends openssh-client && rm -rf /var/lib/apt/lists/*
COPY requirements.txt /tmp/requirements.txt
RUN pip install --no-cache-dir -r /tmp/requirements.txt
COPY entrypoint.sh /entrypoint.sh
RUN sed -i 's/\r$//' /entrypoint.sh && chmod +x /entrypoint.sh
# A folder shared by Windows is writable by everybody, so Ansible ignores the ansible.cfg it finds there unless it is named.
ENV ANSIBLE_CONFIG=/repo/infra/ansible.cfg ANSIBLE_HOME=/tmp/ansible
WORKDIR /repo/infra
# A tool started by hand, which must read the keys of the person using it. Never deployed.
# nosemgrep: dockerfile.security.missing-user-entrypoint.missing-user-entrypoint
ENTRYPOINT ["/entrypoint.sh"]
