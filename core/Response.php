<?php
class Response
{
    public static function json(bool $success, string $message = '', array $data = [], array $errors = [], int $status = 200): void
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'success' => $success,
            'message' => $message,
            'data' => $data,
            'errors' => $errors,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    public static function ok(array $data = [], string $message = '操作成功'): void
    {
        self::json(true, $message, $data);
    }

    public static function error(string $message, array $errors = [], int $status = 400): void
    {
        self::json(false, $message, [], $errors, $status);
    }
}
