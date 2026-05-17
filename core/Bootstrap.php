<?php
require_once __DIR__ . '/Helpers.php';
require_once __DIR__ . '/Response.php';
require_once __DIR__ . '/Database.php';
require_once __DIR__ . '/Auth.php';

function bootstrap_app(): void
{
    date_default_timezone_set('Asia/Shanghai');
    session_start();

    ensure_directory(app_config()['storage_path']);
    ensure_directory(app_config()['upload_path']);
    ensure_directory(app_config()['upload_path'] . '/attachments');
    ensure_directory(app_config()['upload_path'] . '/avatars');

    initialize_database();
}

function initialize_database(): void
{
    static $initialized = false;
    if ($initialized) {
        return;
    }

    $db = Database::connection();

    $queries = [
        'CREATE TABLE IF NOT EXISTS users (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            email TEXT NOT NULL UNIQUE,
            password TEXT NOT NULL,
            nickname TEXT NOT NULL,
            avatar TEXT DEFAULT NULL,
            bio TEXT DEFAULT \'这个人很懒，还没有签名\',
            fish_coins INTEGER NOT NULL DEFAULT 0,
            theme TEXT DEFAULT \'aurora\',
            bubble TEXT DEFAULT \'default\',
            avatar_frame TEXT DEFAULT \'default\',
            is_admin INTEGER NOT NULL DEFAULT 0,
            created_at TEXT NOT NULL,
            updated_at TEXT NOT NULL
        )',
        'CREATE TABLE IF NOT EXISTS user_tokens (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER NOT NULL,
            token TEXT NOT NULL UNIQUE,
            expires_at TEXT NOT NULL,
            created_at TEXT NOT NULL,
            FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE
        )',
        'CREATE TABLE IF NOT EXISTS friend_requests (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            sender_id INTEGER NOT NULL,
            receiver_id INTEGER NOT NULL,
            message TEXT DEFAULT NULL,
            status TEXT NOT NULL DEFAULT \'pending\',
            created_at TEXT NOT NULL,
            updated_at TEXT NOT NULL,
            FOREIGN KEY(sender_id) REFERENCES users(id) ON DELETE CASCADE,
            FOREIGN KEY(receiver_id) REFERENCES users(id) ON DELETE CASCADE
        )',
        'CREATE TABLE IF NOT EXISTS friendships (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER NOT NULL,
            friend_id INTEGER NOT NULL,
            created_at TEXT NOT NULL,
            UNIQUE(user_id, friend_id),
            FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE,
            FOREIGN KEY(friend_id) REFERENCES users(id) ON DELETE CASCADE
        )',
        'CREATE TABLE IF NOT EXISTS blacklists (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER NOT NULL,
            blocked_user_id INTEGER NOT NULL,
            created_at TEXT NOT NULL,
            UNIQUE(user_id, blocked_user_id),
            FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE,
            FOREIGN KEY(blocked_user_id) REFERENCES users(id) ON DELETE CASCADE
        )',
        'CREATE TABLE IF NOT EXISTS conversations (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            type TEXT NOT NULL,
            name TEXT DEFAULT NULL,
            avatar TEXT DEFAULT NULL,
            owner_id INTEGER DEFAULT NULL,
            last_message_id INTEGER DEFAULT NULL,
            created_at TEXT NOT NULL,
            updated_at TEXT NOT NULL
        )',
        'CREATE TABLE IF NOT EXISTS conversation_members (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            conversation_id INTEGER NOT NULL,
            user_id INTEGER NOT NULL,
            unread_count INTEGER NOT NULL DEFAULT 0,
            last_read_message_id INTEGER DEFAULT NULL,
            joined_at TEXT NOT NULL,
            UNIQUE(conversation_id, user_id),
            FOREIGN KEY(conversation_id) REFERENCES conversations(id) ON DELETE CASCADE,
            FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE
        )',
        'CREATE TABLE IF NOT EXISTS messages (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            conversation_id INTEGER NOT NULL,
            user_id INTEGER NOT NULL,
            type TEXT NOT NULL DEFAULT \'text\',
            content TEXT DEFAULT NULL,
            attachment_path TEXT DEFAULT NULL,
            attachment_name TEXT DEFAULT NULL,
            is_recalled INTEGER NOT NULL DEFAULT 0,
            created_at TEXT NOT NULL,
            FOREIGN KEY(conversation_id) REFERENCES conversations(id) ON DELETE CASCADE,
            FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE
        )',
        'CREATE TABLE IF NOT EXISTS message_reads (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            message_id INTEGER NOT NULL,
            user_id INTEGER NOT NULL,
            created_at TEXT NOT NULL,
            UNIQUE(message_id, user_id),
            FOREIGN KEY(message_id) REFERENCES messages(id) ON DELETE CASCADE,
            FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE
        )',
        'CREATE TABLE IF NOT EXISTS message_favorites (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            message_id INTEGER NOT NULL,
            user_id INTEGER NOT NULL,
            created_at TEXT NOT NULL,
            UNIQUE(message_id, user_id),
            FOREIGN KEY(message_id) REFERENCES messages(id) ON DELETE CASCADE,
            FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE
        )',
        'CREATE TABLE IF NOT EXISTS wallets (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER NOT NULL UNIQUE,
            balance INTEGER NOT NULL DEFAULT 0,
            created_at TEXT NOT NULL,
            updated_at TEXT NOT NULL,
            FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE
        )',
        'CREATE TABLE IF NOT EXISTS wallet_transactions (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER NOT NULL,
            type TEXT NOT NULL,
            amount INTEGER NOT NULL,
            direction TEXT NOT NULL,
            description TEXT NOT NULL,
            related_user_id INTEGER DEFAULT NULL,
            related_order_id INTEGER DEFAULT NULL,
            created_at TEXT NOT NULL,
            FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE
        )',
        'CREATE TABLE IF NOT EXISTS checkin_records (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER NOT NULL,
            checkin_date TEXT NOT NULL,
            reward INTEGER NOT NULL,
            streak INTEGER NOT NULL DEFAULT 1,
            created_at TEXT NOT NULL,
            UNIQUE(user_id, checkin_date),
            FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE
        )',
        'CREATE TABLE IF NOT EXISTS tasks (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            title TEXT NOT NULL,
            description TEXT NOT NULL,
            reward INTEGER NOT NULL,
            target_count INTEGER NOT NULL DEFAULT 1,
            task_type TEXT NOT NULL,
            is_active INTEGER NOT NULL DEFAULT 1
        )',
        'CREATE TABLE IF NOT EXISTS task_claims (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            task_id INTEGER NOT NULL,
            user_id INTEGER NOT NULL,
            progress INTEGER NOT NULL DEFAULT 0,
            claimed_at TEXT DEFAULT NULL,
            created_at TEXT NOT NULL,
            UNIQUE(task_id, user_id),
            FOREIGN KEY(task_id) REFERENCES tasks(id) ON DELETE CASCADE,
            FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE
        )',
        'CREATE TABLE IF NOT EXISTS shop_categories (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            name TEXT NOT NULL,
            slug TEXT NOT NULL UNIQUE
        )',
        'CREATE TABLE IF NOT EXISTS shop_products (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            category_id INTEGER NOT NULL,
            name TEXT NOT NULL,
            product_type TEXT NOT NULL,
            price INTEGER NOT NULL,
            description TEXT NOT NULL,
            asset_value TEXT DEFAULT NULL,
            is_active INTEGER NOT NULL DEFAULT 1,
            created_at TEXT NOT NULL,
            FOREIGN KEY(category_id) REFERENCES shop_categories(id)
        )',
        'CREATE TABLE IF NOT EXISTS shop_orders (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER NOT NULL,
            product_id INTEGER NOT NULL,
            amount INTEGER NOT NULL,
            created_at TEXT NOT NULL,
            FOREIGN KEY(user_id) REFERENCES users(id),
            FOREIGN KEY(product_id) REFERENCES shop_products(id)
        )',
        'CREATE TABLE IF NOT EXISTS user_items (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER NOT NULL,
            product_id INTEGER NOT NULL,
            is_equipped INTEGER NOT NULL DEFAULT 0,
            created_at TEXT NOT NULL,
            UNIQUE(user_id, product_id),
            FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE,
            FOREIGN KEY(product_id) REFERENCES shop_products(id) ON DELETE CASCADE
        )',
        'CREATE TABLE IF NOT EXISTS system_configs (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            config_key TEXT NOT NULL UNIQUE,
            config_value TEXT NOT NULL,
            updated_at TEXT NOT NULL
        )'
    ];

    foreach ($queries as $query) {
        $db->exec($query);
    }

    seed_defaults($db);
    $initialized = true;
}

