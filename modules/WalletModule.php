<?php
class WalletModule
{
    public static function summary(): void
    {
        $user = Auth::requireUser();
        $db = Database::connection();
        $wallet = $db->prepare('SELECT balance FROM wallets WHERE user_id = :user_id LIMIT 1');
        $wallet->execute(['user_id' => $user['id']]);
        $balance = (int) ($wallet->fetch()['balance'] ?? 0);

        $transactions = $db->prepare('SELECT * FROM wallet_transactions WHERE user_id = :user_id ORDER BY id DESC LIMIT 20');
        $transactions->execute(['user_id' => $user['id']]);

        $lastCheckin = $db->prepare('SELECT * FROM checkin_records WHERE user_id = :user_id ORDER BY id DESC LIMIT 1');
        $lastCheckin->execute(['user_id' => $user['id']]);

        Response::ok([
            'balance' => $balance,
            'transactions' => $transactions->fetchAll(),
            'last_checkin' => $lastCheckin->fetch() ?: null,
        ]);
    }

    public static function transactions(): void
    {
        $user = Auth::requireUser();
        $db = Database::connection();
        $stmt = $db->prepare('SELECT * FROM wallet_transactions WHERE user_id = :user_id ORDER BY id DESC LIMIT 100');
        $stmt->execute(['user_id' => $user['id']]);
        Response::ok(['transactions' => $stmt->fetchAll()]);
    }

    public static function transfer(array $input): void
    {
        $user = Auth::requireUser();
        $receiverId = (int) ($input['receiver_id'] ?? 0);
        $amount = (int) ($input['amount'] ?? 0);
        if ($receiverId <= 0 || $receiverId === (int) $user['id']) {
            Response::error('转账对象不正确');
        }
        if ($amount <= 0) {
            Response::error('转账金额必须大于 0');
        }

        $db = Database::connection();
        $exists = $db->prepare('SELECT id, nickname FROM users WHERE id = :id LIMIT 1');
        $exists->execute(['id' => $receiverId]);
        $receiver = $exists->fetch();
        if (!$receiver) {
            Response::error('收款用户不存在', [], 404);
        }

        $db->beginTransaction();
        try {
            self::adjustBalance((int) $user['id'], $amount, 'out', 'transfer_out', '转账给 ' . $receiver['nickname'], $receiverId);
            self::adjustBalance($receiverId, $amount, 'in', 'transfer_in', '收到好友转账', (int) $user['id']);
            $db->commit();
        } catch (Throwable $e) {
            $db->rollBack();
            Response::error($e->getMessage(), [], 422);
        }
        Response::ok([], '转账成功');
    }

    public static function checkin(): void
    {
        $user = Auth::requireUser();
        $db = Database::connection();
        $stmt = $db->prepare('SELECT * FROM checkin_records WHERE user_id = :user_id AND checkin_date = :date LIMIT 1');
        $stmt->execute(['user_id' => $user['id'], 'date' => today()]);
        if ($stmt->fetch()) {
            Response::error('今天已经签过到了');
        }

        $last = $db->prepare('SELECT * FROM checkin_records WHERE user_id = :user_id ORDER BY checkin_date DESC LIMIT 1');
        $last->execute(['user_id' => $user['id']]);
        $lastRow = $last->fetch();
        $streak = 1;
        if ($lastRow && date('Y-m-d', strtotime($lastRow['checkin_date'] . ' +1 day')) === today()) {
            $streak = (int) $lastRow['streak'] + 1;
        }
        $reward = app_config()['defaults']['checkin_reward'] + ($streak > 1 ? app_config()['defaults']['continuous_bonus'] : 0);

        $db->beginTransaction();
        try {
            $insert = $db->prepare('INSERT INTO checkin_records (user_id, checkin_date, reward, streak, created_at) VALUES (:user_id, :checkin_date, :reward, :streak, :created_at)');
            $insert->execute([
                'user_id' => $user['id'],
                'checkin_date' => today(),
                'reward' => $reward,
                'streak' => $streak,
                'created_at' => now(),
            ]);
            self::adjustBalance((int) $user['id'], $reward, 'in', 'checkin', '每日签到奖励');
            TaskModule::touchProgress((int) $user['id'], 'checkin', 1);
            $db->commit();
        } catch (Throwable $e) {
            $db->rollBack();
            Response::error('签到失败：' . $e->getMessage(), [], 500);
        }

        Response::ok(['reward' => $reward, 'streak' => $streak], '签到成功');
    }

    public static function adjustBalance(int $userId, int $amount, string $direction, string $type, string $description, ?int $relatedUserId = null, ?int $relatedOrderId = null): void
    {
        $db = Database::connection();
        $wallet = $db->prepare('SELECT * FROM wallets WHERE user_id = :user_id LIMIT 1');
        $wallet->execute(['user_id' => $userId]);
        $walletRow = $wallet->fetch();
        if (!$walletRow) {
            $create = $db->prepare('INSERT INTO wallets (user_id, balance, created_at, updated_at) VALUES (:user_id, 0, :created_at, :updated_at)');
            $create->execute(['user_id' => $userId, 'created_at' => now(), 'updated_at' => now()]);
            $walletRow = ['balance' => 0];
        }
        $currentBalance = (int) $walletRow['balance'];
        $nextBalance = $direction === 'in' ? $currentBalance + $amount : $currentBalance - $amount;
        if ($nextBalance < 0) {
            throw new RuntimeException('鱼干余额不足');
        }
        $updateWallet = $db->prepare('UPDATE wallets SET balance = :balance, updated_at = :updated_at WHERE user_id = :user_id');
        $updateWallet->execute(['balance' => $nextBalance, 'updated_at' => now(), 'user_id' => $userId]);

        $updateUser = $db->prepare('UPDATE users SET fish_coins = :balance, updated_at = :updated_at WHERE id = :id');
        $updateUser->execute(['balance' => $nextBalance, 'updated_at' => now(), 'id' => $userId]);

        $transaction = $db->prepare('INSERT INTO wallet_transactions (user_id, type, amount, direction, description, related_user_id, related_order_id, created_at) VALUES (:user_id, :type, :amount, :direction, :description, :related_user_id, :related_order_id, :created_at)');
        $transaction->execute([
            'user_id' => $userId,
            'type' => $type,
            'amount' => $amount,
            'direction' => $direction,
            'description' => $description,
            'related_user_id' => $relatedUserId,
            'related_order_id' => $relatedOrderId,
            'created_at' => now(),
        ]);
    }
}
