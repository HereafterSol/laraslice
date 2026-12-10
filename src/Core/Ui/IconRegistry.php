<?php

declare(strict_types=1);

namespace LaraSlice\Core\Ui;

use InvalidArgumentException;

/**
 * Semantic icon registry (C10 U5).
 *
 * Application and slice views name icons in LaraSlice's own
 * vocabulary (`icon:download`, `icon:next`, ...). This class is
 * the single adapter seam that resolves those names to the
 * currently selected icon implementation. The RTL-mirror flag
 * lives with the registry entry, not at call sites.
 */
final class IconRegistry
{
    private static ?array $registry = null;

    public static function path(): string
    {
        return dirname(__DIR__, 3).'/design-tokens/icons.json';
    }

    /** @return array<string, array{lucide: string, rtlMirror: bool}> */
    public static function all(): array
    {
        if (self::$registry === null) {
            $decoded = json_decode((string) file_get_contents(self::path()), true);
            if (! is_array($decoded) || ! is_array($decoded['icons'] ?? null)) {
                throw new InvalidArgumentException('Semantic icon registry is unreadable.');
            }
            self::$registry = $decoded['icons'];
        }

        return self::$registry;
    }

    public static function normalize(string $name): string
    {
        return str_starts_with($name, 'icon:') ? $name : 'icon:'.$name;
    }

    public static function has(string $name): bool
    {
        return isset(self::all()[self::normalize($name)]);
    }

    /** @return array{lucide: string, rtlMirror: bool} */
    public static function entry(string $name): array
    {
        $canonical = self::normalize($name);
        $entry = self::all()[$canonical] ?? null;
        if (! is_array($entry) || empty($entry['lucide'])) {
            throw new InvalidArgumentException("Unknown semantic icon [{$canonical}]. Register it in design-tokens/icons.json.");
        }

        return $entry;
    }

    public static function adapterComponent(string $name): string
    {
        return 'lucide-'.self::entry($name)['lucide'];
    }

    public static function shouldMirrorInRtl(string $name): bool
    {
        return (bool) (self::entry($name)['rtlMirror'] ?? false);
    }
}
