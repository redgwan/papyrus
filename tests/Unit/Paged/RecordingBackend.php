<?php

declare(strict_types=1);

namespace Papyrus\Tests\Unit\Paged;

use Papyrus\Paint\DrawText;
use Papyrus\Paint\FillRect;
use Papyrus\Paint\Page;
use Papyrus\Pdf\Metadata;
use Papyrus\Pdf\PdfBackend;

final class RecordingBackend implements PdfBackend
{
    /** @var list<Page> */
    public array $pages = [];

    /** @var list<array{int, string}> */
    public array $numbers = [];

    public function addPage(Page $page): void
    {
        $this->pages[] = $page;
    }

    public function numberPage(int $number, string $style, bool $chosen = false): void
    {
        $this->numbers[] = [$number, $style];
    }

    public function finish(Metadata $metadata): string
    {
        return '';
    }

    /** @return array<string, array{float, float}> text => [x, baseline], for one page counting from 1 */
    public function texts(int $page): array
    {
        $texts = [];
        foreach ($this->pages[$page - 1]->commands as $command) {
            if ($command instanceof DrawText) {
                $texts[$command->text] = [round($command->x, 2), round($command->y, 2)];
            }
        }

        return $texts;
    }

    /** @return list<array{float, float, float, float}> */
    public function rects(int $page): array
    {
        $rects = [];
        foreach ($this->pages[$page - 1]->commands as $command) {
            if ($command instanceof FillRect) {
                $rects[] = [round($command->x, 2), round($command->y, 2), round($command->width, 2), round($command->height, 2)];
            }
        }

        return $rects;
    }
}
