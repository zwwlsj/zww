<?php
class FriendModule
{
    public static function list(): void
    {
        $user = Auth::requireUser();
        $db = Database::connection();

        $friends = $db->prepare('SELECT u.id, u.email, u.nickname, u.avatar, u.bio
            FROM friendships f
            JOIN users u ON u.id = f.friend_id
            WHERE f.user_id = :user_id
            ORDER BY u.nickname ASC');
        $friends->execute(['user_id' => $user['id']]);

        $requests = $db->prepare('SELECT fr.id, fr.message, fr.status, fr.created_at, u.id AS sender_id, u.nickname, u.email, u.avatar
            FROM friend_requests fr
            JOIN users u ON u.id = fr.sender_id
            WHERE fr.receiver_id = :user_id AND fr.status = :status
            ORDER BY fr.id DESC');
        $requests->execute(['user_id' => $user['id'], 'status' => 'pending']);

        Response::ok([
            'friends' => $friends->fetchAll(),
            'requests' => $requests->fetchAll(),
        ]);
    }

    public static function sendRequest(array $input): void
    {
        $user = Auth::requireUser();
        $receiverId = (int) ($input['receiver_id'] ?? 0);
        $message = trim((string) ($input['message'] ?? '你好，我想加你为好友'));

        if ($receiverId <= 0 || $receiverId === (int) $user['id']) {
            Response::error('好友请求参数错误', [], 422);
        }

        $db = Database::connection();
        $friendship = $db->prepare('SELECT id FROM friendships WHERE user_id = :user_id AND friend_id = :friend_id LIMIT 1');
        $friendship->execute(['user_id' => $user['id'], 'friend_id' => $receiverId]);
        if ($friendship->fetch()) {
            Response::error('你们已经是好友了');
        }

        $exists = $db->prepare('SELECT id FROM friend_requests WHERE sender_id = :sender_id AND receiver_id = :receiver_id AND status = :status LIMIT 1');
        $exists->execute(['sender_id' => $user['id'], 'receiver_id' => $receiverId, 'status' => 'pending']);
        if ($exists->fetch()) {
            Response::error('好友申请已发送，请等待对方处理');
        }

        $stmt = $db->prepare('INSERT INTO friend_requests (sender_id, receiver_id, message, status, created_at, updated_at) VALUES (:sender_id, :receiver_id, :message, :status, :created_at, :updated_at)');
        $stmt->execute([
            'sender_id' => $user['id'],
            'receiver_id' => $receiverId,
            'message' => $message,
            'status' => 'pending',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        Response::ok([], '好友申请已发送');
    }

    public static function respond(array $input): void
    {
        $user = Auth::requireUser();
        $requestId = (int) ($input['request_id'] ?? 0);
        $decision = (string) ($input['decision'] ?? 'reject');
        $db = Database::connection();
        $stmt = $db->prepare('SELECT * FROM friend_requests WHERE id = :id AND receiver_id = :receiver_id LIMIT 1');
        $stmt->execute(['id' => $requestId, 'receiver_id' => $user['id']]);
        $request = $stmt->fetch();
        if (!$request) {
            Response::error('好友申请不存在', [], 404);
        }
        if ($request['status'] !== 'pending') {
            Response::error('该申请已处理');
        }

        $db->beginTransaction();
        try {
            $update = $db->prepare('UPDATE friend_requests SET status = :status, updated_at = :updated_at WHERE id = :id');
            $update->execute([
                'status' => $decision === 'accept' ? 'accepted' : 'rejected',
                'updated_at' => now(),
                'id' => $requestId,
            ]);

            if ($decision === 'accept') {
                $insert = $db->prepare('INSERT OR IGNORE INTO friendships (user_id, friend_id, created_at) VALUES (:user_id, :friend_id, :created_at)');
                $insert->execute(['user_id' => $user['id'], 'friend_id' => $request['sender_id'], 'created_at' => now()]);
                $insert->execute(['user_id' => $request['sender_id'], 'friend_id' => $user['id'], 'created_at' => now()]);
                ChatModule::ensurePrivateConversation((int) $request['sender_id'], (int) $user['id']);
            }
            $db->commit();
        } catch (Throwable $e) {
            $db->rollBack();
            Response::error('处理失败：' . $e->getMessage(), [], 500);
        }

        Response::ok([], $decision === 'accept' ? '已通过好友申请' : '已拒绝好友申请');
    }

    public static function remove(array $input): void
    {
        $user = Auth::requireUser();
        $friendId = (int) ($input['friend_id'] ?? 0);
        $db = Database::connection();
        $stmt = $db->prepare('DELETE FROM friendships WHERE (user_id = :user_id AND friend_id = :friend_id) OR (user_id = :friend_id AND friend_id = :user_id)');
        $stmt->execute(['user_id' => $user['id'], 'friend_id' => $friendId]);
        Response::ok([], '好友已删除');
    }

    public static function blacklist(array $input): void
    {
        $user = Auth::requireUser();
        $blockedUserId = (int) ($input['blocked_user_id'] ?? 0);
        $db = Database::connection();
        $stmt = $db->prepare('INSERT OR IGNORE INTO blacklists (user_id, blocked_user_id, created_at) VALUES (:user_id, :blocked_user_id, :created_at)');
        $stmt->execute([
            'user_id' => $user['id'],
            'blocked_user_id' => $blockedUserId,
            'created_at' => now(),
        ]);
        Response::ok([], '已加入黑名单');
    }
}
