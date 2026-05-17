<?php
class AIModule
{
    public static function chat(array $input): void
    {
        Auth::requireUser();
        $message = trim((string) ($input['message'] ?? ''));
        if ($message === '') {
            Response::error('请输入消息内容');
        }

        $db = Database::connection();
        $stmt = $db->prepare('SELECT config_key, config_value FROM system_configs WHERE config_key IN (\'ai_endpoint\', \'ai_api_key\')');
        $stmt->execute();
        $configs = [];
        foreach ($stmt->fetchAll() as $row) {
            $configs[$row['config_key']] = $row['config_value'];
        }

        if (!empty($configs['ai_endpoint'])) {
            $ch = curl_init($configs['ai_endpoint']);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_POST => true,
                CURLOPT_HTTPHEADER => array_filter([
                    'Content-Type: application/json',
                    !empty($configs['ai_api_key']) ? 'Authorization: Bearer ' . $configs['ai_api_key'] : null,
                ]),
                CURLOPT_POSTFIELDS => json_encode(['message' => $message], JSON_UNESCAPED_UNICODE),
                CURLOPT_TIMEOUT => 15,
            ]);
            $response = curl_exec($ch);
            $error = curl_error($ch);
            curl_close($ch);
            if ($response !== false) {
                $decoded = json_decode($response, true);
                Response::ok([
                    'reply' => $decoded['reply'] ?? $response,
                    'mode' => 'remote',
                ], 'AI 响应成功');
            }
            Response::ok([
                'reply' => '外部 AI 接口调用失败：' . $error,
                'mode' => 'fallback',
            ], '已切换到回退响应');
        }

        $reply = '我是初源助手。你刚才说的是：“' . $message . '”。当前还没有配置外部 AI 接口，所以先由本地回退逻辑回复你。';
        Response::ok(['reply' => $reply, 'mode' => 'local'], 'AI 响应成功');
    }
}
