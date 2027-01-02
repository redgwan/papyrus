<?php

declare(strict_types=1);

namespace Papyrus\Tests\Unit\Tools;

use PHPUnit\Framework\TestCase;

final class ReviewSourceTest extends TestCase
{
    private string $folder;

    protected function setUp(): void
    {
        $this->folder = sys_get_temp_dir().'/papyrus-review-'.bin2hex(random_bytes(4));
        mkdir($this->folder.'/src', 0777, true);
        $this->write('src/A.php', "<?php\n\nreturn 'a';\n");
        $this->write('src/B.php', "<?php\n\nreturn '".str_repeat('b', 500)."';\n");
        $this->write('src/font.ttf', 'binary');
        $this->git('init -q');
        $this->git('add .');
        $this->git('-c user.name=Test -c user.email=test@example.org -c commit.gpgsign=false commit -q -m One');
    }

    protected function tearDown(): void
    {
        exec('rm -rf '.escapeshellarg($this->folder));
    }

    public function testFilesCarryTheirPathAndLineNumbers(): void
    {
        [$text, $included, $left] = $this->collect(['src/A.php', 'src/*'], 100_000);

        self::assertSame(['src/A.php', 'src/B.php'], $included);
        self::assertSame([], $left);
        self::assertStringContainsString("## src/A.php\n\n````text\n   1  <?php\n   2  \n   3  return 'a';\n", $text);
        self::assertStringNotContainsString('binary', $text);
    }

    public function testOnlyCommittedTextIsIncluded(): void
    {
        $this->write('src/A.php', '<?php // changed locally');
        $this->write('src/Secret.php', '<?php // a password');

        [$text, $included] = $this->collect(['src/*'], 100_000);

        self::assertSame(['src/A.php', 'src/B.php'], $included);
        self::assertStringNotContainsString('locally', $text);
        self::assertStringNotContainsString('password', $text);
    }

    public function testFilesOverTheLimitAreNamed(): void
    {
        [, $included, $left] = $this->collect(['src/B.php', 'src/A.php'], 300);

        self::assertSame(['src/A.php'], $included);
        self::assertSame(['src/B.php'], $left);
    }

    public function testAPatternWithoutFilesIsAnError(): void
    {
        $this->expectExceptionMessage('No committed file matches "src/Gone.php".');

        $this->collect(['src/Gone.php'], 1000);
    }

    /**
     * @param  list<string>  $wanted
     * @return array{string, list<string>, list<string>}
     */
    private function collect(array $wanted, int $maxBytes): array
    {
        /** @var \Closure(string, string, list<string>, int): array{string, list<string>, list<string>} $collect */
        $collect = require dirname(__DIR__, 3).'/tools/review-source.php';

        return $collect($this->folder, 'HEAD', $wanted, $maxBytes);
    }

    private function write(string $path, string $text): void
    {
        file_put_contents("$this->folder/$path", $text);
    }

    private function git(string $command): void
    {
        exec('git -C '.escapeshellarg($this->folder)." $command 2>&1", $output, $status);
        if ($status !== 0) {
            self::markTestSkipped('This test needs git: '.implode(' ', $output));
        }
    }
}
