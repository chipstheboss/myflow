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
    key              = "environment.tfstate"
    use_azuread_auth = true
  }
}

provider "azurerm" {
  features {}
  # A student account may not register every service of Azure: infra/cloud.sh registers those used here.
  resource_provider_registrations = "none"
  storage_use_azuread             = true
}

locals {
  tags = { project = "myflow", managed_by = "terraform" }
}

resource "azurerm_resource_group" "this" {
  name     = "myflow-environment"
  location = var.location
  tags     = local.tags
}

module "network" {
  source         = "../modules/network"
  name           = "myflow"
  resource_group = azurerm_resource_group.this.name
  location       = azurerm_resource_group.this.location
  tags           = local.tags

  doors = {
    web = { priority = 100, from = "Internet", ports = ["80", "443"] }
    # GitHub deploys through here. Its address changes, so the key it holds is what protects this door.
    kubernetes = { priority = 110, from = "Internet", ports = ["6443"] }
    ssh        = { priority = 120, from = var.admin_address, ports = ["22"] }
  }
}

module "server" {
  source           = "../modules/server"
  name             = "myflow"
  resource_group   = azurerm_resource_group.this.name
  location         = azurerm_resource_group.this.location
  tags             = local.tags
  subnet_id        = module.network.subnet_id
  size             = var.server_size
  admin_username   = "myflow"
  admin_public_key = var.admin_public_key
  data_disk_gb     = 32
  main_site        = "production"
  sites = {
    production = "myflow-${var.suffix}"
    recette    = "myflow-recette-${var.suffix}"
  }
}
