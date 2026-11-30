# Manual do Usuário — php-oauth

Este manual mostra como executar e usar a aplicação de demonstração OAuth2/OpenID Connect em PHP 8.5.

O projeto possui duas aplicações locais:

- **Servidor OAuth2/OIDC**: porta `8000`, onde ocorrem login, MFA, consentimento e emissão de tokens.
- **Cliente MVC de demonstração**: porta `8001`, onde você escolhe o fluxo e vê o resultado.

> Este ambiente é para desenvolvimento e testes. Não o use em produção sem hardening adicional.

## 1. Requisitos

- PHP 8.5 ou superior.
- Extensões PHP: `curl`, `openssl`, `mbstring` e `sockets`.
- Composer 2.x para PHPStan, PHPUnit e instalação das dependências.

Neste ambiente, o `php` do `PATH` pode apontar para uma versão antiga. Use sempre o executável explícito:

```powershell
c:\php\php.exe -v
```

O Composer também pode ser chamado explicitamente:

```powershell
c:\php\php.exe C:\composer\composer.phar --version
```

## 2. Como iniciar a aplicação

Abra **dois terminais** na raiz do projeto.

### Terminal 1 — servidor OAuth2

```powershell
c:\php\php.exe -S localhost:8000 -t public
```

### Terminal 2 — cliente de demonstração

```powershell
c:\php\php.exe -S localhost:8001 -t public public/client.php
```

URLs principais:

| Finalidade | URL |
|---|---|
| Cliente completo | `http://localhost:8001/oauth2_client.php` |
| Cliente completo (atalho) | `http://localhost:8001/` |
| Cliente simples | `http://localhost:8001/callback.php` |
| Servidor OAuth2 | `http://localhost:8000/` |
| Discovery OIDC | `http://localhost:8000/.well-known/openid-configuration` |
| Debug do servidor | `http://localhost:8000/debug` |

Use `Ctrl+C` no terminal para encerrar um servidor.

## 3. Credenciais de teste

### Usuários

| Usuário | Senha | Observação |
|---|---|---|
| `usuario1` | `senha123` | Exige MFA/TOTP no fluxo interativo |
| `usuario2` | `senha456` | Sem MFA |

### Cliente OAuth2

| Campo | Valor |
|---|---|
| Client ID | `cliente_teste` |
| Client Secret | `senha_secreta_123` |

O client secret fica apenas no servidor do cliente; o navegador não o recebe.

## 4. Visão geral da interface do cliente

Ao abrir `http://localhost:8001/oauth2_client.php`, você vê uma grade com os fluxos disponíveis.

**Importante:** clicar em um item da grade, por exemplo **Code Flow**, apenas seleciona o fluxo e atualiza a URL para `?flow=code`. Para iniciar a autenticação, clique no botão de ação dentro do card exibido, como **Fazer Login com Authorization Code**.

Fluxos disponíveis:

| Fluxo | Ação na interface | Resultado esperado |
|---|---|---|
| Code Flow | **Fazer Login com Authorization Code** | Login → consentimento → token via troca do `code` com PKCE |
| Implicit Flow | **Fazer Login com Implicit Flow** | Token no fragment, reenviado ao cliente e validado |
| Password Flow | Informe usuário/senha e clique em **Login com Senha** | Token direto na página |
| Client Flow | **Autenticar como Cliente** | Token de client credentials, sem refresh token |
| Device Flow | **Iniciar Device Flow** | Código do usuário, autorização em outro navegador/página e polling |
| JWT Bearer | **Gerar JWT e Solicitar Token** | Token obtido com assertion JWT assinada no servidor |
| Token Exchange | Informe um `subject_token` e solicite troca | Novo token com escopo/audiência informados |
| Hybrid Flow | **Iniciar Hybrid Flow** | `code` na query e tokens no fragment |
| SAML2 Bearer | Informe assertion assinada | Token obtido com grant SAML2 |

## 5. Fluxo recomendado: Authorization Code

