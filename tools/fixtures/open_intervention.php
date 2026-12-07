<?php
declare(strict_types=1);

/**
 * Opens the intervention mode for an administrator already signed in through the HTTP test server.
 * $request is the tests' usual closure (path, method, body, headers) returning [code, body, headers].
 * $auth holds the request headers, whose cookie is replaced because the session id is renewed.
 */
function p3OpenIntervention(callable $request, array &$auth, string $password, string $return = 'Admin.html'): array
{
    $form = $request('/Admin-intervention.html', 'GET', '', $auth);
    preg_match('/name="csrf_token" value="([^"]+)"/', $form[1], $token);
    $answer = $request('/Admin-intervention.html', 'POST', http_build_query([
        'csrf_token' => $token[1] ?? '', 'intervention_action' => 'open', 'pass' => $password, 'retour' => $return,
    ]), $auth);
    if (preg_match('/^Set-Cookie: (P3SID[a-f0-9]{24}=[^;]+)/mi', implode("\n", $answer[2]), $cookie)) {
        foreach ($auth as $index => $header) {
            if (str_starts_with($header, 'Cookie: ')) { $auth[$index] = 'Cookie: ' . $cookie[1]; }
        }
    }
    if ($answer[0] !== 303) { throw new RuntimeException('Le mode intervention ne s’est pas ouvert (code ' . $answer[0] . ').'); }
    return $answer;
}
