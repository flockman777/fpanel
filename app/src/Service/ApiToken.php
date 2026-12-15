<?php
declare(strict_types=1);
namespace Fpanel\Service;

use Fpanel\Database\Connection;
use Fpanel\Support\Audit;

/**
 * API tokens — bearer secrets for machine calls (Dynamic DNS now, other
 * integrations later). Only a SHA-256 hash is stored; the token is shown once.
 */
final class ApiToken
{
    /** @return array{ok:bool,token?:string,error?:?string,id?:int} */
    public static function create(int $userId, string $username, string $name): array
    {
        $name = trim($name);
        if ($name === '' || strlen($name) > 64) {
            return ['ok' => false, 'error' => 'Token name is required (max 64 characters).'];
        }
        $token = 'fp_' . bin2hex(random_bytes(24));
        $id = Connection::insert('api_tokens', [
            'user_id' => $userId, 'name' => $name, 'token_hash' => hash('sha256', $token),
        ]);
        Audit::log('apitoken.create', $userId, $username, 'api_token', $id, '', 'ok', ['name' => $name]);
        return ['ok' => true, 'token' => $token, 'id' => $id, 'error' => null];
    }

    public static function listing(int $userId): array
    {
        return Connection::all(
            'SELECT id, name, created_at, last_used_at FROM api_tokens WHERE user_id = :u ORDER BY id DESC',
            ['u' => $userId]
        );
    }

    public static function revoke(int $userId, int $id): array
    {
        $n = Connection::run('DELETE FROM api_tokens WHERE id = :i AND user_id = :u', ['i' => $id, 'u' => $userId])->rowCount();
        return $n > 0
            ? ['ok' => true, 'error' => null]
            : ['ok' => false, 'error' => 'Token not found.'];
    }

    /** Resolve a bearer token to its owner row (or null). */
    public static function verify(string $token): ?array
    {
        if ($token === '' || strlen($token) > 128) {
            return null;
        }
        $row = Connection::one(
            'SELECT t.id AS token_id, u.id, u.username, u.role FROM api_tokens t JOIN users u ON u.id = t.user_id
              WHERE t.token_hash = :h',
            ['h' => hash('sha256', $token)]
        );
        if ($row === null) {
            return null;
        }
        Connection::run('UPDATE api_tokens SET last_used_at = datetime(\'now\') WHERE id = :i', ['i' => (int)$row['token_id']]);
        return $row;
    }
}