1. Abra `http://localhost:8001/oauth2_client.php`.
2. Clique em **Code Flow**.
3. O card **Authorization Code Flow (Recomendado)** será exibido.
4. Deixe `NONCE`, `STATE` e `Pedir consentimento` marcados.
5. Clique em **Fazer Login com Authorization Code**.

Você será redirecionado para o servidor OAuth2.

### 5.1 Login no servidor

Na tela de login, informe, por exemplo:

```text
Usuário: usuario2
Senha:   senha456
```

Clique em **Entrar**.

### 5.2 MFA quando usar `usuario1`

Se escolher `usuario1 / senha123`, o servidor solicitará o código TOTP.

Na primeira vez, aparecerá a tela de inscrição com:

- segredo TOTP;
- URI `otpauth://...`;
- campo para confirmar um código de 6 dígitos.

Configure o segredo em um aplicativo autenticador, digite o código gerado e confirme. Nas próximas autenticações, informe apenas o código atual de 6 dígitos.

### 5.3 Consentimento

Na tela de consentimento, o cliente `cliente_teste` solicitará escopos como:

```text
openid profile email phone address
```

Clique em **Aprovar** para continuar ou **Negar** para cancelar.

### 5.4 Resultado

Após aprovar, o navegador volta ao cliente. A página mostrará:

- token de acesso;
- detalhes do token (`token_type`, `expires_in`, `scope`);
- refresh token, quando emitido;
- fluxo utilizado;
- ID Token decodificado e validado, quando `nonce` foi usado;
- dados do usuário retornados por `/userinfo`.

Na área **Ações** você pode:

- **Renovar Token** — usa o refresh token;
- **Revogar Token** — chama o endpoint `revoke`;
- **Fazer Logout** — limpa a sessão do cliente.

## 6. Outros fluxos

### 6.1 Implicit Flow

1. Selecione **Implicit Flow**.
2. Mantenha **Usar NONCE e id_token assinado** marcado para receber `id_token token`.
3. Clique em **Fazer Login com Implicit Flow**.
4. Faça login/consentimento no servidor.

O token volta no fragment da URL. O JavaScript da página o reenvia ao cliente, que valida o `state` antes de exibir o resultado. Se o `state` não conferir, a página exibe um erro de possível CSRF e aborta o fluxo.

### 6.2 Password Flow

1. Selecione **Password Flow**.
2. Informe, por exemplo, `usuario2` / `senha456`.
3. Clique em **Login com Senha**.

Este fluxo envia a senha diretamente ao token endpoint. Use apenas em aplicações confiáveis.

### 6.3 Client Credentials

1. Selecione **Client Flow**.
2. Clique em **Autenticar como Cliente**.

Não há usuário final e o token emitido não possui refresh token.

### 6.4 Device Flow

1. Selecione **Device Flow**.
2. Clique em **Iniciar Device Flow**.
3. Anote o **código do usuário** exibido, no formato `XXXX-XXXX`.
4. Acesse a URL de verificação mostrada, normalmente:

   ```text
   http://localhost:8000/oauth2_complete.php?action=device
   ```

5. Informe o código do dispositivo, usuário e senha.
6. Clique em **Autorizar dispositivo**.
7. Volte ao cliente: a página faz polling automático e exibe **Autorizado com sucesso** antes de mostrar os dados do token.

### 6.5 JWT Bearer

1. Selecione **JWT Bearer**.
2. Ajuste, se necessário:
   - `iss`: `cliente_teste`;
   - `sub`: `usuario1`;
   - `aud`: URL do token endpoint;
   - `scope`;
   - expiração em segundos.
3. Clique em **Gerar JWT e Solicitar Token**.

O JWT é assinado no servidor com o segredo configurado; o navegador não recebe esse segredo.

### 6.6 Token Exchange

