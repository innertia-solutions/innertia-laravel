<?php
// src/Features/Features.php

namespace Innertia\Features;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Innertia\Facades\Innertia;
use Innertia\Settings\AppSettingsService;
use InvalidArgumentException;
use Throwable;

/**
 * Feature flags declared by the product in config('innertia.features').
 * Values live in `settings` under `features.<name>` (platform row, plus optional
 * per-tenant rows for tenant-scoped flags). Resolution: tenant → global → default.
 * Resolved values (missing ones included) are cached forever and invalidated on
 * every Setting write under the `features.` prefix (see FeaturesServiceProvider).
 */
final class Features
{
    public const KEY_PREFIX = 'features.';

    private const CACHE_PREFIX = 'innertia_features_';

    private static bool $settingsTable = false;

    /** @return array<string, array{label: string, description: string, default: bool, scope: string}> */
    public static function declared(): array
    {
        $out = [];
        foreach ((array) config('innertia.features', []) as $name => $def) {
            $def = (array) $def;
            $out[(string) $name] = [
                'label'       => (string) ($def['label'] ?? $name),
                'description' => (string) ($def['description'] ?? ''),
                'default'     => (bool) ($def['default'] ?? false),
                'scope'       => ($def['scope'] ?? 'platform') === 'tenant' ? 'tenant' : 'platform',
            ];
        }

        return $out;
    }

    public static function enabled(string $name, ?string $tenantId = null): bool
    {
        $def = self::declared()[$name] ?? null;
        if ($def === null) {
            Log::warning('innertia.features.undeclared', ['feature' => $name]);

            return false;
        }

        if ($def['scope'] === 'tenant') {
            $tenantId ??= self::currentTenantId();
            if ($tenantId !== null && Innertia::tenancyEnabled()) {
                $own = self::read($name, $tenantId);
                if ($own !== null) {
                    return $own;
                }
            }
        }

        return self::read($name, null) ?? $def['default'];
    }

    /** @return array<string, bool> */
    public static function all(?string $tenantId = null): array
    {
        $out = [];
        foreach (array_keys(self::declared()) as $name) {
            $out[$name] = self::enabled($name, $tenantId);
        }

        return $out;
    }

    /** Declaration + global value, for the platform console. */
    public static function definitions(): array
    {
        $out = [];
        foreach (self::declared() as $name => $def) {
            $out[] = ['name' => $name] + $def + ['enabled' => self::read($name, null) ?? $def['default']];
        }

        return $out;
    }

    public static function set(string $name, bool $value, ?string $tenantId = null): void
    {
        $def = self::declared()[$name] ?? throw new InvalidArgumentException("Feature [{$name}] is not declared.");

        if ($tenantId !== null && ($def['scope'] !== 'tenant' || ! Innertia::tenancyEnabled())) {
            throw new InvalidArgumentException("Feature [{$name}] has no tenant scope.");
        }

        self::store($tenantId)->set(self::KEY_PREFIX . $name, $value, 'boolean');
        self::forget($name, $tenantId);
    }

    public static function forget(string $name, ?string $tenantId = null): void
    {
        Cache::forget(self::cacheKey($name, $tenantId));
    }

    /** Clears the table memo and the platform-level cache entries. Useful in tests. */
    public static function flushCache(): void
    {
        self::$settingsTable = false;
        foreach (array_keys(self::declared()) as $name) {
            self::forget($name);
        }
    }

    private static function read(string $name, ?string $tenantId): ?bool
    {
        if (! self::settingsTableExists()) {
            return null;
        }

        try {
            $cached = Cache::rememberForever(self::cacheKey($name, $tenantId), function () use ($name, $tenantId) {
                $value = self::store($tenantId)->get(self::KEY_PREFIX . $name);

                // Wrapped so a missing value is cached too (a bare null is never stored).
                return ['v' => $value === null ? null : (bool) $value];
            });

            return $cached['v'] ?? null;
        } catch (Throwable) {
            return null;
        }
    }

    private static function store(?string $tenantId): AppSettingsService
    {
        if ($tenantId === null) {
            return new AppSettingsService();
        }

        return new class($tenantId) extends AppSettingsService {
            public function __construct(private readonly string $id) {}

            protected function tenantId(): mixed
            {
                return $this->id;
            }
        };
    }

    private static function currentTenantId(): ?string
    {
        if (! Innertia::tenancyEnabled()) {
            return null;
        }

        $id = Innertia::tenant()?->id;

        return $id === null ? null : (string) $id;
    }

    private static function settingsTableExists(): bool
    {
        if (self::$settingsTable) {
            return true;
        }

        try {
            // Only `true` is memoized: a later migrate turns it on without a flush.
            return self::$settingsTable = Schema::hasTable('settings');
        } catch (Throwable) {
            return false;
        }
    }

    private static function cacheKey(string $name, ?string $tenantId): string
    {
        return $tenantId === null
            ? self::CACHE_PREFIX . "platform_{$name}"
            : self::CACHE_PREFIX . "tenant_{$tenantId}_{$name}";
    }
}
