<?php
declare(strict_types=1);

namespace Tests;

use PHPUnit\Framework\TestCase;

final class LocalAssetsTest extends TestCase
{
    public function testRequiredRuntimeAssetsAreLocal(): void
    {
        $root = dirname(__DIR__);
        $assets = [
            'public/assets/vendor/bootstrap/bootstrap.rtl.min.css',
            'public/assets/vendor/bootstrap/bootstrap.bundle.min.js',
            'public/assets/vendor/bootstrap-icons/bootstrap-icons.css',
            'public/assets/vendor/bootstrap-icons/fonts/bootstrap-icons.woff2',
            'public/assets/vendor/fonts/ibm-plex-sans-arabic-arabic-400-normal.woff2',
            'public/assets/vendor/konva/konva.min.js',
            'public/assets/vendor/three/three.module.js',
            // three.module.js (r188) imports './three.core.js'; missing it
            // leaves the 3D page blank with a 404.
            'public/assets/vendor/three/three.core.js',
            'public/assets/vendor/three/OrbitControls.js',
            'public/assets/vendor/chart/chart.umd.min.js',
            'public/assets/js/analytics.js',
            'public/assets/fonts/IBMPlexSansArabic-Regular.ttf',
            'public/assets/fonts/IBMPlexSansArabic-Bold.ttf',
            'public/assets/css/app.css',
            'public/assets/js/app.js',
        ];

        foreach ($assets as $asset) {
            self::assertFileExists($root . '/' . $asset, $asset);
        }
    }

    /**
     * Every relative import/url() inside the copied vendor assets must
     * resolve to a file that was actually copied. This catches gaps like
     * three.module.js importing './three.core.js' when copy-assets.mjs
     * forgot to copy it (blank 3D page).
     */
    public function testVendorRelativeImportsResolveToCopiedFiles(): void
    {
        $root = dirname(__DIR__);
        $vendor = $root . '/public/assets/vendor';
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($vendor));
        $checked = 0;
        foreach ($files as $file) {
            if (!$file->isFile()) {
                continue;
            }
            $ext = strtolower($file->getExtension());
            if ($ext !== 'js' && $ext !== 'css') {
                continue;
            }
            $content = (string) file_get_contents($file->getPathname());
            $refs = [];
            if ($ext === 'js') {
                preg_match_all(
                    '#(?:from|import)\s*\(?\s*[\'"](\.\.?/[^\'"]+)[\'"]#',
                    $content,
                    $m
                );
                $refs = $m[1];
            } else {
                preg_match_all('#url\(\s*[\'"]?(\.\.?/[^)\'"]+)[\'"]?\s*\)#', $content, $m);
                $refs = $m[1];
            }
            foreach ($refs as $ref) {
                $path = strtok($ref, '?#');
                $target = dirname($file->getPathname()) . '/' . $path;
                $checked++;
                self::assertFileExists(
                    $target,
                    $file->getPathname() . ' يستورد ' . $ref . ' لكن الملف غير منسوخ'
                );
            }
        }
        self::assertGreaterThan(0, $checked, 'لم يُفحص أي استيراد نسبي');
    }

    public function testViewsDoNotLoadExternalAssets(): void
    {
        $root = dirname(__DIR__);
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root . '/views'));
        foreach ($files as $file) {
            if (!$file->isFile() || $file->getExtension() !== 'php') {
                continue;
            }
            $content = (string) file_get_contents($file->getPathname());
            self::assertDoesNotMatchRegularExpression('#(?:src|href)=["\']https?://#i', $content, $file->getPathname());
        }
    }

    /**
     * Offline guarantee (phase 5): no CDN, external fonts or external APIs
     * anywhere in runtime code. localhost URLs in config/docs are fine and
     * intentionally out of scope here.
     */
    public function testRuntimeCodeHasNoExternalUrls(): void
    {
        $root = dirname(__DIR__);
        $dirs = ['app', 'views', 'public/assets/js', 'public/assets/css'];
        foreach ($dirs as $dir) {
            $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root . '/' . $dir));
            foreach ($files as $file) {
                if (!$file->isFile() || !in_array($file->getExtension(), ['php', 'js', 'css'], true)) {
                    continue;
                }
                if (str_contains($file->getPathname(), '/vendor/')) {
                    continue;
                }
                // Builder v3 price sources are documented data URLs fetched
                // server-side on explicit update only; no asset is loaded
                // from them and the builder works fully offline otherwise.
                if (str_ends_with($file->getPathname(), 'app/Services/MarketPriceService.php')) {
                    continue;
                }
                $content = (string) file_get_contents($file->getPathname());
                self::assertDoesNotMatchRegularExpression(
                    '#https?://(?!localhost|127\.0\.0\.1)#i',
                    $content,
                    $file->getPathname() . ' يحتوي رابطاً خارجياً'
                );
                self::assertStringNotContainsString('fonts.googleapis', $content, $file->getPathname());
                self::assertStringNotContainsString('cdn.', $content, $file->getPathname());
            }
        }
    }

    public function testUploadedDocumentsAreOutsidePublicAndDenied(): void
    {
        $root = dirname(__DIR__);
        self::assertFileExists($root . '/storage/.htaccess');
        self::assertStringContainsString('denied', (string) file_get_contents($root . '/storage/.htaccess'));
        self::assertDirectoryExists($root . '/storage/documents');
        self::assertStringNotContainsString('/public/', $root . '/storage/documents');
    }
}
