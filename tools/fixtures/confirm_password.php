<?php
declare(strict_types=1);

/**
 * P3 1.5.0 (replaces the intervention-mode fixture): returns a request closure that sends the password with
 * every POST, as a script confirming each sensitive action would (field p3_confirm_password).
 * $request is the tests' usual closure (path, method, body, headers) returning [code, body, headers].
 * Urlencoded and multipart bodies are both handled; a body that already carries the field is left alone.
 */
function p3PasswordedRequest(callable $request, string $password): callable
{
    return static function (string $path, string $method = 'GET', string $body = '', array $headers = []) use ($request, $password): array {
        if (strtoupper($method) === 'POST' && !str_contains($body, 'p3_confirm_password')) {
            $contentType = '';
            foreach ($headers as $header) {
                if (stripos($header, 'Content-Type:') === 0) { $contentType = $header; }
            }
            if (preg_match('/boundary=(\S+)/', $contentType, $match) === 1) {
                $boundary = $match[1];
                $field = "--$boundary\r\nContent-Disposition: form-data; name=\"p3_confirm_password\"\r\n\r\n$password\r\n";
                $body = $field . $body;
            } else {
                $body .= ($body === '' ? '' : '&') . http_build_query(['p3_confirm_password' => $password]);
            }
        }
        return $request($path, $method, $body, $headers);
    };
}
