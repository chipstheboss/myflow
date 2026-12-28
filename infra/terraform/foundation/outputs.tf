output "key_vault" { value = azurerm_key_vault.this.name }
output "tenant_id" { value = data.azurerm_client_config.me.tenant_id }
output "subscription_id" { value = data.azurerm_client_config.me.subscription_id }
output "client_ids" { value = { for name, identity in azurerm_user_assigned_identity.deployer : name => identity.client_id } }
