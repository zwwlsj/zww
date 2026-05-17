<?php
require_once __DIR__ . '/../core/Bootstrap.php';
bootstrap_app();

require_once __DIR__ . '/../modules/TaskModule.php';
require_once __DIR__ . '/../modules/WalletModule.php';
require_once __DIR__ . '/../modules/ChatModule.php';
require_once __DIR__ . '/../modules/AuthModule.php';
require_once __DIR__ . '/../modules/UserModule.php';
require_once __DIR__ . '/../modules/FriendModule.php';
require_once __DIR__ . '/../modules/ShopModule.php';
require_once __DIR__ . '/../modules/AdminModule.php';
require_once __DIR__ . '/../modules/AIModule.php';

$action = $_GET['action'] ?? $_POST['action'] ?? '';
$input = request_data();

$routes = [
    'auth.register' => fn() => AuthModule::register($input),
    'auth.login' => fn() => AuthModule::login($input),
    'auth.logout' => fn() => AuthModule::logout(),
    'auth.me' => fn() => AuthModule::me(),

    'user.update_profile' => fn() => UserModule::updateProfile($input),
    'user.change_password' => fn() => UserModule::changePassword($input),
    'user.search' => fn() => UserModule::search($input),

    'friend.list' => fn() => FriendModule::list(),
    'friend.send_request' => fn() => FriendModule::sendRequest($input),
    'friend.respond' => fn() => FriendModule::respond($input),
    'friend.remove' => fn() => FriendModule::remove($input),
    'friend.blacklist' => fn() => FriendModule::blacklist($input),

    'chat.list' => fn() => ChatModule::listConversations(),
    'chat.messages' => fn() => ChatModule::messages($input),
    'chat.send' => fn() => ChatModule::send($input),
    'chat.favorite' => fn() => ChatModule::favorite($input),
    'chat.recall' => fn() => ChatModule::recall($input),
    'chat.upload' => fn() => ChatModule::upload(),
    'chat.create_group' => fn() => ChatModule::createGroup($input),

    'wallet.summary' => fn() => WalletModule::summary(),
    'wallet.transactions' => fn() => WalletModule::transactions(),
    'wallet.transfer' => fn() => WalletModule::transfer($input),
    'wallet.checkin' => fn() => WalletModule::checkin(),

    'task.list' => fn() => TaskModule::list(),
    'task.claim' => fn() => TaskModule::claim($input),

    'shop.list' => fn() => ShopModule::listProducts(),
    'shop.purchase' => fn() => ShopModule::purchase($input),
    'shop.my_items' => fn() => ShopModule::myItems(),
    'shop.equip' => fn() => ShopModule::equip($input),

    'admin.stats' => fn() => AdminModule::stats(),
    'admin.users' => fn() => AdminModule::users(),
    'admin.products' => fn() => AdminModule::products(),
    'admin.orders' => fn() => AdminModule::orders(),
    'admin.configs' => fn() => AdminModule::configs(),
    'admin.save_configs' => fn() => AdminModule::saveConfigs($input),

    'ai.chat' => fn() => AIModule::chat($input),
];

try {
    if ($action === '') {
        Response::ok(['site' => app_config()['name']], '初源CHAT API 在线');
    }
    if (!isset($routes[$action])) {
        Response::error('未知接口动作：' . $action, [], 404);
    }
    $routes[$action]();
} catch (Throwable $e) {
    Response::error('服务器异常：' . $e->getMessage(), [], 500);
}
