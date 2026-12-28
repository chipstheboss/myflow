#!/usr/bin/env bash
# Creates or destroys everything MyFlow needs at Azure. Safe to run again. Costs money while the server runs.
#   cloud.sh first      once: the storage of Terraform's state, the key vault and the identities of GitHub
#   cloud.sh up         the network, the server, the cluster and the monitoring, with one command
#   cloud.sh plan       shows what "up" would change at Azure, and changes nothing
#   cloud.sh down       destroys all of it, databases included. What "first" created stays
#   cloud.sh stop       switches the server off, to pay only for its disks and addresses. "start" switches it on
#   cloud.sh kubectl …  runs kubectl on the server, as administrator
#   cloud.sh grafana    shows the password, then opens Grafana on http://localhost:3000 until Ctrl+C
# Needs: az (after "az login"), terraform, Docker and openssl.
set -euo pipefail
export MSYS_NO_PATHCONV=1
cd "$(dirname "$0")"
here=$(pwd -W 2>/dev/null || pwd)

region=${MYFLOW_REGION:-polandcentral} # a student account allows only a few regions, and not every server in each
group=myflow-foundation
key=$HOME/.ssh/myflow_admin

say() { echo "== $*"; }
# az.exe ends its lines like Windows does.
azure() { az "$@" --only-show-errors | tr -d '\r'; }
tf() { local dir=$1; shift; terraform -chdir="terraform/$dir" "$@"; }

subscription=$(azure account show --query id -o tsv) || { echo "Run: az login" >&2; exit 1; }
export ARM_SUBSCRIPTION_ID=$subscription
# Names must be unique in the world: this one always gives the same for one account, without showing it.
suffix=$(printf '%s' "$subscription" | openssl dgst -sha256 | sed 's/.*= *//' | cut -c1-8)
storage=myflowstate$suffix
vault=myflow-$suffix

connect() { tf "$1" init -input=false -upgrade=false -backend-config="resource_group_name=$group" -backend-config="storage_account_name=$storage" >/dev/null; }
output() { tf environment output "-$1" "$2" | tr -d '\r'; }

