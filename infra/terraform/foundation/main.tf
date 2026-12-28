terraform {
  required_version = "~> 1.17"

  required_providers {
    azurerm = {
      source  = "hashicorp/azurerm"
      version = "~> 5.16"
    }
  }

  # Kept in Azure, and locked while somebody changes it. infra/cloud.sh gives the names.
  backend "azurerm" {
    container_name   = "state"
    key              = "foundation.tfstate"
    use_azuread_auth = true
  }
}

provider "azurerm" {
  features {}
  # A student account may not register every service of Azure: infra/cloud.sh registers those used here.
  resource_provider_registrations = "none"
  storage_use_azuread             = true
}

# What stays when the environment is destroyed: the passwords, and the identities GitHub uses.
data "azurerm_client_config" "me" {}

data "azurerm_resource_group" "this" {
  name = var.resource_group
}

locals {
  tags         = { project = "myflow", managed_by = "terraform" }
  environments = toset(["recette", "production"])
}

resource "azurerm_key_vault" "this" {
  name                       = "myflow-${var.suffix}"
  resource_group_name        = data.azurerm_resource_group.this.name
  location                   = data.azurerm_resource_group.this.location
  tenant_id                  = data.azurerm_client_config.me.tenant_id
  sku_name                   = "standard"
  rbac_authorization_enabled = true
  soft_delete_retention_days = 7
  tags                       = local.tags
}

resource "azurerm_role_assignment" "owner" {
  scope                = azurerm_key_vault.this.id
  role_definition_name = "Key Vault Secrets Officer"
  principal_id         = data.azurerm_client_config.me.object_id
}

# GitHub proves which environment it deploys, and receives an identity for a few minutes: no password is stored there.
resource "azurerm_user_assigned_identity" "deployer" {
  for_each            = local.environments
  name                = "myflow-deploys-${each.key}"
  resource_group_name = data.azurerm_resource_group.this.name
  location            = data.azurerm_resource_group.this.location
  tags                = local.tags
}

resource "azurerm_federated_identity_credential" "github" {
  for_each                  = local.environments
  name                      = "github-${each.key}"
  user_assigned_identity_id = azurerm_user_assigned_identity.deployer[each.key].id
  issuer                    = "https://token.actions.githubusercontent.com"
  audience                  = ["api://AzureADTokenExchange"]
  subject                   = "repo:${var.github_repository}:environment:${each.key}"
}

# Each identity reads one secret: how to reach its own environment.
resource "azurerm_role_assignment" "deployer" {
  for_each             = local.environments
  scope                = "${azurerm_key_vault.this.id}/secrets/kubeconfig-${each.key}"
  role_definition_name = "Key Vault Secrets User"
  principal_id         = azurerm_user_assigned_identity.deployer[each.key].principal_id
  principal_type       = "ServicePrincipal"
}
