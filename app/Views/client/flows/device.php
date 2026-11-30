<?php

declare(strict_types=1);

use function App\Helpers\escape;
?>
<div class="card">
    <h2>📺 Device Authorization Grant (RFC 8628)</h2>
    <div class="info-box">
        <strong>Como funciona:</strong>
        <ol>
            <li>O dispositivo solicita device_code + user_code</li>
            <li>O usuário acessa a URL exibida e autoriza no navegador</li>
            <li>O dispositivo faz polling até receber o token</li>
        </ol>
    </div>
    <div id="device-step1"><button type="button" onclick="startDeviceFlow()" style="width:100%">🚀 Iniciar Device Flow</button></div>
    <div id="device-step2" style="display:none">
        <h3>Passo 1: acesse e digite o código</h3>
        <div style="background:#f0f4ff;padding:1.5rem;border-radius:.5rem;text-align:center;border:2px dashed #667eea">
            <div class="muted">Acesse esta URL no navegador:</div>
            <div id="verification-uri" class="token-display"></div>
            <div class="muted">Ou use a URL com o código preenchido:</div>
            <div id="verification-uri-complete" class="token-display"></div>
            <h3>Código do Usuário</h3>
            <div id="user-code" style="font-size:2rem;font-weight:bold;letter-spacing:4px;color:#667eea">—</div>
        </div>
        <h3>Passo 2: aguardando autorização...</h3>
        <div class="info-box">Fazendo polling a cada <span id="device-interval">5</span> segundos... Status: <span id="device-status">authorization_pending</span></div>
        <div id="device-success" class="message sucesso">✓ Autorizado com sucesso! Redirecionando...</div>
        <div id="device-error" class="message erro"></div>
    </div>
</div>
<script>
let deviceCode = null;
let deviceInterval = 5;
let deviceTimer = null;

function post(form) {
    return fetch(window.location.pathname, {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: new URLSearchParams(form)
    }).then(function (response) { return response.json(); });
}

function startDeviceFlow() {
    document.getElementById('device-step1').style.display = 'none';
    document.getElementById('device-step2').style.display = 'block';
    post({ device_start: '1', scope: 'openid profile email' })
        .then(function (data) {
            if (data.error) return showDeviceError(data.error_description || data.error);
            deviceCode = data.device_code;
            deviceInterval = data.interval || 5;
            document.getElementById('verification-uri').textContent = data.verification_uri || '';
            document.getElementById('verification-uri-complete').textContent = data.verification_uri_complete || '';
            document.getElementById('user-code').textContent = data.user_code || '';
            document.getElementById('device-interval').textContent = deviceInterval;
            deviceTimer = setInterval(pollDevice, deviceInterval * 1000);
            pollDevice();
        })
        .catch(function (error) { showDeviceError('Erro ao iniciar Device Flow: ' + error.message); });
}

function pollDevice() {
    if (!deviceCode) return;
    post({ device_poll: '1', device_code: deviceCode })
        .then(function (data) {
            if (data.access_token) {
                clearInterval(deviceTimer);
                document.getElementById('device-success').classList.add('visible');
                setTimeout(function () {
                    window.location.href = window.location.pathname + '?flow=device';
                }, 1000);
            } else if (data.error === 'slow_down') {
                deviceInterval += 5;
                document.getElementById('device-interval').textContent = deviceInterval;
                clearInterval(deviceTimer);
                deviceTimer = setInterval(pollDevice, deviceInterval * 1000);
                document.getElementById('device-status').textContent = 'slow_down';
            } else if (data.error === 'authorization_pending') {
                document.getElementById('device-status').textContent = 'authorization_pending';
            } else if (data.error) {
                clearInterval(deviceTimer);
                showDeviceError(data.error_description || data.error);
            }
        })
        .catch(function (error) { showDeviceError('Erro no polling: ' + error.message); });
}

function showDeviceError(message) {
    var element = document.getElementById('device-error');
    element.textContent = message;
    element.classList.add('visible');
}
</script>