1. Primeiro obtenha um token em outro fluxo, por exemplo Password ou Code.
2. Copie o `access_token` ou `refresh_token` exibido.
3. Selecione **Token Exchange**.
4. Cole o valor em **Subject Token**.
5. Escolha o tipo (`access_token` ou `refresh_token`).
6. Informe escopo e audiência desejados, se quiser.
7. Clique em **Solicitar Token Exchange**.

A resposta inclui o novo token e o campo `issued_token_type`.

### 6.7 Hybrid Flow

1. Selecione **Hybrid Flow**.
2. Escolha o `response_type`:
   - `code token`;
   - `code id_token`;
   - `code id_token token`.
3. Opcionalmente escolha o `response_mode`.
4. Clique em **Iniciar Hybrid Flow**.
5. Faça login e aprove o consentimento no servidor.

O `code` volta na query e os tokens no fragment. O cliente troca o `code` pelo token de acesso usando o verifier guardado na sessão.

### 6.8 SAML2 Bearer

Este é um fluxo avançado. Ele exige uma assertion SAML assinada, com emissor, audiência e janela de validade aceitos pelo cliente `cliente_saml`.

Use `cliente_saml` no campo **Client ID**. O cliente `cliente_teste` não possui configuração de confiança SAML e produz o erro `Cliente não configurado para SAML2 Bearer`.

Para gerar uma assertion válida com as chaves de teste:

```powershell
c:\php\php.exe scripts\generate_saml_assertion.php cliente_saml usuario2
```

Ou via Composer:

```powershell
c:\php\php.exe C:\composer\composer.phar saml:assertion
```

Copie o XML impresso no terminal.

1. Selecione **SAML2 Bearer**.
2. Mantenha `cliente_saml` como **Client ID**.
3. Escolha o modo:
   - **Grant Type** — a assertion identifica o usuário;
   - **Client Authentication** — a assertion autentica o cliente.
4. Informe o escopo e, quando aplicável, o `grant_type`.
5. Cole a assertion gerada no campo **SAML 2.0 Assertion**.
6. Clique em **Solicitar Token com SAML Assertion**.

A configuração de desenvolvimento já confia na chave pública de teste de `tests/Fixtures/saml_test_public.pem`. A suíte `composer verify` também valida esse fluxo ponta a ponta.

## 7. Endpoints úteis do servidor

O cliente usa por padrão os shims legados em `/oauth2_complete.php`, mas os endpoints MVC também estão disponíveis:

| Método | Endpoint | Finalidade |
|---|---|---|
| `GET`, `POST` | `/authorize` | Autorização, login, MFA e consentimento |
| `POST` | `/token` | Troca de code, password, client credentials, refresh, JWT, SAML e token exchange |
| `GET`, `POST` | `/userinfo` | Dados do usuário do access token |
| `GET`, `POST` | `/device` | Device authorization e verificação |
| `POST` | `/revoke` | Revogação de token |
| `POST` | `/introspect` | Introspecção de token |
| `GET` | `/.well-known/openid-configuration` | Metadados OIDC |
| `GET` | `/debug` | Página de debug |

Equivalentes legados:

```text
/oauth2_complete.php?action=authorize
/oauth2_complete.php?action=token
/oauth2_complete.php?action=userinfo
/oauth2_complete.php?action=device
/oauth2_complete.php?action=revoke
/oauth2_complete.php?action=introspect
/oauth2_complete.php?action=well-known
/oauth2_complete.php?action=debug
```

A action `clear_storage` permanece bloqueada no endpoint público.

## 8. Storage local

O storage padrão é:

```text
storage/oauth2_storage.json
```

Ele guarda authorization codes, access tokens, refresh tokens, device codes e segredos TOTP de teste. O caminho pode ser alterado com a variável de ambiente `OAUTH_STORAGE_PATH`.

Para recomeçar do zero, pare os servidores e remova o arquivo:

```powershell
Remove-Item storage\oauth2_storage.json
```

Isso apaga tokens, códigos e inscrições TOTP persistidas localmente.

Para migrar um storage antigo de `session/oauth2_storage.json`:

