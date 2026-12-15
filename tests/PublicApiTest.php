<?php

declare(strict_types=1);

/**
 * This file is part of XOOPS Helpers.
 *
 * @copyright 2000-2026 XOOPS Project (https://xoops.org/)
 * @license   MIT (https://opensource.org/license/mit)
 * @author    XOOPS Development Team
 */
namespace Xoops\Helpers\Tests;

use PHPUnit\Framework\TestCase;
use Xoops\Helpers\Contracts\UrlGeneratorInterface;
use Xoops\Helpers\Integration\XoopsCollection;
use Xoops\Helpers\Provider\ArrayCache;
use Xoops\Helpers\Service\Path;
use Xoops\Helpers\Service\Url;
use Xoops\Helpers\Utility\Data;
use Xoops\Helpers\Utility\Filesystem;
use Xoops\Helpers\Utility\HtmlBuilder;
use Xoops\Helpers\Utility\LocalizedFile;
use Xoops\Helpers\Utility\Pagination;
use Xoops\Helpers\Utility\Redirect;
use Xoops\Helpers\Utility\Str;

final class PublicApiTest extends TestCase
{
    public function testRelativeResolversAndAtomicReplacement(): void
    {
        self::assertSame(realpath(__FILE__), Filesystem::resolveFileWithin(__DIR__, basename(__FILE__), ['php']));
        self::assertNull(Filesystem::resolveFileWithin(__DIR__, '/' . basename(__FILE__)));
        self::assertNull(Filesystem::resolveFileWithin(__DIR__, basename(__FILE__), ['txt']));
        self::assertNull(Filesystem::resolveDirWithin(__DIR__, '../tests'));
        self::assertSame(realpath(__DIR__), Filesystem::resolveDirWithin(dirname(__DIR__), 'tests'));
        $from = tempnam(sys_get_temp_dir(), 'replace-src');
        $to = tempnam(sys_get_temp_dir(), 'replace-dst');
        try {
            file_put_contents($from, 'new');
            self::assertFalse(Filesystem::replace('file://' . $from, $to));
            self::assertFalse(Filesystem::replace($from, 'file://' . $to));
            self::assertTrue(Filesystem::replace($from, $to));
            self::assertSame('new', file_get_contents($to));
            self::assertFileDoesNotExist($from);
        } finally {
            if (is_file($from)) {
                unlink($from);
            }
            unlink($to);
        }
    }

    public function testHtmlWordLimitNamedArguments(): void
    {
        $html = '<p title="a>b">one<!--c-->&nbsp;<b>two three</b></p>';
        self::assertSame('<p title="a>b">one<!--c-->&nbsp;<b>two!</b></p>', Str::limitHtmlWords(value: $html, words: 2, end: '!'));
        self::assertSame($html, Str::limitHtmlWords($html, 3));
        self::assertSame('', Str::limitHtmlWords($html, 0));
    }

    public function testCacheAndCollectionShapes(): void
    {
        $cache = new ArrayCache();
        self::assertSame(['found' => false, 'value' => null], $cache->lookup('k'));
        $cache->set('k', null);
        self::assertSame(['found' => true, 'value' => null], $cache->lookup('k'));
        self::assertSame(['item'], (new XoopsCollection([9 => ['name' => 'item']]))->pluckVar('name')->all());
    }

    public function testTextAndData(): void
    {
        self::assertSame('abc**', Str::mask('abc', '*', 5, maskLength: 2));
        self::assertTrue(Str::isHttpUrl('HTTPS://example.org/path'));
        self::assertFalse(Str::isUrl('ftp://example.org', ['https']));
        self::assertSame('<b>a&amp;<i>é&hellip;</i></b>', Str::limitHtml('<b>a&amp;<i>été</i></b>', 3, '&hellip;'));
        self::assertSame('é...', Str::limitBytes('éété', 5));
        self::assertSame('é', Str::limitBytes('éété', 2));
        self::assertSame('<b>cat</b>', Str::limitHtml('<b>cat</b>', 3));
        self::assertSame('&apos;', HtmlBuilder::escape("'", true));
        self::assertSame('a=x%20y&amp;b=2', Data::toQueryString(['a' => 'x y', 'b' => 2], '&amp;'));
        self::assertSame("\xEF\xBB\xBF'=x,-1.5e3,'-5+1\n", Data::toCsv([['=x', '-1.5e3', '-5+1']], Data::CSV_BOM | Data::CSV_ESCAPE_FORMULAS));
    }

