<?php

declare(strict_types=1);

namespace NolvikoExt\ForumIcons;

use RuntimeException;

/**
 * Which image each forum has (2026-12-02): `icons.json` in the extension's private storage, forum ID => file name
 * (`{key}.{ext}`) of a core SiteImages file. Read without the database.
 */
final class IconStore
{
    public const FILE = '/^([a-f0-9]{64})\.(png|jpg|gif|webp)$/D';

    public function __construct(private readonly string $directory)
    {
    }

    /** @return array<int, string> */
    public function all(): array
    {
        $file = $this->directory . '/icons.json';
        $data = is_file($file) && !is_link($file) ? json_decode((string) file_get_contents($file), true, 4) : null;
        $icons = [];
        foreach (is_array($data) ? $data : [] as $forum => $name) {
            if (is_int($forum) && $forum > 0 && is_string($name) && preg_match(self::FILE, $name) === 1) {
                $icons[$forum] = $name;
            }
        }

        return $icons;
    }

    /** Sets or (null) removes a forum's image and returns the key of the file it replaced. */
    public function set(int $forum, ?string $name): ?string
    {
        $icons = $this->all();
        $old = $icons[$forum] ?? null;
        unset($icons[$forum]);
        if ($name !== null) {
            $icons[$forum] = $name;
        }
        $file = $this->directory . '/icons.json';
        $temporary = $file . '.' . bin2hex(random_bytes(6));
        $json = json_encode($icons, JSON_THROW_ON_ERROR | JSON_FORCE_OBJECT);
        if (@file_put_contents($temporary, $json, LOCK_EX) === false || !@rename($temporary, $file)) {
            @unlink($temporary);
            throw new RuntimeException('forum_icons_write_failed');
        }

        return $old === null ? null : substr($old, 0, 64);
    }
}
