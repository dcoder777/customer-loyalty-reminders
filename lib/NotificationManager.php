<?php

declare(strict_types=1);

interface NotificationChannel
{
    public function send(array $recipient, string $message): array;
}

final class MockEmailChannel implements NotificationChannel
{
    public function send(array $recipient, string $message): array
    {
        return [
            'success' => true,
            'provider' => 'mock_email',
            'to' => $recipient['email'] ?? null,
            'message' => $message,
        ];
    }
}

final class MockSmsChannel implements NotificationChannel
{
    public function send(array $recipient, string $message): array
    {
        return [
            'success' => true,
            'provider' => 'mock_sms',
            'to' => $recipient['phone'] ?? null,
            'message' => $message,
        ];
    }
}

final class NotificationManager
{
    /** @var array<string, NotificationChannel> */
    private array $channels;

    public function __construct()
    {
        $this->channels = [
            'email' => new MockEmailChannel(),
            'sms' => new MockSmsChannel(),
        ];
    }

    public function dispatch(string $channel, array $recipient, string $message): array
    {
        $selected = $this->channels[$channel] ?? null;

        if (!$selected) {
            return ['success' => false, 'error' => 'Unsupported channel'];
        }

        return $selected->send($recipient, $message);
    }
}
