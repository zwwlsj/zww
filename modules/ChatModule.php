<?php
class ChatModule
{
    public static function ensurePrivateConversation(int $userA, int $userB): int
    {
        $db = Database::connection();
        $sql = 'SELECT c.id
            FROM conversations c
            JOIN conversation_members cm1 ON cm1.conversation_id = c.id AND cm1.user_id = :user_a
            JOIN conversation_members cm2 ON cm2.conversation_id = c.id AND cm2.user_id = :user_b
            WHERE c.type = :type
            LIMIT 1';
        $stmt = $db->prepare($sql);
        $stmt->execute(['user_a' => $userA, 'user_b' => $userB, 'type' => 'private']);
        $found = $stmt->fetch();
        if ($found) {
            return (int) $found['id'];
        }

        $insert = $db->prepare('INSERT INTO conversations (type, created_at, updated_at) VALUES (:type, :created_at, :updated_at)');
        $insert->execute(['type' => 'private', 'created_at' => now(), 'updated_at' => now()]);
        $conversationId = (int) $db->lastInsertId();

        $member = $db->prepare('INSERT INTO conversation_members (conversation_id, user_id, unread_count, joined_at) VALUES (:conversation_id, :user_id, 0, :joined_at)');
        $member->execute(['conversation_id' => $conversationId, 'user_id' => $userA, 'joined_at' => now()]);
        $member->execute(['conversation_id' => $conversationId, 'user_id' => $userB, 'joined_at' => now()]);
        return $conversationId;
    }

