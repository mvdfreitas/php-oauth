<?php

declare(strict_types=1);

use function App\Helpers\escape;
?>
<div class="card">
    <h2>🔐 Password Flow (App Nativa/Desktop)</h2>
    <div class="message erro"><strong>⚠️ Aviso:</strong> este flow requer sua senha. Use apenas em aplicações confiáveis.</div>
    <form method="POST">
        <input type="hidden" name="password_flow" value="1">
        <label>👤 Usuário: <input type="text" name="username" placeholder="usuario2" required></label>
        <label>🔑 Senha: <input type="password" name="password" placeholder="senha456" required></label>
        <button type="submit">✓ Login com Senha</button>
    </form>
    <div class="info-box" style="margin-top:1rem">Credenciais de teste: <code>usuario1 / senha123</code> (MFA) ou <code>usuario2 / senha456</code>.</div>
</div>
