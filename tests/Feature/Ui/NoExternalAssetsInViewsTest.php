<?php

declare(strict_types=1);

namespace Tests\Feature\Ui;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

class NoExternalAssetsInViewsTest extends TestCase
{
    public function test_blade_views_do_not_reference_external_asset_hosts(): void
    {
        $viewsPath = dirname(__DIR__, 3).DIRECTORY_SEPARATOR.'resources'.DIRECTORY_SEPARATOR.'views';
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($viewsPath));

        $blockedHosts = [
            'cdn.jsdelivr.net',
            'unpkg.com',
            'cdnjs',
            'fonts.googleapis.com',
            'fonts.gstatic.com',
        ];

        $offenders = [];

        /** @var SplFileInfo $file */
        foreach ($iterator as $file) {
            if (! $file->isFile() || ! str_ends_with($file->getFilename(), '.blade.php')) {
                continue;
            }

            $lines = file($file->getPathname(), FILE_IGNORE_NEW_LINES);
            if ($lines === false) {
                $this->fail('Unable to read view: '.$file->getPathname());
            }

            foreach ($lines as $index => $line) {
                foreach ($blockedHosts as $host) {
                    if (str_contains($line, $host)) {
                        $relative = ltrim(str_replace([$viewsPath, '\\'], ['', '/'], $file->getPathname()), '/');
                        $offenders[] = $relative.':'.($index + 1).': '.trim($line);
                        break;
                    }
                }
            }
        }

        $this->assertSame(
            [],
            $offenders,
            "External asset references found in Blade views:\n".implode("\n", $offenders),
        );
    }
}
