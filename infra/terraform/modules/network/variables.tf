variable "name" { type = string }
variable "resource_group" { type = string }
variable "location" { type = string }
variable "tags" { type = map(string) }

variable "address_space" {
  type    = string
  default = "10.10.0.0/16"
}

variable "doors" {
  description = "Who may come in, and to which ports."
  type = map(object({
    priority = number
    from     = string
    ports    = list(string)
  }))
}
