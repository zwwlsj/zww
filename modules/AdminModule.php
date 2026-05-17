<?php
class AdminModule
{
    public static function stats(): void
    {
        Auth::requireAdmin();
        $db = Database::connection();
        Response::ok([
            'users' => (int) $db->query('SELECT COUNT(*) FROM users')->fetchColumn(),
            'conversations' => (int) $db->query('SELECT COUNT(*) FROM conversations')->fetchColumn(),
            'messages' => (int) $db->query('SELECT COUNT(*) FROM messages')->fetchColumn(),
            'orders' => (int) $db->query('SELECT COUNT(*) FROM shop_orders')->fetchColumn(),
            'transactions' => (int) $db->query('SELECT COUNT(*) FROM wallet_transactions')->fetchColumn(),
        ]);
    }

    public static function users(): void
    {
        Auth::requireAdmin();
        $db = Database::connection();
        $rows = $db->query('SELECT id, email, nickname, fish_coins, is_admin, created_at FROM users ORDER BY id DESC LIMIT 100')->fetchAll();
        Response::ok(['users' => $rows]);
    }

    public static function products(): void
    {
        Auth::requireAdmin();
        $db = Database::connection();
        $rows = $db->query('SELECT sp.*, sc.name AS category_name FROM shop_products sp JOIN shop_categories sc ON sc.id = sp.category_id ORDER BY sp.id DESC')->fetchAll();
        Response::ok(['products' => $rows]);
    }

    public static function orders(): void
    {
        Auth::requireAdmin();
        $db = Database::connection();
        $rows = $db->query('SELECT so.*, u.nickname, sp.name AS product_name FROM shop_orders so JOIN users u ON u.id = so.user_id JOIN shop_products sp ON sp.id = so.product_id ORDER BY so.id DESC LIMIT 100')->fetchAll();
        Response::ok(['orders' => $rows]);
    }

    public static function configs(): void
    {
        Auth::requireAdmin();
        $db = Database::connection();
        $rows = $db->query('SELECT config_key, config_value, updated_at FROM system_configs ORDER BY config_key ASC')->fetchAll();
        Response::ok(['configs' => $rows]);
    }

    public static function saveConfigs(array $input): void
    {
        Auth::requireAdmin();
        $configs = (array) ($input['configs'] ?? []);
        $db = Database::connection();
        $stmt = $db->prepare('INSERT INTO system_configs (config_key, config_value, updated_at) VALUES (:config_key, :config_value, :updated_at)
            ON CONFLICT(config_key) DO UPDATE SET config_value = excluded.config_value, updated_at = excluded.updated_at');
        foreach ($configs as $key => $value) {
            $stmt->execute([
                'config_key' => (string) $key,
                'config_value' => (string) $value,
                'updated_at' => now(),
            ]);
        }
        Response::ok([], '配置已保存');
    }
}
