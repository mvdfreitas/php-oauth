<?php

declare(strict_types=1);

namespace App\Client\Http;

final readonly class HttpClient
{
    public function __construct(private int $timeout = 15)
    {
    }

    /** @param array<string, mixed>|null $data @param list<string> $headers */
    public function request(string $method, string $url, ?array $data = null, array $headers = []): HttpResponse
    {
        $method = strtoupper($method);
        $options = [
            CURLOPT_URL => $url,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => $this->timeout,
            CURLOPT_HTTPHEADER => $headers,
        ];

        if ($method === 'POST') {
            $options[CURLOPT_POST] = true;
            $options[CURLOPT_POSTFIELDS] = $data === null ? '' : http_build_query($data);
        } elseif ($data !== null && $data !== []) {
            $options[CURLOPT_URL] = $url . (str_contains($url, '?') ? '&' : '?') . http_build_query($data);
        }

        $handle = curl_init();

        if ($handle === false) {
            throw new HttpException('Não foi possível inicializar a requisição HTTP.');
        }

        curl_setopt_array($handle, $options);
        $body = curl_exec($handle);
        $status = (int) curl_getinfo($handle, CURLINFO_HTTP_CODE);
        $error = curl_error($handle);

        if ($body === false) {
            throw new HttpException('Falha ao comunicar com o servidor OAuth2: ' . $error);
        }

        $decoded = json_decode($body, true);

        return new HttpResponse($status, $body, is_array($decoded) ? $decoded : null);
    }

    /** @param array<string, mixed>|null $data @param list<string> $headers */
    public function post(string $url, ?array $data = null, array $headers = []): HttpResponse
    {
        return $this->request('POST', $url, $data, $headers);
    }

    /** @param array<string, mixed>|null $data @param list<string> $headers */
    public function get(string $url, ?array $data = null, array $headers = []): HttpResponse
    {
        return $this->request('GET', $url, $data, $headers);
    }
}
