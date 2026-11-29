<?php

namespace Tests\Unit;

use Tests\TestCase;

class CorsConfigTest extends TestCase
{
    public function test_production_filters_out_wildcard_origins_while_preserving_valid_origins(): void
    {
        $originalAppEnv = getenv('APP_ENV');
        $originalCors = getenv('CORS_ALLOWED_ORIGINS');

        try {
            $this->setEnvVar('APP_ENV', 'production');
            $this->setEnvVar('CORS_ALLOWED_ORIGINS', '*');

            $wildcardOnly = require config_path('cors.php');
            $this->assertSame([], $wildcardOnly['allowed_origins']);

            $this->setEnvVar('CORS_ALLOWED_ORIGINS', '*, https://app.example.com, https://admin.example.com');
            $mixed = require config_path('cors.php');
            $this->assertSame(['https://app.example.com', 'https://admin.example.com'], $mixed['allowed_origins']);
            $this->assertFalse($mixed['supports_credentials']);

            $this->setEnvVar('APP_ENV', 'local');
            $this->clearEnvVar('CORS_ALLOWED_ORIGINS');
            $localDefaults = require config_path('cors.php');
            $this->assertSame(['http://localhost:5173', 'http://127.0.0.1:5173'], $localDefaults['allowed_origins']);
        } finally {
            if ($originalAppEnv === false) {
                $this->clearEnvVar('APP_ENV');
            } else {
                $this->setEnvVar('APP_ENV', $originalAppEnv);
            }

            if ($originalCors === false) {
                $this->clearEnvVar('CORS_ALLOWED_ORIGINS');
            } else {
                $this->setEnvVar('CORS_ALLOWED_ORIGINS', $originalCors);
            }
        }
    }

    private function setEnvVar(string $key, string $value): void
    {
        putenv("{$key}={$value}");
        $_ENV[$key] = $value;
        $_SERVER[$key] = $value;
    }

    private function clearEnvVar(string $key): void
    {
        putenv($key);
        unset($_ENV[$key], $_SERVER[$key]);
    }
}