    public function testFromHandlerRejectsAMissingReader(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        XoopsCollection::fromHandler(new \stdClass());
    }

    public function testOnSiteTargetComparesNormalizedPathsExactly(): void
    {
        // The core bootstrap defines XOOPS_URL at the host root. Exercise a subdirectory install.
        $cases = [
            'https://EXAMPLE.test/./Site/news?q=1#top' => true,
            'https://example.test/other/../Site' => true,
            'https://example.test/site/news' => false,
            'https://example.test/Site/../other' => false,
            'https://example.test/Site/%2e%2E/other' => false,
            'https://example.test//Site' => false,
            'https://example.test/Site?next=/../' => true,
            'https://example.test/Site-old' => false,
            'https://example.test:8443/Site' => false,
            'https://user@example.test/Site' => false,
            'https://example.test/Site/a\\b' => false,
            "https://example.test/Site/a\nb" => false,
            'https://example.test/Site/..%2fother' => false,
            'https://example.test/Site/..%2Fother' => false,
            'https://example.test/Site/..%5cother' => false,
            'https://example.test/Site/..%5Cother' => false,
            'https://example.test/Site/news?next=%2F..%5C#%2f' => true,
            '/%2f%2fevil.test' => false,
            'news/..%5C..%5Cx' => false,
            'news?next=%2F%5c#%5C' => true,
            // A browser trims a leading or trailing space, after which ".." leaves the folder.
            'https://example.test/Site/.. ' => false,
            ' https://example.test/Site/' => false,
            'news ' => false,
        ];
        $site = 'https://example.test/Site/';
        $generator = $this->createStub(UrlGeneratorInterface::class);
        $generator->method('generate')->willReturn($site);
        Url::use($generator);
        try {
            foreach ($cases as $target => $accepted) {
                $expected = $accepted ? $target : 'home';
                self::assertSame($expected, Url::onSiteTarget($target, 'home'), $target);
                self::assertSame($expected, Redirect::onSiteTarget($target, $site, 'home'), $target);
            }
            self::assertSame('home', Url::onSiteTarget(XOOPS_URL . '/news', 'home'));
        } finally {
            Url::reset();
        }
        self::assertSame(XOOPS_URL . '/news', Url::onSiteTarget(XOOPS_URL . '/news'));
    }

    public function testTargetsAndPagination(): void
    {
        foreach ([Url::class, Redirect::class] as $helper) {
            self::assertFalse($helper::isLocalPath('//outside'));
            self::assertTrue($helper::isLocalPath('news.php'));
            self::assertSame('index.php', $helper::localPath('//outside', 'javascript:foo'));
            self::assertSame('ok', $helper::navigationTarget("https://site/\n", 'ok'));
            self::assertSame('https://example.org/', $helper::navigationTarget('https://example.org/'));
        }
        self::assertSame('ok', Url::onSiteTarget('https://user@example.org', 'ok'));
        self::assertSame('', Url::share('email', 'file:///etc/test'));
        self::assertSame('mailto:?subject=A%20B&body=https%3A%2F%2Fexample.org', Url::share('email', 'https://example.org', 'A B'));
        self::assertSame('a/b', Url::onSiteTarget('a/b'));
        $page = Pagination::fromOffset(45, 10, 37, 3);
        self::assertSame([4, 30, 31, 40, 2, [4, 5]], [$page->currentPage(), $page->offset(), $page->rangeStart(), $page->rangeEnd(), $page->band(), $page->pages()]);
    }

