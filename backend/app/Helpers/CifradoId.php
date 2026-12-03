<?php

if (!function_exists('cifrarTexto')) {
    function cifrarTexto($texto, $claveSecreta)
    {
        $metodo = 'AES-256-CBC';
        $iv = openssl_random_pseudo_bytes(openssl_cipher_iv_length($metodo));
        $textoCifrado = openssl_encrypt($texto, $metodo, $claveSecreta, 0, $iv);
        return rtrim(strtr(base64_encode($textoCifrado . '::' . $iv), '+/', '-_'), '=');
    }
}

if (!function_exists('descifrarTexto')) {
    function descifrarTexto($textoCifrado, $claveSecreta)
    {
        $metodo = 'AES-256-CBC';
        $textoCifrado = base64_decode(strtr($textoCifrado, '-_', '+/') . str_repeat('=', (4 - strlen($textoCifrado) % 4) % 4));
        list($textoEncriptado, $iv) = explode('::', $textoCifrado, 2);
        return openssl_decrypt($textoEncriptado, $metodo, $claveSecreta, 0, $iv);
    }
}

if (!function_exists('acortarUrl')) {
    function acortarUrl(string $url): string
    {
        $token = config('services.tinyurl.token');

        $response = \Illuminate\Support\Facades\Http::withHeaders([
            'Authorization' => "Bearer {$token}",
            'Content-Type'  => 'application/json',
        ])->post('https://api.tinyurl.com/create', [
            'url'    => $url,
            'domain' => 'tinyurl.com',
        ]);

        if ($response->successful()) {
            return $response->json('data.tiny_url');
        }

        return $url;
    }
}
