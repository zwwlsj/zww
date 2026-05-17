<?php
class ShopModule
{
    public static function listProducts(): void
    {
        Auth::requireUser();
        $db = Database::connection();
        $categories = $db->query('SELECT * FROM shop_categories ORDER BY id ASC')->fetchAll();
        $products = $db->query('SELECT sp.*, sc.name AS category_name, sc.slug AS category_slug FROM shop_products sp JOIN shop_categories sc ON sc.id = sp.category_id WHERE sp.is_active = 1 ORDER BY sp.id ASC')->fetchAll();
        Response::ok(['categories' => $categories, 'products' => $products]);
    }

    public static function purchase(array $input): void
    {
        $user = Auth::requireUser();
        $productId = (int) ($input['product_id'] ?? 0);
        $db = Database::connection();
        $stmt = $db->prepare('SELECT * FROM shop_products WHERE id = :id AND is_active = 1 LIMIT 1');
        $stmt->execute(['id' => $productId]);
        $product = $stmt->fetch();
        if (!$product) {
            Response::error('商品不存在', [], 404);
        }

        $owned = $db->prepare('SELECT id FROM user_items WHERE user_id = :user_id AND product_id = :product_id LIMIT 1');
        $owned->execute(['user_id' => $user['id'], 'product_id' => $productId]);
        if ($owned->fetch()) {
            Response::error('你已经拥有该商品');
        }

        $db->beginTransaction();
        try {
            WalletModule::adjustBalance((int) $user['id'], (int) $product['price'], 'out', 'shop_purchase', '购买商品：' . $product['name']);
            $orderStmt = $db->prepare('INSERT INTO shop_orders (user_id, product_id, amount, created_at) VALUES (:user_id, :product_id, :amount, :created_at)');
            $orderStmt->execute([
                'user_id' => $user['id'],
                'product_id' => $productId,
                'amount' => $product['price'],
                'created_at' => now(),
            ]);
            $orderId = (int) $db->lastInsertId();
            $itemStmt = $db->prepare('INSERT INTO user_items (user_id, product_id, is_equipped, created_at) VALUES (:user_id, :product_id, 0, :created_at)');
            $itemStmt->execute([
                'user_id' => $user['id'],
                'product_id' => $productId,
                'created_at' => now(),
            ]);
            $tx = $db->prepare('UPDATE wallet_transactions
                SET related_order_id = :related_order_id
                WHERE id = (
                    SELECT id FROM wallet_transactions
                    WHERE user_id = :user_id AND type = :type AND related_order_id IS NULL
                    ORDER BY id DESC
                    LIMIT 1
                )');
            $tx->execute(['related_order_id' => $orderId, 'user_id' => $user['id'], 'type' => 'shop_purchase']);
            $db->commit();
        } catch (Throwable $e) {
            $db->rollBack();
            Response::error('购买失败：' . $e->getMessage(), [], 422);
        }
        Response::ok([], '购买成功');
    }

    public static function myItems(): void
    {
        $user = Auth::requireUser();
        $db = Database::connection();
        $sql = 'SELECT ui.id, ui.is_equipped, ui.created_at, sp.name, sp.product_type, sp.asset_value, sp.description
            FROM user_items ui
            JOIN shop_products sp ON sp.id = ui.product_id
            WHERE ui.user_id = :user_id
            ORDER BY ui.id DESC';
        $stmt = $db->prepare($sql);
        $stmt->execute(['user_id' => $user['id']]);
        Response::ok(['items' => $stmt->fetchAll()]);
    }

    public static function equip(array $input): void
    {
        $user = Auth::requireUser();
        $itemId = (int) ($input['item_id'] ?? 0);
        $db = Database::connection();
        $stmt = $db->prepare('SELECT ui.*, sp.product_type, sp.asset_value FROM user_items ui JOIN shop_products sp ON sp.id = ui.product_id WHERE ui.id = :id AND ui.user_id = :user_id LIMIT 1');
        $stmt->execute(['id' => $itemId, 'user_id' => $user['id']]);
        $item = $stmt->fetch();
        if (!$item) {
            Response::error('商品不存在', [], 404);
        }

        $fieldMap = [
            'theme' => 'theme',
            'bubble' => 'bubble',
            'avatar_frame' => 'avatar_frame',
        ];
        if (!isset($fieldMap[$item['product_type']])) {
            Response::error('该商品当前不支持佩戴');
        }
        $field = $fieldMap[$item['product_type']];
        $db->beginTransaction();
        try {
            $reset = $db->prepare('UPDATE user_items
                SET is_equipped = 0
                WHERE id IN (
                    SELECT ui.id
                    FROM user_items ui
                    JOIN shop_products sp ON sp.id = ui.product_id
                    WHERE ui.user_id = :user_id AND sp.product_type = :product_type
                )');
            $reset->execute([
                'user_id' => $user['id'],
                'product_type' => $item['product_type'],
            ]);
            $db->prepare('UPDATE user_items SET is_equipped = 1 WHERE id = :id')->execute(['id' => $itemId]);
            $sql = sprintf('UPDATE users SET %s = :value, updated_at = :updated_at WHERE id = :id', $field);
            $db->prepare($sql)->execute(['value' => $item['asset_value'], 'updated_at' => now(), 'id' => $user['id']]);
            $db->commit();
        } catch (Throwable $e) {
            $db->rollBack();
            Response::error('使用商品失败：' . $e->getMessage(), [], 500);
        }
        Response::ok(['user' => Auth::currentUser()], '已切换商品效果');
    }
}