```powershell
c:\php\php.exe scripts\migrate_storage.php
```

## 9. Verificação da instalação

Instale as dependências e rode a validação completa:

```powershell
c:\php\php.exe C:\composer\composer.phar install
c:\php\php.exe C:\composer\composer.phar check
```

O comando `check` executa:

1. PHPStan nível máximo para PHP 8.5;
2. PHPUnit;
3. `tests/verify_phase10.php` — 39 verificações de fluxo;
4. `tests/verify_legacy.php` — 16 verificações de compatibilidade.

Para executar apenas partes específicas:

```powershell
c:\php\php.exe C:\composer\composer.phar analyse
c:\php\php.exe C:\composer\composer.phar test
c:\php\php.exe C:\composer\composer.phar verify
```

## 10. Solução de problemas

### Cliquei em “Code Flow”, mas não fui redirecionado

Isso é esperado. O link do seletor apenas troca o fluxo exibido. Clique em **Fazer Login com Authorization Code** dentro do card.

Se quiser chamar o fluxo diretamente pela URL:

```text
http://localhost:8001/?flow=code&auth_code=1&use_nonce=1&use_state=1&ask_consent=1
```

### `Failed to listen on localhost:8000` ou porta em uso

Outro processo está usando a porta. Encerre o servidor anterior com `Ctrl+C` ou use outra porta ajustando as variáveis `OAUTH_SERVER_URL` e `OAUTH_CLIENT_URL`.

### Erro de versão do PHP

Se `php -v` mostrar PHP 7.x, use o caminho explícito:

```powershell
c:\php\php.exe -v
```

Todos os comandos deste manual já usam esse executável.

### Content-Security-Policy bloqueou `form-action`

O cliente permite `form-action 'self'` mais a origem configurada em `OAUTH_SERVER_URL`. Se você usar outra porta ou host para o servidor OAuth2, defina a variável antes de iniciar o cliente e reinicie os servidores.

```powershell
$env:OAUTH_SERVER_URL = 'http://127.0.0.1:8100'
```

### `State mismatch`

O `state` retornado não conferiu com o valor guardado na sessão do cliente. Isso pode acontecer se:

- você abriu o callback em outra aba ou navegador;
- a sessão do cliente expirou;
- o fluxo foi iniciado duas vezes e o último `state` sobrescreveu o anterior.

Volte ao cliente e inicie o fluxo novamente.

### `usuario1` pede um código TOTP

Use um aplicativo autenticador com o segredo exibido na tela de inscrição. O código tem 6 dígitos e troca a cada 30 segundos. Para evitar essa etapa, use `usuario2 / senha456`.

### `Cliente não configurado para SAML2 Bearer`

Você está usando um Client ID sem `saml_trust`. Use `cliente_saml` no campo **Client ID** da tela SAML. Se quiser habilitar outro cliente, adicione `saml_trust` com `issuers`, `audience` e uma chave pública confiável.

### SAML assertion inválida

Confira:

- emissor aceito: `test-saml-issuer`;
- audiência: `cliente_saml` ou `http://localhost:8000/oauth2_complete.php`;
- assinatura feita com a chave privada de teste;
- `NotBefore` e `NotOnOrAfter` dentro da janela de validade;
- `Recipient` igual ao token endpoint.

### Erro 404 para `/favicon.ico`

Os layouts declaram um favicon SVG inline. Se o navegador ainda mostrar o 404 antigo, faça um hard reload (`Ctrl+F5`).

## 11. Observações de segurança

- As credenciais e segredos deste projeto são fictícios e destinam-se apenas a testes locais.
- O storage é um arquivo JSON local; em produção, use persistência real, controle de acesso e criptografia adequada.
- Não exponha `OAUTH_STORAGE_PATH`, tokens ou segredos em logs.
- Não desative `state` ou `nonce` em ambientes que representem fluxos reais.
- O token endpoint deve ser acessado por HTTPS em produção.
