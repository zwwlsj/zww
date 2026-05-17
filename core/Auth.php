<?php
class Auth
{
    public static function currentUser(): ?array
    {
        $db = Database::connection();
        $userId = $_SESSION['user_id'] ?? null;
        if (!$userId) {
            $token = self::bearerToken();
            if ($token) {
                $stmt = $db->prepare('SELECT user_id FROM user_tokens WHERE token = :token AND expires_at > :expires LIMIT 1');
                $stmt->execute(['token' => $token, 'expires' => now()]);
                $row = $stmt->fetch();
                $userId = $row['user_id'] ?? null;
            }
        }

        if (!$userId) {
            return null;
        }

        $stmt = $db->prepare('SELECT id, email, nickname, avatar, bio, fish_coins, theme, bubble, avatar_frame, is_admin, created_at FROM users WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $userId]);
        $user = $stmt->fetch();
        return $user ?: null;
    }

    public static function requireUser(): array
    {
        $user = self::currentUser();
        if (!$user) {
            Response::error('请先登录', [], 401);
        }
        return $user;
    }

    public static function requireAdmin(): array
    {
        $user = self::requireUser();
        if ((int) ($user['is_admin'] ?? 0) !== 1) {
            Response::error('需要管理员权限', [], 403);
        }
        return $user;
    }

    public static function loginUser(int $userId): string
    {
        $_SESSION['user_id'] = $userId;
        $token = random_token(64);
        $ttl = app_config()['security']['token_ttl'];
        $expiresAt = date('Y-m-d H:i:s', time() + $ttl);
        $db = Database::connection();
        $stmt = $db->prepare('INSERT INTO user_tokens (user_id, token, expires_at, created_at) VALUES (:user_id, :token, :expires_at, :created_at)');
        $stmt->execute([
            'user_id' => $userId,
            'token' => $token,
            'expires_at' => $expiresAt,
            'created_at' => now(),
        ]);
        return $token;
    }

    public static function logout(): void
    {
        $db = Database::connection();
        $token = self::bearerToken();
        if ($token) {
            $stmt = $db->prepare('DELETE FROM user_tokens WHERE token = :token');
            $stmt->execute(['token' => $token]);
        }
        unset($_SESSION['user_id']);
    }

    private static function bearerToken(): ?string
    {
        $header = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
        if (!$header && function_exists('getallheaders')) {
            $headers = getallheaders();
            $header = $headers['Authorization'] ?? $headers['authorization'] ?? '';
        }
        if (preg_match('/Bearer\s+(.*)$/i', $header, $matches)) {
            return trim($matches[1]);
        }
        return null;
    }
}