environment_variables() {
    export TF_VAR_location=$region TF_VAR_suffix=$suffix
    TF_VAR_admin_public_key=$(tr -d '\r' < "$key.pub")
    # Only the network of this computer's internet provider may use SSH, and with the key: many providers change the exact address all the time.
    # With a fixed address, give it: MYFLOW_ADMIN_ADDRESS=203.0.113.7/32
    TF_VAR_admin_address=${MYFLOW_ADMIN_ADDRESS:-$(curl -fsS --max-time 10 https://checkip.amazonaws.com | cut -d. -f1,2).0.0/16}
    export TF_VAR_admin_public_key TF_VAR_admin_address
}

# The value of a secret. The first time, "make" invents it.
secret() {
    local name=$1 value
    shift
    if ! value=$(azure keyvault secret show --vault-name "$vault" -n "$name" --query value -o tsv 2>/dev/null) || [ -z "$value" ]; then
        value=$("$@")
        save "$name" <<<"$value"
    fi
    printf '%s' "$value"
}
# Through a file, because a command line can be read by other programs.
save() {
    local file
    file=$(mktemp)
    tr -d '\n' > "$file"
    azure keyvault secret set --vault-name "$vault" -n "$1" --file "$(cygpath -m "$file" 2>/dev/null || echo "$file")" --encoding utf-8 -o none
    rm -f "$file"
}
new_app_key() { echo "base64:$(openssl rand -base64 32)"; }
new_password() { openssl rand -hex 18; }
no_webhook() { echo http://nowhere.invalid/; }

# Our own identifier, read in the pass Azure gave us: a school's directory can refuse to be asked.
me() {
    local claims
    claims=$(azure account get-access-token --query accessToken -o tsv | cut -d. -f2 | tr '_-' '/+')
    while [ $((${#claims} % 4)) -ne 0 ]; do claims+='='; done
    base64 -d <<<"$claims" | grep -oE '"oid":"[^"]+"' | cut -d'"' -f4
}

on_server() { ssh -i "$key" -o IdentitiesOnly=yes -o StrictHostKeyChecking=accept-new "myflow@$(output raw address)" "$@"; }

first() {
    say "Azure services this project uses"
    for service in Network Compute Storage KeyVault ManagedIdentity; do azure provider register -n "Microsoft.$service" --wait -o none & done
    wait
    say "Terraform's state"
    azure group create -n "$group" -l "$region" -o none
    azure storage account create -n "$storage" -g "$group" -l "$region" --sku Standard_LRS --min-tls-version TLS1_2 \
        --allow-blob-public-access false --allow-shared-key-access false -o none
    # An old state can be found again after a mistake.
    azure storage account blob-service-properties update -g "$group" --account-name "$storage" --enable-versioning true -o none
    azure role assignment create --assignee-object-id "$(me)" --assignee-principal-type User --role "Storage Blob Data Contributor" \
        --scope "$(azure storage account show -n "$storage" -g "$group" --query id -o tsv)" -o none
    # Azure needs a moment to apply a new right.
    until azure storage container create -n state --account-name "$storage" --auth-mode login -o none 2>/dev/null; do sleep 5; done
    say "Key vault and identities of GitHub"
    until connect foundation; do sleep 5; done
    tf foundation apply -input=false -auto-approve -var "resource_group=$group" -var "suffix=$suffix"
    mkdir -p "$HOME/.ssh"
    [ -f "$key" ] || ssh-keygen -q -t ed25519 -N '' -C myflow -f "$key"
    say "Copy these in GitHub: Settings, Secrets and variables, Actions, Variables. None is a password."
    echo "AZURE_TENANT_ID=$(tf foundation output -raw tenant_id)"
    echo "AZURE_SUBSCRIPTION_ID=$(tf foundation output -raw subscription_id)"
    echo "KEY_VAULT=$vault"
    echo "And one AZURE_CLIENT_ID in each environment (Settings, Environments):"
    tf foundation output client_ids
}

configure() {
    say "Server"
    local out secrets
    out=$(mktemp -d)
    # shellcheck disable=SC2064 # this directory, now
    trap "rm -rf '$out'" EXIT
    secrets=$(printf '{"app-key-recette":"%s","app-key-production":"%s","db-password-recette":"%s","db-password-production":"%s","grafana-password":"%s","alert-webhook":"%s"}' \
        "$(secret app-key-recette new_app_key)" "$(secret app-key-production new_app_key)" \
        "$(secret db-password-recette new_password)" "$(secret db-password-production new_password)" \
        "$(secret grafana-password new_password)" "$(secret alert-webhook no_webhook)")
    docker build -q -t myflow-infra . >/dev/null
    SERVER_ADDRESS=$(output raw address) SERVER_PRIVATE_ADDRESS=$(output raw private_address) SITE_HOSTS=$(output json hosts) SITE_SECRETS=$secrets SERVER_USER=myflow \
        docker run --rm -e SERVER_ADDRESS -e SERVER_PRIVATE_ADDRESS -e SITE_HOSTS -e SITE_SECRETS -e SERVER_USER \
        -v "$here/..:/repo:ro" -v "$(cygpath -m "$HOME" 2>/dev/null || echo "$HOME")/.ssh:/keys:ro" -v "$(cygpath -m "$out" 2>/dev/null || echo "$out"):/out" \
        myflow-infra -i inventory.yml server.yml
    say "Keys of GitHub"
    for environment in recette production; do
        azure keyvault secret set --vault-name "$vault" -n "kubeconfig-$environment" --encoding utf-8 -o none \
            --file "$(cygpath -m "$out/kubeconfig-$environment" 2>/dev/null || echo "$out/kubeconfig-$environment")"
    done
}

case ${1:-} in
first) first ;;
plan) connect environment; environment_variables; tf environment plan -input=false ;;
up)
    started=$SECONDS
    connect environment
    environment_variables
    say "Network and server"
    tf environment apply -input=false -auto-approve
    configure
    say "Ready in $(((SECONDS - started) / 60)) minutes. Now start the websites: GitHub, Actions, CI, Run workflow."
    output json hosts
    ;;
down)
    connect environment
    environment_variables
    # Shows the list and waits for "yes", unless --yes is given.
    if [ "${2:-}" = --yes ]; then set -- -auto-approve; else set --; fi
    tf environment destroy "$@"
    ;;
stop) azure vm deallocate -g myflow-environment -n myflow -o none; say "off" ;;
start) azure vm start -g myflow-environment -n myflow -o none; say "on" ;;
kubectl) shift; connect environment; on_server sudo k3s kubectl "$@" ;;
grafana)
    connect environment
    echo "http://localhost:3000   admin   $(secret grafana-password false)"
    address=$(on_server sudo k3s kubectl -n monitoring get service prometheus-grafana -o 'jsonpath={.spec.clusterIP}')
    ssh -i "$key" -o IdentitiesOnly=yes -N -L "127.0.0.1:3000:$address:80" "myflow@$(output raw address)"
    ;;
*) sed -n '2,11p' "$0"; exit 1 ;;
esac
