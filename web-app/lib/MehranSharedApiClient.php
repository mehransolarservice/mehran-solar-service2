<?php
declare(strict_types=1);

/**
 * Standalone Manager client for the canonical WordPress Shared API.
 *
 * This class deliberately has no database connection and never accepts
 * WordPress/MySQL credentials. The caller should keep the bearer token in
 * the server-side PHP session only.
 */
final class MehranSharedApiClient
{
    private const BASE_URL = 'https://mehransolarservice.com/wp-json/mss/v1';

    /** @var string */
    private $token;

    /** @var int */
    private $timeout;

    public function __construct(string $token = '', int $timeout = 15)
    {
        $this->token = $token;
        $this->timeout = max(5, min(30, $timeout));
    }

    public function hasSession(): bool
    {
        return $this->token !== '';
    }

    /** Return only for storing in the server-side PHP session. */
    public function getTokenForServerSession(): string
    {
        return $this->token;
    }

    public function login(string $username, string $password): array
    {
        $result = $this->request('POST', '/staff/login', array(
            'username' => $username,
            'password' => $password,
        ), false);

        $token = $result['access_token'] ?? '';
        if (!is_string($token) || $token === '') {
            throw new RuntimeException('Shared API ne valid staff session return nahi ki.');
        }

        $this->token = $token;
        return is_array($result['user'] ?? null) ? $result['user'] : array();
    }

    public function me(): array
    {
        $result = $this->request('GET', '/staff/me');
        return is_array($result['user'] ?? null) ? $result['user'] : array();
    }

    public function customerRequests(int $page = 1, int $perPage = 20, string $status = '', string $search = ''): array
    {
        $query = http_build_query(array(
            'page' => max(1, $page),
            'per_page' => max(1, min(50, $perPage)),
            'status' => $status,
            'search' => $search,
        ));
        return $this->request('GET', '/manager/customer-requests?' . $query);
    }

    public function customers(int $page = 1, int $perPage = 20, string $search = ''): array
    {
        $query = http_build_query(array(
            'page' => max(1, $page),
            'per_page' => max(1, min(50, $perPage)),
            'search' => $search,
        ));
        return $this->request('GET', '/manager/customers?' . $query);
    }

    public function jobs(int $page = 1, int $perPage = 20, string $status = '', string $search = ''): array
    {
        return $this->listResource('/manager/jobs', $page, $perPage, $status, $search);
    }

    public function quotes(int $page = 1, int $perPage = 20, string $status = '', string $search = ''): array
    {
        return $this->listResource('/manager/quotes', $page, $perPage, $status, $search);
    }

    public function logout(): void
    {
        if ($this->token !== '') {
            try {
                $this->request('POST', '/staff/logout');
            } finally {
                $this->token = '';
            }
        }
    }

    private function listResource(string $path, int $page, int $perPage, string $status, string $search): array
    {
        $query = http_build_query(array(
            'page' => max(1, $page),
            'per_page' => max(1, min(50, $perPage)),
            'status' => $status,
            'search' => $search,
        ));
        return $this->request('GET', $path . '?' . $query);
    }

    private function request(string $method, string $path, ?array $body = null, bool $authenticated = true): array
    {
        if (strpos($path, '/') !== 0 || strpos($path, '//') === 0) {
            throw new InvalidArgumentException('Invalid API path.');
        }
        if ($authenticated && $this->token === '') {
            throw new RuntimeException('Manager API session maujood nahi. Dobara login karein.');
        }

        $url = self::BASE_URL . $path;
        $headers = array(
            'Accept: application/json',
            'Content-Type: application/json',
        );
        if ($authenticated && $this->token !== '') {
            $headers[] = 'Authorization: Bearer ' . $this->token;
        }

        $payload = $body === null ? null : json_encode($body, JSON_UNESCAPED_SLASHES);
        if ($body !== null && $payload === false) {
            throw new RuntimeException('API request encode nahi ho saki.');
        }

        if (function_exists('curl_init')) {
            $handle = curl_init($url);
            if ($handle === false) {
                throw new RuntimeException('Secure API connection initialize nahi ho saka.');
            }
            curl_setopt_array($handle, array(
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_CUSTOMREQUEST => $method,
                CURLOPT_HTTPHEADER => $headers,
                CURLOPT_POSTFIELDS => $payload,
                CURLOPT_CONNECTTIMEOUT => 8,
                CURLOPT_TIMEOUT => $this->timeout,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
                CURLOPT_FOLLOWLOCATION => false,
            ));
            $response = curl_exec($handle);
            $status = (int) curl_getinfo($handle, CURLINFO_HTTP_CODE);
            $error = curl_error($handle);
            curl_close($handle);
            if ($response === false) {
                throw new RuntimeException('Shared API connection failed: ' . ($error !== '' ? $error : 'network error'));
            }
        } else {
            $context = stream_context_create(array(
                'http' => array(
                    'method' => $method,
                    'header' => implode("\r\n", $headers),
                    'content' => $payload ?? '',
                    'timeout' => $this->timeout,
                    'ignore_errors' => true,
                    'follow_location' => 0,
                ),
                'ssl' => array(
                    'verify_peer' => true,
                    'verify_peer_name' => true,
                ),
            ));
            $response = @file_get_contents($url, false, $context);
            if ($response === false) {
                throw new RuntimeException('Shared API se secure connection nahi ho saka.');
            }
            $status = 0;
            foreach ($http_response_header ?? array() as $header) {
                if (preg_match('/^HTTP\/\S+\s+(\d{3})/', $header, $match)) {
                    $status = (int) $match[1];
                }
            }
        }

        $decoded = json_decode((string) $response, true);
        if (!is_array($decoded)) {
            throw new RuntimeException('Shared API ne invalid response diya.');
        }
        if ($status < 200 || $status >= 300) {
            $message = (string) ($decoded['message'] ?? 'API request reject ho gayi.');
            if (isset($decoded['data']['status']) && (int) $decoded['data']['status'] === 401) {
                $this->token = '';
            }
            throw new RuntimeException($message);
        }
        return $decoded;
    }
}
