# Plano de Refatoração para Padrão MVC - PHP 8.5

## 1. Análise do Projeto Atual

### Estado Atual (após fases 1-10)
- **Composer** - `composer.json` com PSR-4 `App\` → `app/` e autoload de `app/Helpers/functions.php`
- **Namespaces** - Código novo com `declare(strict_types=1);` em todos os arquivos PHP do projeto (exceto artefatos legados fora do escopo MVC, quando houver)
- **Arquitetura em camadas** - `Config`, `Contracts`, `Enums`, `Helpers`, `Services`, `Models`, `ValueObjects`, `Repositories` e `Client` implementados
- **Legado compatível** - `server/oauth2_complete.php` e `server/oauth2_server.php` permanecem como referência; `public/oauth2_*.php` e `client/*.php` funcionam como shims para a aplicação MVC
- **Controllers** - Implementados e registrados no bootstrap com injeção via `Container` (fase 6)
- **Views** - Sistema simples de templates implementado (fase 7)
- **Rotas e ponto de entrada** - `routes/api.php`, `routes/web.php`, `public/index.php` e compatibilidade legada implementados (fases 8 e 9)
- **Cliente MVC** - `app/Client/`, `routes/client.php`, `bootstrap/client.php`, `public/client.php` e views em `app/Views/client/`, com compatibilidade via `client/*.php` (fase 9)
- **Storage** - `StorageService` com escrita atômica; storage padrão em `storage/oauth2_storage.json`, com suporte a `OAUTH_STORAGE_PATH` e migração/fallback do legado (fase 10)
- **Verificação** - Suíte automatizada da fase 10 cobre fluxos OAuth2/OIDC, SAML assinado, storage e compatibilidade legada dos shims/endpoints

### Pontos a refatorar
1. **Separação de responsabilidades** - Camadas de domínio, controllers, views, rotas e front controller concluídas; cliente migrado na fase 9 com shims de compatibilidade
2. **Namespaces** - Concluído com PSR-4
3. **Composer** - Concluído com autoload PSR-4 e autoload otimizado
4. **Organização** - Concluído para `app/` e `client/`; `server/` permanece na estrutura legada
5. **Nomenclatura** - Concluído no código novo (PascalCase para classes, `final`/`readonly` quando aplicável)
6. **Reutilização** - Concluído com services, helpers, repositories e value objects

## 2. Novas Features PHP 8.5 a Utilizar

| Feature | Onde aplicar | Justificativa |
| :-- | :-- | :-- |
| `readonly` classes e propriedades | DTOs, Value Objects, Configurações e modelos imutáveis. | Garante imutabilidade e previne alterações acidentais em objetos sensíveis (Tokens, Claims, etc). |
| Enums (Backed Enums) | `GrantType`, `ResponseType`, `TokenType`, `ErrorCode` | Substitui strings mágicas por tipos fortes, melhorando autocomplete e validação. |
| Property Hooks | Entidades/Models que precisem de normalização (ex: escopos) | Elimina getters/setters verbosos sem perder controle sobre os dados. |
| Visibilidade assimétrica | Propriedades que precisam ser lidas externamente, mas modificadas apenas internamente | Ótimo para services e repositórios, evitando métodos `get` desnecessários. |
| Atributos (`#[...]`) | Rotas, Middlewares, Permissões e Validações | Permite definir rotas diretamente nos controllers ao invés de um arquivo gigante de rotas. |
| `match`, constructor promotion, `first-class callable syntax` | Em todo o código novo | Já utilizado em projetos modernos, deixa o código mais limpo. |
| `array_first()` e `array_last()` | Manipulação de arrays (tokens, scopes) | Mais legível que `reset()/end()` ou indexação manual. |
| Pipe Operator (`\|>`) | Transformações de dados (ex: parsing de scope, filtragem de claims) | Melhora a fluidez e legibilidade de pipelines. |

## 3. Nova Estrutura Proposta

```text
php-oauth/
├── app/
│   ├── Attributes/      # Atributos para rotas/middlewares (ex: #[Route], #[Middleware])
│   ├── Config/           # Configurações da aplicação
│   ├── Contracts/        # Interfaces para Services/Repositories (facilita injeção de dependência)
│   ├── Controllers/      # Controllers (Auth, Token, UserInfo, WellKnown, etc.)
│   ├── Core/            # Núcleo da aplicação (Router, Application, Request, Response)
│   ├── Enums/           # Enums para tipos do OAuth2
│   ├── Helpers/         # Funções auxiliares
│   ├── Middleware/      # Middlewares
│   ├── Models/          # Models/Entities (Client, User, Token, etc.)
│   ├── Repositories/    # Repositórios para acesso a dados
│   ├── Services/        # Regras de negócio (OAuthService, JwtService, TotpService, etc.)
│   ├── ValueObjects/    # DTOs imutáveis com readonly classes
│   └── Views/           # Views (templates HTML)
├── bootstrap/           # Arquivos de inicialização
├── public/              # Ponto de entrada web (index.php, assets)
├── routes/              # Definição de rotas
├── storage/             # Arquivos de armazenamento (migrado de session/)
├── tests/               # Testes PHPUnit (futuro)
├── vendor/              # Composer dependencies
├── composer.json
└── README.md
```

## 4. Composer.json Proposto

```json
{
    "name": "projeto/php-oauth",
    "description": "Servidor OAuth2 completo em PHP 8.5",
    "type": "project",
    "require": {
        "php": "^8.5"
    },
    "autoload": {
        "psr-4": {
            "App\\": "app/"
        },
        "files": [
            "app/Helpers/functions.php"
        ]
    },
    "config": {
        "optimize-autoloader": true,
        "sort-packages": true,
        "platform": {
            "php": "8.5.0"
        }
    },
    "scripts": {
        "start": "php -S localhost:8000 -t public",
        "dump": "composer dump-autoload -o"
    }
}
```

## 5. Exemplos de Implementação com PHP 8.5

### Enum
```php
<?php

declare(strict_types=1);

namespace App\Enums;

enum GrantType: string
{
    case AUTHORIZATION_CODE = 'authorization_code';
    case REFRESH_TOKEN = 'refresh_token';
    case CLIENT_CREDENTIALS = 'client_credentials';
    case PASSWORD = 'password';
    case DEVICE_CODE = 'urn:ietf:params:oauth:grant-type:device_code';
    case JWT_BEARER = 'urn:ietf:params:oauth:grant-type:jwt-bearer';
    case TOKEN_EXCHANGE = 'urn:ietf:params:oauth:grant-type:token-exchange';
    case SAML2_BEARER = 'urn:ietf:params:oauth:grant-type:saml2-bearer';
}
```

### Value Object com readonly class
```php
<?php

declare(strict_types=1);

namespace App\ValueObjects;

readonly class TokenResponse
{
    public function __construct(
        public string $accessToken,
        public string $tokenType,
        public int $expiresIn,
        public ?string $refreshToken = null,
        public string $scope = '',
        public ?string $idToken = null,
    ) {}
}
```

### Atributo para rotas
```php
<?php

declare(strict_types=1);

namespace App\Attributes;

#[\Attribute(\Attribute::TARGET_METHOD | \Attribute::IS_REPEATABLE)]
readonly class Route
{
    public function __construct(
        public string $method,
        public string $path,
    ) {}
}
```

### Controller utilizando atributos
```php
<?php

declare(strict_types=1);

namespace App\Controllers\Auth;

use App\Attributes\Route;
use App\Core\Controller;

final readonly class AuthorizeController extends Controller
{
    #[Route(method: 'GET', path: '/authorize')]
    #[Route(method: 'POST', path: '/authorize')]
    public function index(): void
    {
        // ...
    }
}
```

## 6. Plano de Execução (Fases)

### Fase 1: Preparação e Configuração
- [x] **1.1** Validar versão do PHP localmente (`php -v`) antes de iniciar. Garantir que o ambiente rode PHP 8.5.
- [x] **1.2** Criar `composer.json` com autoload PSR-4 (conforme proposto acima)
- [x] **1.3** Criar estrutura de pastas base (app/, public/, routes/, storage/, bootstrap/)
- [x] **1.4** Configurar `.gitignore` adequado
- [x] **1.5** Adicionar `declare(strict_types=1);` como regra obrigatória em todos os arquivos

### Fase 2: Núcleo da Aplicação
- [x] **2.1** Criar `app/Core/Application.php` - Classe principal
- [x] **2.2** Criar `app/Core/Router.php` - Sistema de rotas com suporte a atributos (reflection)
- [x] **2.3** Criar `app/Core/Request.php` - Abstração de requisição
- [x] **2.4** Criar `app/Core/Response.php` - Abstração de resposta
- [x] **2.5** Criar `app/Core/Controller.php` - Base Controller
- [x] **2.6** Criar `bootstrap/app.php` - Bootstrap da aplicação

### Fase 3: Configuração, Enums, Attributes e Helpers
- [x] **3.1** Migrar configurações para `app/Config/`
  - `App.php` - Configurações gerais
  - `OAuth.php` - Configurações OAuth2
  - `Clients.php` - Clientes cadastrados
  - `Users.php` - Usuários cadastrados
- [x] **3.2** Criar Enums em `app/Enums/` (GrantType, ResponseType, TokenType, ErrorCode)
- [x] **3.3** Criar Attributes em `app/Attributes/` (Route, Middleware)
- [x] **3.4** Criar Contracts/Interfaces em `app/Contracts/`
- [x] **3.5** Criar `app/Helpers/functions.php` - Helpers globais

### Fase 4: Services (Regras de Negócio)
- [x] **4.1** `app/Services/OAuth/OAuthService.php` - Lógica principal OAuth2 (usar `match` para grant types)
- [x] **4.2** `app/Services/Jwt/JwtService.php` - Gerenciamento JWT
- [x] **4.3** `app/Services/Totp/TotpService.php` - TOTP/MFA
- [x] **4.4** `app/Services/Storage/StorageService.php` - Gerenciamento de storage
- [x] **4.5** `app/Services/Saml/SamlService.php` - SAML 2.0
- [x] **4.6** `app/Services/Token/TokenService.php` - Geração e validação de tokens
- [x] **4.7** Utilizar Enums em vez de strings mágicas

### Fase 5: Models, ValueObjects e Repositories
- [x] **5.1** Criar ValueObjects imutáveis com `readonly` em `app/ValueObjects/`
- [x] **5.2** Criar Models simples
  - `app/Models/Client.php`
  - `app/Models/User.php`
  - `app/Models/AuthorizationCode.php`
  - `app/Models/AccessToken.php`
- [x] **5.3** Criar Repositories para abstrair acesso a dados
  - `app/Repositories/ClientRepository.php`
  - `app/Repositories/UserRepository.php`
  - `app/Repositories/TokenRepository.php`
  - `app/Repositories/AuthCodeRepository.php`
- [x] **5.4** Utilizar property hooks caso algum modelo precise de computação

> **Status atual:** fases 1-10 concluídas. Próximo passo sugerido: configurar análise estática (PHPStan/Psalm nível alto) e ampliar cobertura automatizada em CI.

### Fase 6: Controllers
- [x] **6.1** `app/Controllers/Auth/AuthorizeController.php` - Endpoint authorize (usar atributos #[Route])
- [x] **6.2** `app/Controllers/Auth/TokenController.php` - Endpoint token
- [x] **6.3** `app/Controllers/Auth/UserInfoController.php` - Endpoint userinfo
- [x] **6.4** `app/Controllers/Auth/DeviceController.php` - Device Flow
- [x] **6.5** `app/Controllers/Auth/RevokeController.php` - Token revocation
- [x] **6.6** `app/Controllers/Auth/IntrospectController.php` - Token introspection
- [x] **6.7** `app/Controllers/Discovery/WellKnownController.php` - .well-known/openid-configuration
- [x] **6.8** `app/Controllers/Debug/DebugController.php` - Página de debug
- [x] **6.9** Tornar controllers `final` quando não forem herdados, usar constructor promotion

### Fase 7: Views e Templates
- [x] **7.1** Criar sistema de views simples (`app/Core/View.php`, layout, partials e helper `escape()`)
- [x] **7.2** Migrar HTML inline para templates
  - `app/Views/auth/login.php`
  - `app/Views/auth/consent.php`
  - `app/Views/auth/totp.php`
  - `app/Views/auth/totp-enroll.php`
  - `app/Views/auth/device.php`
  - `app/Views/debug/index.php`
- [x] **7.3** Integrar views nos controllers (authorize com login/MFA/consentimento, device verify e debug com negociação de conteúdo)

### Fase 8: Rotas e Ponto de Entrada
- [x] **8.1** Criar `routes/web.php` - Rotas web (authorize, device verify, debug)
- [x] **8.2** Criar `routes/api.php` - Rotas API OAuth2 (token, userinfo, device, revoke, introspect, discovery)
- [x] **8.3** Criar `public/index.php` - Front controller
- [x] **8.4** Criar `public/oauth.php` e shims `public/oauth2_complete.php` / `public/oauth2_server.php` para compatibilidade com URLs antigas
- [x] **8.5** Extrair `DeviceVerifyController` para separar a tela web do endpoint OAuth2 de device authorization

### Fase 9: Migração do Cliente
- [x] **9.1** Reorganizar `client/` seguindo MVC também (opcional mas recomendado)
- [x] **9.2** Mover a lógica para `app/Client/` mantendo `client/` como shims de compatibilidade
- [x] **9.3** Criar bootstrap, rotas e front controller do cliente (`bootstrap/client.php`, `routes/client.php`, `public/client.php`)
- [x] **9.4** Migrar services, controllers, sessão, comando CLI e views dos fluxos do cliente
- [x] **9.5** Validar comunicação ponta a ponta com o servidor legado (`oauth2_complete.php?action=...`)

### Fase 10: Testes e Ajustes
- [x] **10.1** Testar todos os fluxos OAuth2 (suíte `tests/verify_phase10.php` cobrindo discovery, authorization code/PKCE, userinfo, introspection, refresh, revogação, implicit, hybrid, MFA/TOTP, password, client credentials, JWT Bearer, device, token exchange e SAML2 Bearer)
- [x] **10.2** Verificar compatibilidade de URLs (shims do cliente e entry points públicos validados; `tests/verify_legacy.php` cobre endpoints legados e cliente shim)
- [x] **10.3** Migrar storage de `session/oauth2_storage.json` para `storage/` (`App::storagePath()` usa `storage/oauth2_storage.json`, suporta `OAUTH_STORAGE_PATH`, shims legados leem fallback e `scripts/migrate_storage.php` migra dados)
- [x] **10.4** Atualizar README.md
- [x] **10.5** Verificar com `php -l` em todos os arquivos PHP do projeto (incluindo `scripts/` e `tests/`)
- [x] **10.6** Checar por possíveis deprecações PHP 8.5 (`tests/verify_phase10.php` e `tests/verify_legacy.php` convertem warnings/deprecações em falha; execução limpa no PHP 8.5.13)
- [x] **10.7** Rodar `composer dump-autoload -o`

## 7. Checklist de Validação

> Os itens de fluxo abaixo foram validados na camada de serviços (`verify_phase4.php`, `verify_saml.php`), via despacho `Router`/`Application` (`verify_phase6.php`), pelos entry points públicos da fase 8 (`verify_phase8.php`) e, após a fase 9, também pelo cliente MVC e seus shims legados (`client/oauth2_client.php`, `client/callback.php`, `client/device_cli.php`).

- [x] `composer dump-autoload -o` funciona sem erros
- [x] Todos os 103 arquivos de `app/`, `bootstrap/`, `routes/` e `public/` possuem `declare(strict_types=1);`
- [x] Enums utilizados ao invés de strings mágicas onde apropriado
- [x] Value Objects imutáveis com `readonly` para dados sensíveis
- [x] Suporte a atributos para rotas implementado
- [x] Todos os endpoints OAuth2 funcionam via despacho `Router`/`Application` (fase 6)
- [x] Views HTML renderizam com escape e sem exposição de segredos (fase 7)
- [x] Front controller e URLs legadas funcionam via `public/` (fase 8)
- [x] Fluxo Authorization Code funciona (serviços)
- [x] Fluxo PKCE funciona (serviços)
- [x] MFA/TOTP funciona (serviços)
- [x] Device Flow funciona (serviços)
- [x] Token Exchange funciona (serviços)
- [x] SAML2 Bearer funciona (serviços)
- [x] Token Introspection funciona (serviços)
- [x] Token Revocation funciona (serviços)
- [x] Cliente legado `client/` se comunica com o servidor via shims MVC (validação ponta a ponta na fase 9)
- [x] Cliente migrado para `app/Client/` com controllers, services, sessão, views e CLI (fase 9)
- [x] URLs legadas do cliente preservadas por `client/*.php` e `public/client.php` (fase 9)
- [x] Segredos do cliente mantidos no servidor do cliente, sem exposição ao navegador (fase 9)
- [x] Storage persiste corretamente
- [x] Sem warnings/erros PHP nos arquivos novos (`php -l` + scripts)
- [ ] PHPStan/Psalm configurado para PHP 8.5 (futuro)

## 8. Riscos e Mitigações

| Risco | Impacto | Mitigação |
|-------|---------|-----------|
| Quebrar fluxos existentes | Alto | Manter compatibilidade com URLs antigas, testar cada fluxo |
| Perda de dados de storage | Alto | Copiar `session/oauth2_storage.json` para novo local antes de migrar |
| Complexidade excessiva | Médio | Seguir princípio KISS, não over-engineerizar, migração gradual |
| Incompatibilidade com cliente | Alto | Manter mesma interface de API |
| Incompatibilidade com PHP 8.5 | Alto | Testar ambiente local primeiro, usar PHPStan para detectar issues |

## 9. Recomendações Adicionais

- **Strict Types**: `declare(strict_types=1);` em absolutamente todos os arquivos PHP novos.
- **Testar o ambiente**: Antes de refatorar, rode o projeto atual com PHP 8.5 para identificar qualquer deprecação ou warning.
- **Migração gradual**: Não tente converter tudo de uma vez para atributos. Comece pelo core (Router + Controllers principais) e vá expandindo. Mantenha compatibilidade com rotas registradas manualmente enquanto migra.
- **Ferramentas**: Adicionar `phpstan/phpstan` com `phpVersion: 80500` e `rector/rector` configurado para PHP 8.5 para automatizar atualizações.
- **Performance**: O autoload otimizado (`composer dump-autoload -o`) combinado com OPcache irá trazer bons ganhos.
- **Segurança**: Continuar usando `hash_equals` para comparações sensíveis, prepared statements se migrar para banco real.

## 10. Comando para Iniciar

```bash
# 1. Verificar versão do PHP
php -v

# 2. Criar composer.json e instalar
composer init --no-interaction --name="projeto/php-oauth" --type=project --require="php:^8.5"

# 3. Configurar autoload
composer dump-autoload

# 4. Iniciar servidor de desenvolvimento
php -S localhost:8000 -t public

# 5. Iniciar cliente MVC (fase 9)
php -S localhost:8001 -t public public/client.php
```

**Observação:** Este é um plano detalhado para execução em modo Build/Agent. Seguir fase por fase, testando após cada etapa para garantir que nenhum fluxo OAuth2 seja quebrado.
