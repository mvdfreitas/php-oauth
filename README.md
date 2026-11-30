# php-oauth

Servidor OAuth2/OpenID Connect em PHP 8.5, organizado em MVC leve, sem framework. O projeto mantém compatibilidade com os endpoints legados usados pelo cliente de testes.

## Requisitos

- PHP 8.5+
- Extensões comuns: `curl`, `openssl`, `mbstring`, `sockets`
- Composer 2.x (opcional; existe fallback de autoload em `bootstrap/autoload.php`)

No ambiente deste projeto, use `c:\php\php.exe` para executar com PHP 8.5.

## Estrutura

```text
app/
  Client/          # Cliente MVC (controllers, services, sessão, views)
  Config/          # Configuração da aplicação, OAuth2, clientes e usuários
  Controllers/     # Controllers do servidor OAuth2/OIDC
  Core/            # Application, Router, Request, Response, View, Container
  Repositories/    # Persistência baseada em storage JSON
  Services/        # OAuth, JWT, SAML, TOTP, storage, tokens
  Views/           # Views do servidor e do cliente
bootstrap/         # Bootstrap do servidor e do cliente
public/            # Front controllers e shims legados
routes/            # Rotas do servidor e do cliente
scripts/           # Scripts utilitários
storage/           # Storage padrão do OAuth2
tests/             # Verificações automatizadas sem dependências externas
```

## Como executar

### Servidor

```bash
c:\php\php.exe -S localhost:8000 -t public
```

### Cliente

```bash
c:\php\php.exe -S localhost:8001 -t public public/client.php
```

URLs principais:

- Servidor: `http://localhost:8000`
- Cliente completo: `http://localhost:8001/oauth2_client.php`
- Cliente simples: `http://localhost:8001/callback.php`

## Endpoints

### MVC

- `GET|POST /authorize`
- `POST /token`
- `GET|POST /userinfo`
- `GET|POST /device`
- `GET|POST /device/verify`
- `POST /revoke`
- `POST /introspect`
- `GET /.well-known/openid-configuration`
- `GET /debug`

### Legado (compatibilidade)

- `GET|POST /oauth2_complete.php?action=...`
- `GET|POST /oauth2_server.php?action=...`

Actions suportadas: `authorize`, `token`, `userinfo`, `device`, `device_code`, `revoke`, `introspect`, `well-known`, `debug`. A action `clear_storage` permanece bloqueada no endpoint público.

## Storage

O storage padrão é `storage/oauth2_storage.json`. O caminho pode ser sobrescrito por `OAUTH_STORAGE_PATH`.

Legado suportado para leitura/migração:

- `session/oauth2_storage.json`
- `sys_get_temp_dir()/oauth2_storage_<USER>.json`

Migração manual:

```bash
c:\php\php.exe scripts/migrate_storage.php
```

## Credenciais de teste

Usuários:

- `usuario1` / `senha123` (com MFA/TOTP)
- `usuario2` / `senha456`

Cliente padrão:

- Client ID: `cliente_teste`
- Client Secret: `senha_secreta_123`

As credenciais do cliente ficam no servidor do cliente MVC; o navegador não recebe o secret.

## Fluxos cobertos

- Authorization Code + PKCE
- Implicit / Hybrid (OIDC)
- Password Grant
- Client Credentials
- Device Code
- Refresh Token
- Token Revocation
- Token Introspection
- JWT Bearer
- Token Exchange
- SAML2 Bearer

## Verificação

Lint:

```powershell
Get-ChildItem -Recurse -Filter *.php | ForEach-Object { c:\php\php.exe -l $_.FullName }
```

Suíte da fase 10:

```bash
c:\php\php.exe tests/verify_phase10.php
c:\php\php.exe tests/verify_legacy.php
```

Composer:

```bash
composer validate
composer dump-autoload -o
```

## Observações

- Projeto para desenvolvimento/testes; não usar em produção sem hardening adicional.
- O storage JSON é adequado para testes locais; produção deve usar persistência real.
- `usuario1` exige TOTP no fluxo interativo/device. Os segredos TOTP podem ser persistidos no storage para cenários de teste controlados.
