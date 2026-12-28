# Only once the doors are closed, so that a server never starts without them.
output "subnet_id" {
  value      = azurerm_subnet.servers.id
  depends_on = [azurerm_subnet_network_security_group_association.servers]
}
