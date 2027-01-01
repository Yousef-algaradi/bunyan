<?php
declare(strict_types=1);

namespace Tests;

use PHPUnit\Framework\TestCase;

/**
 * Regression guard for the Vercel Web Interface Guidelines audit pass
 * (see DESIGN.md). Static checks over views + CSS/JS so the fixed
 * accessibility basics cannot silently regress.
 */
final class DesignAuditTest extends TestCase
{
    /** @return array<string,string> path => contents */
    private function views(): array
    {
        $root = dirname(__DIR__) . '/views';
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root));
        $out = [];
        foreach ($files as $file) {
            if ($file->isFile() && $file->getExtension() === 'php') {
                $out[$file->getPathname()] = (string) file_get_contents($file->getPathname());
            }
        }
        return $out;
    }

    public function testLayoutsHaveSkipLinkThemeAndDrawerAria(): void
    {
        $app = (string) file_get_contents(dirname(__DIR__) . '/views/layouts/app.php');
        self::assertStringContainsString('class="skip-link" href="#main-content"', $app);
        self::assertStringContainsString('id="main-content"', $app);
        self::assertStringContainsString('aria-controls="app-sidebar"', $app);
        self::assertStringContainsString('name="theme-color"', $app);
        self::assertStringContainsString('data-sidebar-close', $app);
        self::assertStringContainsString('data-sidebar-scrim', $app);

        $auth = (string) file_get_contents(dirname(__DIR__) . '/views/layouts/auth.php');
        self::assertStringContainsString('class="skip-link" href="#auth-main"', $auth);
        self::assertStringContainsString('name="theme-color"', $auth);
    }

    public function testEveryLabelIsAssociatedWithAControl(): void
    {
        foreach ($this->views() as $path => $content) {
            preg_match_all('#<label\b([^>]*)>(.*?)</label>#s', $content, $matches, PREG_SET_ORDER);
            foreach ($matches as $match) {
                $associated = str_contains($match[1], 'for=')
                    || preg_match('#<(input|select|textarea)\b#', $match[2]) === 1;
                self::assertTrue($associated, $path . ' فيه label غير مرتبط بحقل: ' . mb_substr($match[0], 0, 80));
            }
        }
    }

    public function testIconOnlyButtonsAndDecorativeIconsAreLabelledOrHidden(): void
    {
        foreach ($this->views() as $path => $content) {
            preg_match_all('#<i class="bi [^"]*"(?![^>]*aria-hidden)>#', $content, $icons);
            self::assertSame([], $icons[0], $path . ' فيه أيقونة زخرفية دون aria-hidden');

            preg_match_all('#<button\b([^>]*)>(.*?)</button>#s', $content, $buttons, PREG_SET_ORDER);
            foreach ($buttons as $button) {
                $text = trim((string) preg_replace('#<\?.*?\?>#s', '', strip_tags($button[2])));
                if ($text === '' && !str_contains($button[2], '?>')) {
                    self::assertStringContainsString(
                        'aria-label=',
                        $button[1],
                        $path . ' فيه زر أيقونة دون aria-label'
                    );
                }
            }
        }
    }

    public function testNumberInputsDeclareInputmodeAndTableHeadersScope(): void
    {
        foreach ($this->views() as $path => $content) {
            preg_match_all('#<input\b[^>]*type="number"[^>]*>#', $content, $inputs);
            foreach ($inputs[0] as $input) {
                self::assertStringContainsString('inputmode=', $input, $path . ': ' . $input);
            }
            preg_match_all('#<th(?![a-z])[^>]*>#', $content, $headers);
            foreach ($headers[0] as $header) {
                self::assertStringContainsString('scope="col"', $header, $path . ': ' . $header);
            }
        }
    }

    public function testCssKeepsFocusTouchAndReducedMotionRules(): void
    {
        $css = (string) file_get_contents(dirname(__DIR__) . '/public/assets/css/app.css');
        self::assertStringContainsString(':focus-visible', $css);
        self::assertStringContainsString('prefers-reduced-motion', $css);
        self::assertStringContainsString('touch-action:manipulation', $css);
        self::assertStringContainsString('.btn-sm{min-height:44px}', $css);
        self::assertStringContainsString('overscroll-behavior:contain', $css);
        self::assertStringContainsString('env(safe-area-inset-bottom)', $css);
        self::assertStringNotContainsString('transition:all', $css);
        self::assertStringNotContainsString('transition: all', $css);

        $js = (string) file_get_contents(dirname(__DIR__) . '/public/assets/js/app.js');
        self::assertStringContainsString("'Escape'", $js);
        self::assertStringContainsString('aria-expanded', $js);
        self::assertStringContainsString('aria-busy', $js);
    }
}
