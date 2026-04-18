<?php
declare(strict_types=1);

class JsonResponse
{
    public static function ok(array $data = []): void
    {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        exit;
    }

    public static function err(string $message, int $code = 400, array $extra = []): void
    {
        http_response_code($code);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['error' => $message] + $extra);
        exit;
    }
}
