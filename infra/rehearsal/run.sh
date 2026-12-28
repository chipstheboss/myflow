#!/usr/bin/env bash
# Rehearses infra/server.yml on this computer, in a throwaway Ubuntu. Azure is not contacted, and nothing here is a real password.
# Usage: run.sh up|again|check|down, in this order.
set -euo pipefail
export MSYS_NO_PATHCONV=1
cd "$(dirname "$0")/.."
here=$(pwd -W 2>/dev/null || pwd)

must() { local proves=$1; shift; if "$@"; then echo "ok $proves"; else echo "FAIL $proves"; exit 1; fi; }
mustnt() { local proves=$1; shift; if "$@"; then echo "FAIL $proves"; exit 1; else echo "ok $proves"; fi; }
kube() { docker exec vps k3s kubectl "$@"; }
deployer() { docker run --rm --network rehearsal -v rehearsal-out:/out --entrypoint sh myflow-infra -c "cat /out/kubeconfig-recette" | docker exec -i vps sh -c 'cat > /tmp/d'; docker exec -e KUBECONFIG=/tmp/d vps k3s kubectl "$@"; }
ssh_as() { docker run --rm --network rehearsal -v rehearsal-keys:/keys --entrypoint sh myflow-infra -c "cp /keys/myflow_admin /k; chmod 600 /k; ssh -i /k -o StrictHostKeyChecking=no -o BatchMode=yes $1@vps true"; }

play() {
    docker run --rm --network rehearsal -v rehearsal-keys:/keys:ro -v rehearsal-out:/out -v "$here/..:/repo:ro" \
        -e SERVER_ADDRESS=vps -e SERVER_PRIVATE_ADDRESS= -e SERVER_USER=myflow \
        -e SITE_HOSTS='{"recette":"recette.myflow.internal","production":"myflow.internal"}' \
        -e SITE_SECRETS='{"app-key-recette":"fake","app-key-production":"fake","db-password-recette":"fake","db-password-production":"fake","grafana-password":"fake","alert-webhook":"http://nowhere.invalid/"}' \
        myflow-infra -i inventory.yml server.yml -e data_disk= -e real_certificates=false
}
down() {
    docker rm -fv vps >/dev/null 2>&1 || true
    docker volume rm rehearsal-keys rehearsal-out >/dev/null 2>&1 || true
    docker network rm rehearsal >/dev/null 2>&1 || true
}

case ${1:-} in
up)
    down
    docker build -q -t myflow-infra . >/dev/null
    docker build -q -t myflow-rehearsal rehearsal >/dev/null
    docker network create rehearsal >/dev/null
    docker run -d --name vps --hostname vps --network rehearsal --privileged --cgroupns=private --tmpfs /run --tmpfs /tmp myflow-rehearsal >/dev/null
    docker run --rm -v rehearsal-keys:/keys --entrypoint sh myflow-infra -c "ssh-keygen -q -t ed25519 -N '' -f /keys/myflow_admin; cat /keys/myflow_admin.pub" \
        | docker exec -i vps sh -c 'cat > /home/myflow/.ssh/authorized_keys; chown myflow: /home/myflow/.ssh/authorized_keys'
    play
    ;;
again)
    play | tee /tmp/again.log | tail -4
    must "the second run changes nothing" grep -q 'changed=0 .*failed=0' /tmp/again.log
    ;;
check)
    must "your key connects" ssh_as myflow
    mustnt "root is refused" ssh_as root
    must "the environments exist" kube get namespace recette production monitoring
    must "GitHub may deploy in recette" deployer auth can-i create deployments -n recette
    mustnt "GitHub's recette key cannot touch production" deployer auth can-i create deployments -n production
    mustnt "nor read the secrets" deployer auth can-i get secrets -n recette
    mustnt "nor open a terminal in a container" deployer auth can-i create pods/exec -n recette
    mustnt "a container running as root is refused" kube -n recette run root --image=busybox --restart=Never
    ;;
down) down ;;
*) sed -n '2,3p' "$0"; exit 1 ;;
esac
