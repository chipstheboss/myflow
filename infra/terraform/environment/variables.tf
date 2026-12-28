variable "location" {
  description = "The Azure region. A student account allows only some of them."
  type        = string
}

variable "server_size" {
  type    = string
  default = "Standard_B2as_v2" # 2 processors, 8 GB of memory
}

variable "suffix" {
  description = "Makes the names unique in the world."
  type        = string
}

variable "admin_public_key" { type = string }

variable "admin_address" {
  description = "The only addresses that may use SSH."
  type        = string
}
