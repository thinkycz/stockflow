<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Config;

\test('queue defaults protect long jobs and reject unsafe reservations', function (): void {
    $this->artisan('stockflow:queue:diagnose')->assertSuccessful();
    Config::set('queue.connections.redis.retry_after', 150);
    $this->artisan('stockflow:queue:diagnose')->assertFailed();
});

\test('queue checks include supervisor overrides and provider limits', function (): void {
    $this->artisan('stockflow:queue:diagnose --worker-timeout=300')->assertFailed();
    $this->artisan('stockflow:queue:diagnose --assistant-timeout=180')->assertFailed();
    Config::set('ai.assistant.timeout_seconds', 150);
    $this->artisan('stockflow:queue:diagnose')->assertFailed();
});

\test('a sync queue cannot pass production checks even when timeouts are valid', function (): void {
    Config::set('queue.default', 'sync');
    $this->artisan('stockflow:queue:diagnose --production')->assertFailed();
});
