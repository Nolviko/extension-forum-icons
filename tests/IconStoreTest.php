<?php

declare(strict_types=1);

namespace NolvikoExt\ForumIcons\Tests;

use NolvikoExt\ForumIcons\IconStore;
use PHPUnit\Framework\TestCase;

final class IconStoreTest extends TestCase
{
    public function testSetReplaceRemoveAndBadData(): void
    {
        require_once dirname(__DIR__) . '/src/IconStore.php';
        $directory = sys_get_temp_dir() . '/nolviko-icons-' . bin2hex(random_bytes(4));
        mkdir($directory);
        $store = new IconStore($directory);
        $first = str_repeat('a', 64) . '.png';

        self::assertSame([], $store->all());
        self::assertNull($store->set(5, $first));
        self::assertSame([5 => $first], $store->all());
        self::assertSame(str_repeat('a', 64), $store->set(5, str_repeat('b', 64) . '.webp'));
        self::assertSame(str_repeat('b', 64), $store->set(5, null));
        self::assertSame([], $store->all());

        file_put_contents($directory . '/icons.json', '{"7":"../../etc.png","x":"y"}');
        self::assertSame([], $store->all());
        unlink($directory . '/icons.json');
        rmdir($directory);
    }
}
