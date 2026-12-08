<?php

namespace Fleetbase\Support\SocketCluster;

use Firebase\JWT\JWT;

/**
 * Signed passes for the live-update server (docker/socket/server.js). A console user's pass lets them listen; only
 * the backend's pass lets anything be sent.
 */
class SocketClusterPass
{
    public const CONSOLE_SECONDS = 3600;

    public const SERVER_SECONDS = 60;

    /** A shorter key is refused here and by the live-update server. */
    public const MINIMUM_KEY_LENGTH = 32;

    public static function console(string $userUuid): ?string
    {
        return static::issue(['role' => 'console', 'sub' => $userUuid], static::CONSOLE_SECONDS);
    }

    public static function server(): ?string
    {
        return static::issue(['role' => 'server'], static::SERVER_SECONDS);
    }

    /** Null when this installation has no usable key. */
    protected static function issue(array $claims, int $seconds): ?string
    {
        $key = config('fleetbase.socket.auth_key');

        if (!is_string($key) || strlen($key) < static::MINIMUM_KEY_LENGTH) {
            return null;
        }

        return JWT::encode($claims + ['exp' => time() + $seconds], $key, 'HS256');
    }
}
