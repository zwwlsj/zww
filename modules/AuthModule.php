<?php
class AuthModule
{
    public static function register(array $input): void
    {
        $email = trim((string) ($input['email'] ?? ''));
        $password = (string) ($input['password'] ?? '');
        $nickname = trim((string) ($input['nickname'] ?? ''));

        $errors = [];
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = '邮箱格式不正确';
        }
        if (mb_strlen($password) < 6) {
            $errors['password'] = '密码至少 6 位';
        }
        if ($nickname === '') {
            $errors['nickname'] = '昵称不能为空';
        }
        if ($errors) {
            Response::error('注册信息有误', $errors, 422);
        }

        $db = Database::connection();
        $exists = $db->prepare('SELECT id FROM users WHERE email = :email LIMIT 1');
        $exists->execute(['email' => $email]);
        if ($exists->fetch()) {
            Response::error('该邮箱已被注册', ['email' => '邮箱已存在'], 409);
        }

        $db->beginTransaction();
        try {
            $stmt = $db->prepare('INSERT INTO users (email, password, nickname, fish_coins, created_at, updated_at) VALUES (:email, :password, :nickname, :fish_coins, :created_at, :updated_at)');
            $stmt->execute([
                'email' => $email,
                'password' => password_hash($password, PASSWORD_DEFAULT),
                'nickname' => $nickname,
                'fish_coins' => app_config()['defaults']['new_user_reward'],
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $userId = (int) $db->lastInsertId();
            $wallet = $db->prepare('INSERT INTO wallets (user_id, balance, created_at, updated_at) VALUES (:user_id, :balance, :created_at, :updated_at)');
            $wallet->execute([
                'user_id' => $userId,
                'balance' => app_config()['defaults']['new_user_reward'],
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $tx = $db->prepare('INSERT INTO wallet_transactions (user_id, type, amount, direction, description, created_at) VALUES (:user_id, :type, :amount, :direction, :description, :created_at)');
            $tx->execute([
                'user_id' => $userId,
                'type' => 'system_reward',
                'amount' => app_config()['defaults']['new_user_reward'],
                'direction' => 'in',
                'description' => '新用户注册奖励',
                'created_at' => now(),
            ]);
            $db->commit();
        } catch (Throwable $e) {
            $db->rollBack();
            Response::error('注册失败：' . $e->getMessage(), [], 500);
        }

        $token = Auth::loginUser($userId);
        Response::ok([
            'token' => $token,
            'user' => Auth::currentUser(),
        ], '注册成功');
    }

    public static function login(array $input): void
    {
        $email = trim((string) ($input['email'] ?? ''));
        $password = (string) ($input['password'] ?? '');
        $db = Database::connection();
        $stmt = $db->prepare('SELECT * FROM users WHERE email = :email LIMIT 1');
        $stmt->execute(['email' => $email]);
        $user = $stmt->fetch();
        if (!$user || !password_verify($password, $user['password'])) {
            Response::error('邮箱或密码错误', [], 401);
        }
        $token = Auth::loginUser((int) $user['id']);
        Response::ok([
            'token' => $token,
            'user' => Auth::currentUser(),
        ], '登录成功');
    }

    public static function logout(): void
    {
        Auth::logout();
        Response::ok([], '已退出登录');
    }

    public static function me(): void
    {
        $user = Auth::requireUser();
        Response::ok(['user' => $user]);
    }
}
