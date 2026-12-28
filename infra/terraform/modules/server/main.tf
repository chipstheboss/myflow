# One Ubuntu server, with a public address and a name for each website.
resource "azurerm_public_ip" "site" {
  for_each            = var.sites
  name                = "${var.name}-${each.key}"
  resource_group_name = var.resource_group
  location            = var.location
  allocation_method   = "Static"
  sku                 = "Standard"
  domain_name_label   = each.value
  tags                = var.tags
}

resource "azurerm_network_interface" "this" {
  name                = "${var.name}-card"
  resource_group_name = var.resource_group
  location            = var.location
  tags                = var.tags

  dynamic "ip_configuration" {
    for_each = var.sites
    content {
      name                          = ip_configuration.key
      primary                       = ip_configuration.key == var.main_site
      subnet_id                     = var.subnet_id
      private_ip_address_allocation = "Dynamic"
      public_ip_address_id          = azurerm_public_ip.site[ip_configuration.key].id
    }
  }
}

resource "azurerm_linux_virtual_machine" "this" {
  name                            = var.name
  resource_group_name             = var.resource_group
  location                        = var.location
  size                            = var.size
  admin_username                  = var.admin_username
  disable_password_authentication = true
  network_interface_ids           = [azurerm_network_interface.this.id]
  tags                            = var.tags

  admin_ssh_key {
    username   = var.admin_username
    public_key = var.admin_public_key
  }

  os_disk {
    caching              = "ReadWrite"
    storage_account_type = "StandardSSD_LRS"
    disk_size_gb         = 30
  }

  source_image_reference {
    publisher = "Canonical"
    offer     = "ubuntu-24_04-lts"
    sku       = "server"
    version   = "latest"
  }

  lifecycle {
    # A newer Ubuntu image must not replace a running server.
    ignore_changes = [source_image_reference]
  }
}

# The databases, the logs and the measurements, apart from the system.
resource "azurerm_managed_disk" "data" {
  name                 = "${var.name}-data"
  resource_group_name  = var.resource_group
  location             = var.location
  storage_account_type = "StandardSSD_LRS"
  create_option        = "Empty"
  disk_size_gb         = var.data_disk_gb
  tags                 = var.tags
}

resource "azurerm_virtual_machine_data_disk_attachment" "data" {
  managed_disk_id    = azurerm_managed_disk.data.id
  virtual_machine_id = azurerm_linux_virtual_machine.this.id
  lun                = 0
  caching            = "ReadOnly"
}
