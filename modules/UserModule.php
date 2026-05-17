<?php
class UserModule
{
    public static function updateProfile(array $input): void
    {
        $user = Auth::requireUser();
        $nickname = trim((string) ($input['nickname'] ?? $user['nickname']));
        $bio = trim((string) ($input['bio'] ?? $user['bio']));
        $avatar = trim((string) ($input['avatar'] ?? $user['avatar'] ?? ''));

        if ($nickname === '') {
            Response::error('昵称不能为空', ['nickname' => '昵称不能为空'], 422);
        }

        $db = Database::connection();
        $stmt = $db->prepare('UPDATE users SET nickname = :nickname, bio = :bio, avatar = :avatar, updated_at = :updated_at WHERE id = :id');
        $stmt->execute([
            'nickname' => $nickname,
            'bio' => $bio,
            'avatar' => $avatar ?: null,
            'updated_at' => now(),
            'id' => $user['id'],
        ]);

        TaskModule::touchProgress((int) $user['id'], 'profile', 1);
        Response::ok(['user' => Auth::currentUser()], '资料更新成功');
    }

    public static function changePassword(array $input): void
    {
        $user = Auth::requireUser();
        $oldPassword = (string) ($input['old_password'] ?? '');
        $newPassword = (string) ($input['new_password'] ?? '');
        if (mb_strlen($newPassword) < 6) {
            Response::error('新密码至少 6 位', ['new_password' => '长度不足'], 422);
        }
        $db = Database::connection();
        $stmt = $db->prepare('SELECT password FROM users WHERE id = :id');
        $stmt->execute(['id' => $user['id']]);
        $row = $stmt->fetch();
        if (!$row || !password_verify($oldPassword, $row['password'])) {
            Response::error('原密码错误', ['old_password' => '验证失败'], 422);
        }
        $update = $db->prepare('UPDATE users SET password = :password, updated_at = :updated_at WHERE id = :id');
        $update->execute([
            'password' => password_hash($newPassword, PASSWORD_DEFAULT),
            'updated_at' => now(),
            'id' => $user['id'],
        ]);
        Response::ok([], '密码修改成功');
    }

    public static function search(array $input): void
    {
        Auth::requireUser();
        $keyword = trim((string) ($input['keyword'] ?? ''));
        $db = Database::connection();
        $stmt = $db->prepare('SELECT id, email, nickname, avatar, bio FROM users WHERE nickname LIKE :keyword OR email LIKE :keyword ORDER BY id DESC LIMIT 20');
        $stmt->execute(['keyword' => '%' . $keyword . '%']);
        Response::ok(['users' => $stmt->fetchAll()]);
    }
}
