<?php

declare(strict_types=1);

namespace Papyrus\Import;

use Papyrus\Diagnostics\Warnings;
use Papyrus\PapyrusException;
use Papyrus\Pdf\Engine\Writer;

/**
 * One imported file while a document is made. What several pages share is copied once.
 *
 * @internal
 */
final class Source
{
    public readonly PdfReader $reader;

    public readonly ResourceUse $use;

    /** @var array<int, PageForm> */
    private array $forms = [];

    /** @var \WeakMap<Writer, Copier> */
    private \WeakMap $copiers;

    public function __construct(public readonly string $name, string $data, Meter $meter, public readonly Warnings $warnings)
    {
        $this->copiers = new \WeakMap();
        $this->use = new ResourceUse($this);
        $this->reader = $this->guard(static fn (): PdfReader => new PdfReader($data, $meter));
    }

    /** @param int $number from 1 */
    public function form(int $number): PageForm
    {
        return $this->forms[$number] ??= $this->guard(fn (): PageForm => new PageForm($this, $this->reader->page($number)));
    }

    public function copier(Writer $writer): Copier
    {
        return $this->copiers[$writer] ??= new Copier($this, $writer);
    }

    /**
     * Runs work on the file. Whatever goes wrong becomes a PapyrusException that names it.
     *
     * @template T
     *
     * @param  \Closure(): T  $work
     * @return T
     */
    public function guard(\Closure $work): mixed
    {
        set_error_handler(static fn (int $level, string $message): never => throw new \ErrorException($message), E_WARNING | E_NOTICE);
        try {
            return $work();
        } catch (PapyrusException $error) {
            throw str_starts_with($error->getMessage(), $this->name.': ')
                ? $error
                : new PapyrusException($this->name.': '.$error->getMessage(), 0, $error);
        } catch (\Exception|\Error $error) {
            // The message of an unforeseen error may hold paths of this machine.
            throw new PapyrusException($this->name.': The imported PDF cannot be read.', 0, $error);
        } finally {
            restore_error_handler();
        }
    }
}