    public function testLocalizedFileReturnsRealPathAndRejectsExternalLink(): void
    {
        $root = sys_get_temp_dir() . '/localized-' . bin2hex(random_bytes(8));
        $base = $root . '/languages';
        mkdir($base . '/english', 0775, true);
        try {
            file_put_contents($base . '/english/messages.txt', 'inside');
            file_put_contents($root . '/outside.txt', 'outside');
            // Both links are needed: without either, the test is skipped.
            if (DIRECTORY_SEPARATOR === '\\') {
                foreach (['mklink /J alias english', 'mklink /J escape ..'] as $command) {
                    $process = function_exists('proc_open')
                        ? @proc_open('cmd.exe /d /c ' . $command, [1 => ['file', 'NUL', 'w'], 2 => ['file', 'NUL', 'w']], $pipes, realpath($base), null, ['bypass_shell' => true])
                        : false;
                    if ($process === false || proc_close($process) !== 0) {
                        self::markTestSkipped('Cannot create a directory junction.');
                    }
                }
            } elseif (!function_exists('symlink') || !@symlink('english', $base . '/alias') || !@symlink('..', $base . '/escape')) {
                self::markTestSkipped('Cannot create a directory symlink.');
            }
            self::assertFileExists($base . '/escape/outside.txt');
            foreach ([Path::resolveLocalizedFile(...), LocalizedFile::resolve(...)] as $resolve) {
                self::assertSame(realpath($base . '/english/messages.txt'), $resolve($base, 'alias', 'messages.txt'));
                self::assertNull($resolve($base, 'escape', 'outside.txt'));
            }
        } finally {
            foreach ([$base . '/alias', $base . '/escape'] as $link) {
                if (is_dir($link)) {
                    DIRECTORY_SEPARATOR === '\\' ? rmdir($link) : unlink($link);
                }
            }
            Filesystem::deleteDirectory($root);
        }
    }

    public function testFilesAndLocalizedFallback(): void
    {
        // Canonical: a linked temporary folder (macOS /var) would fail the link checks.
        $temp = realpath(sys_get_temp_dir());
        self::assertIsString($temp);
        $root = $temp . '/helpers-' . bin2hex(random_bytes(8));
        mkdir($root . '/src/english', 0775, true);
        try {
            self::assertTrue(Filesystem::putAtomic(path: $root . '/src/english/test.json', content: '{}'));
            self::assertSame([], Filesystem::readJson($root . '/src/english/test.json'));
            self::assertSame(2, Filesystem::directorySize($root . '/src'));
            self::assertTrue(Filesystem::isWithin($root . '/src/new/file', $root . '/src'));
            self::assertFalse(Filesystem::isWithin($root . '/src/../src', $root . '/src'));
            foreach ([Path::resolveLocalizedFile(...), LocalizedFile::resolve(...)] as $resolve) {
                self::assertSame(realpath($root . '/src/english/test.json'), $resolve($root . '/src', 'other', 'test.json'));
                self::assertNull($resolve($root . '/src', 'english', '../english/test.json'));
            }
            set_error_handler(static function (int $severity, string $message): never {
                throw new \ErrorException($message, 0, $severity);
            });
            try {
                foreach ([Path::resolveLocalizedFile(...), LocalizedFile::resolve(...)] as $resolve) {
                    self::assertNull($resolve($root . '/src', 'french', 'missing.php'));
                }
                self::assertNull(Filesystem::readJson($root . '/missing.json'));
            } finally {
                restore_error_handler();
            }
            mkdir($root . '/src/english/ignored');
            file_put_contents($root . '/src/english/ignored/child', '');
            $visited = [];
            $written = [];
            self::assertTrue(Filesystem::copyDirectory($root . '/src', $root . '/copy', [
                'links' => 'fail',
                'skip' => static function (string $relative, bool $isDir) use (&$visited): bool {
                    $visited[$relative] = $isDir;
                    return $relative === 'english/ignored';
                },
                'onFile' => static function (string $path) use (&$written): void {
                    $written[] = basename($path);
                },
            ]));
            self::assertSame(['english' => true, 'english/ignored' => true, 'english/test.json' => false], $visited);
            self::assertDirectoryDoesNotExist($root . '/copy/english/ignored');
            self::assertSame(['test.json'], $written);
            self::assertTrue(Filesystem::moveDirectory($root . '/copy', $root . '/moved'));
            self::assertDirectoryDoesNotExist($root . '/copy');
            $this->expectException(\InvalidArgumentException::class);
            Filesystem::moveDirectory($root . '/src', $root . '/bad', ['skip' => static fn() => true]);
        } finally {
            Filesystem::deleteDirectory($root);
        }
    }

    public function testCsvRejectsInvalidFlagsAndCellTypes(): void
    {
        try {
            Data::toCsv([], 4);
            self::fail('Unknown CSV flags must fail.');
        } catch (\InvalidArgumentException $e) {
            self::assertStringContainsString('flag', $e->getMessage());
        }
        $this->expectException(\InvalidArgumentException::class);
        Data::toCsv([[new \stdClass()]]);
    }
}
