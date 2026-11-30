# php-oauth

Servidor OAuth2/OpenID Connect em PHP 8.5, organizado em MVC leve, sem framework. O projeto mantém compatibilidade com os endpoints legados usados pelo cliente de testes.

Para um passo a passo completo de execução e uso da interface, veja o [Manual do Usuário](MANUAL_USUARIO.md).

## Requisitos

- PHP 8.5+
- Extensões comuns: `curl`, `openssl`, `mbstring`, `sockets`
- Composer 2.x (necessário para PHPStan/PHPUnit; existe fallback de autoload em `bootstrap/autoload.php`)

No ambiente deste projeto, use `c:\php\php.exe` para executar com PHP 8.5.

## Estrutura

```text
app/
  Client/          # Cliente MVC (controllers, services, sessão, views)
  Config/          # Configuração da aplicação, OAuth2, clientes e usuários
  Controllers/     # Controllers do servidor OAuth2/OIDC
  Core/            # Application, Router, Request, Response, View, Container
  Middleware/      # Middlewares globais (headers de segurança e cache OAuth2)
  Repositories/    # Persistência baseada em storage JSON
  Services/        # OAuth, JWT, SAML, TOTP, storage, tokens
  ValueObjects/    # DTOs imutáveis
  Views/           # Views do servidor e do cliente
bootstrap/         # Bootstrap do servidor e do cliente
public/            # Front controllers e shims legados
routes/            # Rotas do servidor e do cliente
scripts/           # Scripts utilitários
storage/           # Storage padrão do OAuth2 (ignorado pelo Git)
tests/             # PHPUnit + verificações ponta a ponta da fase 10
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

- `session/oauth2_storage.json` (não versionado)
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

Lint (excluindo `vendor/`):

```powershell
Get-ChildItem -Recurse -Filter *.php | Where-Object { $_.FullName -notmatch '\\vendor\\' } | ForEach-Object { c:\php\php.exe -l $_.FullName }
```

Ferramentas (use o PHP 8.5 explícito neste ambiente):

```bash
c:\php\php.exe C:\composer\composer.phar validate --strict --no-check-publish
c:\php\php.exe C:\composer\composer.phar dump-autoload -o
c:\php\php.exe C:\composer\composer.phar analyse
c:\php\php.exe C:\composer\composer.phar test
c:\php\php.exe C:\composer\composer.phar verify
c:\php\php.exe C:\composer\composer.phar check
```

`verify` executa `tests/verify_phase10.php` e `tests/verify_legacy.php` com storage temporário e servidores efêmeros nas portas `8100`/`8101`. `check` executa análise estática, PHPUnit e as duas suítes de verificação.

O PHPStan roda em `level: max` com `phpVersion: 80500`. O arquivo `phpstan-baseline.neon` congela apenas a dívida estática pré-existente; qualquer erro novo falha a análise.

PHPUnit:

```bash
c:\php\php.exe vendor\bin\phpunit
```

## Observações

- Projeto para desenvolvimento/testes; não usar em produção sem hardening adicional.
- O storage JSON é adequado para testes locais; produção deve usar persistência real.
- `usuario1` exige TOTP no fluxo interativo/device. Os segredos TOTP podem ser persistidos no storage para cenários de teste controlados.