function seed_defaults(PDO $db): void
{
    $defaults = app_config()['defaults'];
    $exists = (int) $db->query('SELECT COUNT(*) FROM users')->fetchColumn();
    if ($exists === 0) {
        $password = password_hash($defaults['admin_password'], PASSWORD_DEFAULT);
        $stmt = $db->prepare('INSERT INTO users (email, password, nickname, avatar, bio, fish_coins, theme, bubble, avatar_frame, is_admin, created_at, updated_at) VALUES (:email, :password, :nickname, :avatar, :bio, :fish_coins, :theme, :bubble, :avatar_frame, :is_admin, :created_at, :updated_at)');
        $stmt->execute([
            'email' => 'admin@chuyuan.chat',
            'password' => $password,
            'nickname' => '系统管理员',
            'avatar' => null,
            'bio' => '负责维护初源CHAT秩序',
            'fish_coins' => 9999,
            'theme' => 'aurora',
            'bubble' => 'default',
            'avatar_frame' => 'default',
            'is_admin' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $adminId = (int) $db->lastInsertId();
        $wallet = $db->prepare('INSERT INTO wallets (user_id, balance, created_at, updated_at) VALUES (:user_id, :balance, :created_at, :updated_at)');
        $wallet->execute([
            'user_id' => $adminId,
            'balance' => 9999,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    $taskCount = (int) $db->query('SELECT COUNT(*) FROM tasks')->fetchColumn();
    if ($taskCount === 0) {
        $tasks = [
            ['完善资料', '填写个性签名即可领取奖励', 20, 1, 'profile'],
            ['发送第一条消息', '在任意会话中发送 1 条消息', 15, 1, 'message'],
            ['完成一次签到', '完成今日签到', 10, 1, 'checkin'],
        ];
        $stmt = $db->prepare('INSERT INTO tasks (title, description, reward, target_count, task_type, is_active) VALUES (:title, :description, :reward, :target_count, :task_type, 1)');
        foreach ($tasks as $task) {
            $stmt->execute([
                'title' => $task[0],
                'description' => $task[1],
                'reward' => $task[2],
                'target_count' => $task[3],
                'task_type' => $task[4],
            ]);
        }
    }

    $categoryCount = (int) $db->query('SELECT COUNT(*) FROM shop_categories')->fetchColumn();
    if ($categoryCount === 0) {
        $categories = [
            ['主题皮肤', 'theme'],
            ['头像框', 'frame'],
            ['聊天气泡', 'bubble'],
            ['会员服务', 'vip'],
        ];
        $stmt = $db->prepare('INSERT INTO shop_categories (name, slug) VALUES (:name, :slug)');
        foreach ($categories as $category) {
            $stmt->execute(['name' => $category[0], 'slug' => $category[1]]);
        }
    }

    $productCount = (int) $db->query('SELECT COUNT(*) FROM shop_products')->fetchColumn();
    if ($productCount === 0) {
        $categoryMap = [];
        foreach ($db->query('SELECT id, slug FROM shop_categories') as $row) {
            $categoryMap[$row['slug']] = $row['id'];
        }
        $products = [
            [$categoryMap['theme'], '极光主题', 'theme', 120, '蓝紫渐变主题皮肤', 'aurora'],
            [$categoryMap['theme'], '星云主题', 'theme', 180, '更深色的星云聊天背景', 'nebula'],
            [$categoryMap['frame'], '月辉头像框', 'avatar_frame', 88, '柔和光泽头像框', 'moonlight'],
            [$categoryMap['bubble'], '海盐气泡', 'bubble', 66, '清透聊天气泡', 'sea_salt'],
            [$categoryMap['vip'], '月度会员', 'vip', 300, '基础会员服务', 'vip_monthly'],
        ];
        $stmt = $db->prepare('INSERT INTO shop_products (category_id, name, product_type, price, description, asset_value, is_active, created_at) VALUES (:category_id, :name, :product_type, :price, :description, :asset_value, 1, :created_at)');
        foreach ($products as $product) {
            $stmt->execute([
                'category_id' => $product[0],
                'name' => $product[1],
                'product_type' => $product[2],
                'price' => $product[3],
                'description' => $product[4],
                'asset_value' => $product[5],
                'created_at' => now(),
            ]);
        }
    }

    $configCount = (int) $db->query('SELECT COUNT(*) FROM system_configs')->fetchColumn();
    if ($configCount === 0) {
        $configs = [
            ['site_name', '初源CHAT'],
            ['smtp_host', 'smtp.example.com'],
            ['smtp_port', '465'],
            ['smtp_user', 'demo@example.com'],
            ['smtp_pass', 'change-me'],
            ['ai_endpoint', ''],
            ['ai_api_key', ''],
        ];
        $stmt = $db->prepare('INSERT INTO system_configs (config_key, config_value, updated_at) VALUES (:config_key, :config_value, :updated_at)');
        foreach ($configs as $config) {
            $stmt->execute([
                'config_key' => $config[0],
                'config_value' => $config[1],
                'updated_at' => now(),
            ]);
        }
    }
}
