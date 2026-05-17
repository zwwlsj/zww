<?php
class TaskModule
{
    public static function list(): void
    {
        $user = Auth::requireUser();
        $db = Database::connection();
        $sql = 'SELECT t.id, t.title, t.description, t.reward, t.target_count, t.task_type,
                COALESCE(tc.progress, 0) AS progress,
                tc.claimed_at
            FROM tasks t
            LEFT JOIN task_claims tc ON tc.task_id = t.id AND tc.user_id = :user_id
            WHERE t.is_active = 1
            ORDER BY t.id ASC';
        $stmt = $db->prepare($sql);
        $stmt->execute(['user_id' => $user['id']]);
        Response::ok(['tasks' => $stmt->fetchAll()]);
    }

    public static function claim(array $input): void
    {
        $user = Auth::requireUser();
        $taskId = (int) ($input['task_id'] ?? 0);
        $db = Database::connection();
        $stmt = $db->prepare('SELECT * FROM tasks WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $taskId]);
        $task = $stmt->fetch();
        if (!$task) {
            Response::error('任务不存在', [], 404);
        }

        $claim = $db->prepare('SELECT * FROM task_claims WHERE task_id = :task_id AND user_id = :user_id LIMIT 1');
        $claim->execute(['task_id' => $taskId, 'user_id' => $user['id']]);
        $record = $claim->fetch();
        if (!$record) {
            $insert = $db->prepare('INSERT INTO task_claims (task_id, user_id, progress, created_at) VALUES (:task_id, :user_id, 0, :created_at)');
            $insert->execute(['task_id' => $taskId, 'user_id' => $user['id'], 'created_at' => now()]);
            $claim->execute(['task_id' => $taskId, 'user_id' => $user['id']]);
            $record = $claim->fetch();
        }
        if ($record['claimed_at']) {
            Response::error('该任务奖励已领取');
        }
        if ((int) $record['progress'] < (int) $task['target_count']) {
            Response::error('任务尚未完成');
        }

        $db->beginTransaction();
        try {
            WalletModule::adjustBalance((int) $user['id'], (int) $task['reward'], 'in', 'task_reward', '任务奖励：' . $task['title']);
            $update = $db->prepare('UPDATE task_claims SET claimed_at = :claimed_at WHERE id = :id');
            $update->execute(['claimed_at' => now(), 'id' => $record['id']]);
            $db->commit();
        } catch (Throwable $e) {
            $db->rollBack();
            Response::error('领取失败：' . $e->getMessage(), [], 500);
        }
        Response::ok([], '任务奖励领取成功');
    }

    public static function touchProgress(int $userId, string $taskType, int $step = 1): void
    {
        $db = Database::connection();
        $tasks = $db->prepare('SELECT * FROM tasks WHERE task_type = :task_type AND is_active = 1');
        $tasks->execute(['task_type' => $taskType]);
        foreach ($tasks->fetchAll() as $task) {
            $claim = $db->prepare('SELECT * FROM task_claims WHERE task_id = :task_id AND user_id = :user_id LIMIT 1');
            $claim->execute(['task_id' => $task['id'], 'user_id' => $userId]);
            $row = $claim->fetch();
            if (!$row) {
                $insert = $db->prepare('INSERT INTO task_claims (task_id, user_id, progress, created_at) VALUES (:task_id, :user_id, :progress, :created_at)');
                $insert->execute([
                    'task_id' => $task['id'],
                    'user_id' => $userId,
                    'progress' => min($step, (int) $task['target_count']),
                    'created_at' => now(),
                ]);
            } elseif (!$row['claimed_at']) {
                $newProgress = min((int) $task['target_count'], (int) $row['progress'] + $step);
                $update = $db->prepare('UPDATE task_claims SET progress = :progress WHERE id = :id');
                $update->execute(['progress' => $newProgress, 'id' => $row['id']]);
            }
        }
    }
}
