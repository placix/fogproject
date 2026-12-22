<?php
/**
 * Legacy placement for tests that exercise task admission with a fake database.
 *
 * PHP version 7.4+
 */

class CheckInStoragePlacementFixture
{
    /** @return array{path: string, ftppath: string} */
    public static function resolve($image, $node, bool $checkLocalMount = false): array
    {
        return ['path' => '/images', 'ftppath' => '/images'];
    }

    public static function assertPoolWrite(int $nodeID, string $path): void
    {
    }
}

class_alias(CheckInStoragePlacementFixture::class, 'FOG\Util\StoragePaths');
