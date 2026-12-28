variable "name" { type = string }
variable "resource_group" { type = string }
variable "location" { type = string }
variable "tags" { type = map(string) }
variable "subnet_id" { type = string }
variable "size" { type = string }
variable "admin_username" { type = string }
variable "admin_public_key" { type = string }
variable "data_disk_gb" { type = number }

variable "sites" {
  description = "For each website, the first part of its name: <label>.<region>.cloudapp.azure.com"
  type        = map(string)
}

variable "main_site" {
  description = "The website whose address the server also uses to go out."
  type        = string
}
