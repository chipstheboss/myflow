output "address" {
  value      = azurerm_public_ip.site[var.main_site].ip_address
  depends_on = [azurerm_virtual_machine_data_disk_attachment.data]
}

output "private_address" {
  value = one([for c in azurerm_network_interface.this.ip_configuration : c.private_ip_address if c.primary])
}

output "hosts" {
  value = { for site, ip in azurerm_public_ip.site : site => ip.fqdn }
}