    public static function createGroup(array $input): void
    {
        $user = Auth::requireUser();
        $name = trim((string) ($input['name'] ?? ''));
        $memberIds = $input['member_ids'] ?? [];
        if ($name === '') {
            Response::error('群名称不能为空');
        }
        $db = Database::connection();
        $db->beginTransaction();
        try {
            $stmt = $db->prepare('INSERT INTO conversations (type, name, owner_id, created_at, updated_at) VALUES (:type, :name, :owner_id, :created_at, :updated_at)');
            $stmt->execute([
                'type' => 'group',
                'name' => $name,
                'owner_id' => $user['id'],
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $conversationId = (int) $db->lastInsertId();
            $memberStmt = $db->prepare('INSERT OR IGNORE INTO conversation_members (conversation_id, user_id, unread_count, joined_at) VALUES (:conversation_id, :user_id, 0, :joined_at)');
            $memberStmt->execute(['conversation_id' => $conversationId, 'user_id' => $user['id'], 'joined_at' => now()]);
            foreach ((array) $memberIds as $memberId) {
                $memberStmt->execute(['conversation_id' => $conversationId, 'user_id' => (int) $memberId, 'joined_at' => now()]);
            }
            $db->commit();
        } catch (Throwable $e) {
            $db->rollBack();
            Response::error('创建群聊失败：' . $e->getMessage(), [], 500);
        }
        Response::ok(['conversation_id' => $conversationId], '群聊创建成功');
    }

    public static function listConversations(): void
    {
        $user = Auth::requireUser();
        $db = Database::connection();
        $sql = 'SELECT c.id, c.type, c.name, c.updated_at, cm.unread_count,
                    (SELECT m.content FROM messages m WHERE m.id = c.last_message_id) AS last_message,
                    (SELECT u.nickname FROM conversation_members cmm JOIN users u ON u.id = cmm.user_id WHERE cmm.conversation_id = c.id AND u.id != :user_id LIMIT 1) AS private_name
                FROM conversation_members cm
                JOIN conversations c ON c.id = cm.conversation_id
                WHERE cm.user_id = :user_id
                ORDER BY c.updated_at DESC';
        $stmt = $db->prepare($sql);
        $stmt->execute(['user_id' => $user['id']]);
        $items = [];
        foreach ($stmt->fetchAll() as $row) {
            $row['display_name'] = $row['type'] === 'group' ? ($row['name'] ?: '未命名群') : ($row['private_name'] ?: '私聊');
            $items[] = $row;
        }
        Response::ok(['conversations' => $items]);
    }

    public static function messages(array $input): void
    {
        $user = Auth::requireUser();
        $conversationId = (int) ($input['conversation_id'] ?? 0);
        self::ensureMember($conversationId, (int) $user['id']);
        $db = Database::connection();
        $stmt = $db->prepare('SELECT m.*, u.nickname, u.avatar
            FROM messages m
            JOIN users u ON u.id = m.user_id
            WHERE m.conversation_id = :conversation_id
            ORDER BY m.id ASC
            LIMIT 200');
        $stmt->execute(['conversation_id' => $conversationId]);

        $markRead = $db->prepare('UPDATE conversation_members SET unread_count = 0, last_read_message_id = (SELECT MAX(id) FROM messages WHERE conversation_id = :conversation_id) WHERE conversation_id = :conversation_id AND user_id = :user_id');
        $markRead->execute(['conversation_id' => $conversationId, 'user_id' => $user['id']]);
        Response::ok(['messages' => $stmt->fetchAll()]);
    }

    public static function send(array $input): void
    {
        $user = Auth::requireUser();
        $conversationId = (int) ($input['conversation_id'] ?? 0);
        $content = trim((string) ($input['content'] ?? ''));
        $type = (string) ($input['type'] ?? 'text');
        $attachmentPath = $input['attachment_path'] ?? null;
        $attachmentName = $input['attachment_name'] ?? null;

        if ($conversationId <= 0) {
            $friendId = (int) ($input['friend_id'] ?? 0);
            if ($friendId <= 0) {
                Response::error('缺少会话或好友参数');
            }
            $conversationId = self::ensurePrivateConversation((int) $user['id'], $friendId);
        }
        self::ensureMember($conversationId, (int) $user['id']);
        if ($content === '' && !$attachmentPath) {
            Response::error('消息内容不能为空');
        }

        $db = Database::connection();
        $db->beginTransaction();
        try {
            $stmt = $db->prepare('INSERT INTO messages (conversation_id, user_id, type, content, attachment_path, attachment_name, created_at) VALUES (:conversation_id, :user_id, :type, :content, :attachment_path, :attachment_name, :created_at)');
            $stmt->execute([
                'conversation_id' => $conversationId,
                'user_id' => $user['id'],
                'type' => $type,
                'content' => $content,
                'attachment_path' => $attachmentPath,
                'attachment_name' => $attachmentName,
                'created_at' => now(),
            ]);
            $messageId = (int) $db->lastInsertId();
            $updateConversation = $db->prepare('UPDATE conversations SET last_message_id = :last_message_id, updated_at = :updated_at WHERE id = :id');
            $updateConversation->execute(['last_message_id' => $messageId, 'updated_at' => now(), 'id' => $conversationId]);
            $updateUnread = $db->prepare('UPDATE conversation_members SET unread_count = unread_count + 1 WHERE conversation_id = :conversation_id AND user_id != :user_id');
            $updateUnread->execute(['conversation_id' => $conversationId, 'user_id' => $user['id']]);
            TaskModule::touchProgress((int) $user['id'], 'message', 1);
            $db->commit();
        } catch (Throwable $e) {
            $db->rollBack();
            Response::error('发送消息失败：' . $e->getMessage(), [], 500);
        }

        Response::ok(['message_id' => $messageId, 'conversation_id' => $conversationId], '消息发送成功');
    }

    public static function favorite(array $input): void
    {
        $user = Auth::requireUser();
        $messageId = (int) ($input['message_id'] ?? 0);
        $db = Database::connection();
        $stmt = $db->prepare('INSERT OR IGNORE INTO message_favorites (message_id, user_id, created_at) VALUES (:message_id, :user_id, :created_at)');
        $stmt->execute(['message_id' => $messageId, 'user_id' => $user['id'], 'created_at' => now()]);
        Response::ok([], '消息已收藏');
    }

    public static function recall(array $input): void
    {
        $user = Auth::requireUser();
        $messageId = (int) ($input['message_id'] ?? 0);
        $db = Database::connection();
        $stmt = $db->prepare('UPDATE messages SET is_recalled = 1, content = :content WHERE id = :id AND user_id = :user_id');
        $stmt->execute(['content' => '[消息已撤回]', 'id' => $messageId, 'user_id' => $user['id']]);
        Response::ok([], '消息已撤回');
    }

    public static function upload(): void
    {
        $user = Auth::requireUser();
        if (!isset($_FILES['file'])) {
            Response::error('请选择上传文件');
        }

        $file = $_FILES['file'];
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            Response::error('文件上传失败');
        }

        $config = app_config()['security'];
        if (($file['size'] ?? 0) > $config['max_upload_size']) {
            Response::error('文件过大，不能超过 10MB');
        }

        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, $config['allowed_extensions'], true)) {
            Response::error('不支持的文件类型');
        }

        $dir = app_config()['upload_path'] . '/attachments/' . date('Ymd');
        ensure_directory($dir);
        $filename = random_token(20) . '.' . $ext;
        $target = $dir . '/' . $filename;
        if (!move_uploaded_file($file['tmp_name'], $target)) {
            Response::error('保存文件失败', [], 500);
        }

        $relative = 'uploads/attachments/' . date('Ymd') . '/' . $filename;
        Response::ok([
            'path' => $relative,
            'name' => $file['name'],
            'uploaded_by' => $user['id'],
        ], '上传成功');
    }

    private static function ensureMember(int $conversationId, int $userId): void
    {
        $db = Database::connection();
        $stmt = $db->prepare('SELECT id FROM conversation_members WHERE conversation_id = :conversation_id AND user_id = :user_id LIMIT 1');
        $stmt->execute(['conversation_id' => $conversationId, 'user_id' => $userId]);
        if (!$stmt->fetch()) {
            Response::error('你不在该会话中', [], 403);
        }
    }
}
