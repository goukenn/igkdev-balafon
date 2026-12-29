# BALAFON CORE - CHANGE LOG

## [Unreleased]

### SECURITY
- `login($login, $password)` refuses an account which has an authenticator code: the password alone no longer opens its session. Check the password with `checkLogin()`, then the code, then call `login($user)`. `PasswordSignIn::CodeRequired()` tells why the sign-in was refused.

## [18.0.0.0123] - 2025-12-25
- fix project css distribution 

## [18.0.0.0123] - 2024-02-08

### FIXED
- update explode tag definition with active attribute reading. Now we can pass @active attribute in attribute definition.

# [8.0.0]

- initial release
