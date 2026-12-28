variable "resource_group" { type = string }
variable "suffix" { type = string }

variable "github_repository" {
  description = "With the numbers of the owner and of the repository, as GitHub writes them since July 2026: a name can be reused by somebody else, a number cannot."
  type        = string
  default     = "chipstheboss@194699905/myflow@1513011447"
}
