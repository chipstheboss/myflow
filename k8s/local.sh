#!/usr/bin/env bash
# The "dev" environment: a small cluster in Docker, on this computer or in CI. Nothing outside is contacted.
#   local.sh up                creates the cluster, once
#   local.sh deploy <commit>   starts the images myflow-app and myflow-web built here, under this name
#   local.sh rollback          returns to the version before
#   local.sh monitoring        adds Prometheus, Grafana, Loki and Alertmanager (2 GB of memory)
#   local.sh down              deletes the cluster
# Needs Docker, kubectl and k3d. Then open https://myflow.localhost:8443 (the browser warns: the certificate is only local).
set -euo pipefail
cd "$(dirname "$0")"
export KUBECONFIG=.dev-cluster.yaml
k3s=rancher/k3s:v1.37.4-k3s1 # the same version as in infra/group_vars/all.yml

case ${1:-} in
up)
    k3d cluster list myflow >/dev/null 2>&1 || k3d cluster create myflow --image "$k3s" --no-lb --api-port 127.0.0.1:6445 -p "127.0.0.1:8443:443@server:0:direct" --kubeconfig-update-default=false --timeout 180s
    k3d kubeconfig get myflow > "$KUBECONFIG"
    chmod 600 "$KUBECONFIG"
    until kubectl get namespace default >/dev/null 2>&1; do sleep 1; done
    kubectl apply -f - <<END
apiVersion: v1
kind: Namespace
metadata: { name: dev, labels: { pod-security.kubernetes.io/enforce: restricted } }
---
apiVersion: v1
kind: ConfigMap
metadata: { name: site, namespace: dev }
data: { host: myflow.localhost }
END
    # Made here, never shown, and deleted with the cluster.
    kubectl -n dev get secret myflow >/dev/null 2>&1 || kubectl apply -f - <<END
apiVersion: v1
kind: Secret
metadata: { name: myflow, namespace: dev }
stringData: { APP_KEY: "base64:$(openssl rand -base64 32)", DB_PASSWORD: "$(openssl rand -hex 18)" }
END
    # Traefik is installed by the cluster itself, a little later.
    until kubectl -n kube-system get deployment traefik >/dev/null 2>&1; do sleep 2; done
    kubectl -n kube-system rollout status deployment/traefik --timeout=180s
    ;;
deploy)
    release=${2:?commit}
    for name in app web; do docker tag "myflow-$name" "ghcr.io/chipstheboss/myflow-$name:$release"; done
    k3d image import -c myflow "ghcr.io/chipstheboss/myflow-app:$release" "ghcr.io/chipstheboss/myflow-web:$release"
    CURL_OPTIONS=-k CHECK_URL=https://myflow.localhost:8443 ./deploy.sh dev "$release"
    ;;
rollback) CURL_OPTIONS=-k CHECK_URL=https://myflow.localhost:8443 ./deploy.sh dev rollback ;;
monitoring)
    kubectl apply -f monitoring/base/namespace.yaml
    kubectl -n monitoring get secret grafana >/dev/null 2>&1 || kubectl apply -f - <<END
apiVersion: v1
kind: Secret
metadata: { name: grafana, namespace: monitoring }
stringData: { user: admin, password: "$(openssl rand -hex 12)" }
---
apiVersion: v1
kind: Secret
metadata: { name: alerts, namespace: monitoring }
stringData: { webhook: "${ALERT_WEBHOOK:-http://nowhere.invalid/}" }
END
    kubectl apply -k monitoring/base
    until kubectl get crd prometheusrules.monitoring.coreos.com probes.monitoring.coreos.com podmonitors.monitoring.coreos.com >/dev/null 2>&1; do sleep 3; done
    kubectl apply -k monitoring/local
    ;;
down) k3d cluster delete myflow ;;
*) sed -n '2,8p' "$0"; exit 1 ;;
esac
