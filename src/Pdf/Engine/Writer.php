<?php

declare(strict_types=1);

namespace Papyrus\Pdf\Engine;

use Papyrus\Budget;


/**
 * Minimal format-level PDF emitter (without layout/font logic).
 *
 * Pattern:
 *   $w = new Writer(version: '1.7');
 *   $catalogId = $w->reserveObject();
 *   $pagesId = $w->reserveObject();
 *   $pageId = $w->reserveObject();
 *   ...
 *   $w->setObject($catalogId, "<< /Type /Catalog /Pages $pagesId 0 R >>");
 *   ...
 *   $w->setRoot($catalogId);
 *   echo $w->toBytes();
 *
 * Resulting PDF structure:
 *   %PDF-1.7
 *   %ÂÅÒÓ          <- high-byte comment (ISO 32000-1 §7.5.2 recommendation:
 *                    helps detect binary mode during transmission)
 *   1 0 obj
 *     <<...>>
 *   endobj
 *   ...
 *   xref
 *     0 N
 *     0000000000 65535 f
 *     0000000018 00000 n
 *     ...
 *   trailer
 *     << /Size N /Root 1 0 R >>
 *   startxref
 *     <offset>
 *   %%EOF
 *
 * Indirect object IDs are issued monotonically starting from 1. Generation number
 * for all new objects = 0 (incremental updates are not supported).
 */
final class Writer
{
    private const LINE_ENDING = "\n";

    /** @var array<int, ?string> objectId -> serialised body (without `N 0 obj` wrapper) */
    private array $objects = [];

    private int $nextId = 1;

    private ?int $rootId = null;

    private ?int $infoId = null;

    /** Cached document file identifier (16-byte hex string). */
    private ?string $cachedFileIdHex = null;

    /**
     * @param  string  $version  PDF version header (e.g. '1.4', '1.7', '2.0').
     * @param  bool  $useXrefStream  Emit cross-reference table as XRef stream
     *                                object (PDF 1.5+) instead of classic
     *                                `xref...trailer` table.
     * @param  bool  $useObjectStreams  Pack non-stream objects into a compressed
     *                                  Object Stream; needs $useXrefStream.
     */
    public function __construct(
        private readonly string $version = '1.7',
        private readonly bool $useXrefStream = false,
        private readonly bool $useObjectStreams = false,
    ) {
    }

    /**
     * Compute deterministic document /ID hex string.
     *
     * MD5-derives 16 bytes from concatenated object bodies, giving a stable per-document
     * fingerprint (same content -> same /ID across toBytes/toStream calls
     * on same Writer state).
     */
    private function fileIdHex(): string
    {
        if ($this->cachedFileIdHex !== null) {
            return $this->cachedFileIdHex;
        }
        // Deterministic hash from content for stable /ID.
        // Fed piece by piece, so that the bodies are not all copied.
        $hash = hash_init('md5');
        foreach ($this->objects as $id => $body) {
            hash_update($hash, $id.':');
            hash_update($hash, $body ?? '');
            hash_update($hash, '|');
        }
        hash_update($hash, 'root:'.($this->rootId ?? 0).':info:'.($this->infoId ?? 0));

        return $this->cachedFileIdHex = hash_final($hash);
    }

    /**
     * Reserve an object ID. Used when cross-references need to be created
     * before the object body (e.g. Catalog references Pages, which has
     * not been written yet).
     */
    public function reserveObject(): int
    {
        $id = $this->nextId++;
        $this->objects[$id] = null;

        return $id;
    }

    /**
     * Write the body of an already-reserved object.
     */
    public function setObject(int $id, string $body): void
    {
        if (! array_key_exists($id, $this->objects)) {
            throw new \LogicException("Object id $id was not reserved before setObject().");
        }
        $this->objects[$id] = $body;
    }

    /**
     * Append shortcut: reserves and fills in one call.
     */
    public function addObject(string $body): int
    {
        $id = $this->reserveObject();
        $this->setObject($id, $body);

        return $id;
    }

    public function setRoot(int $catalogId): void
    {
        $this->rootId = $catalogId;
    }

    /**
     * Sets /Info dictionary reference (PDF metadata). Trailer adds
     * `/Info N 0 R` when set.
     */
    public function setInfo(int $infoId): void
    {
        $this->infoId = $infoId;
    }

    /**
     * Serialise the entire PDF to a string. Throws if any objects are unfilled.
     *
     * Internally calls {@see toStream()} via php://memory.
     */
    public function toBytes(): string
    {
        $mem = fopen('php://memory', 'r+b');
        if ($mem === false) {
            throw new \RuntimeException('Failed to open php://memory stream');
        }
        // The stream in memory grows by copying itself.
        $size = 0;
        foreach ($this->objects as $body) {
            $size += strlen($body ?? '');
        }
        Budget::need(2 * $size);
        try {
            $written = $this->toStream($mem);
            // The result is a second copy of the whole file.
            Budget::need($written);
            rewind($mem);
            $bytes = stream_get_contents($mem);
            if ($bytes === false) {
                throw new \RuntimeException('Failed to read memory stream');
            }

            return $bytes;
        } finally {
            fclose($mem);
        }
    }

    /**
     * Streaming output. Writes PDF incrementally to $stream resource,
     * avoiding accumulating final document in string memory.
     *
     * Use case: writing large PDFs to file/HTTP response without full-document
     * memory overhead.
     *
     * @param  resource  $stream  any writable stream resource
     * @return int  total bytes written
     */
    public function toStream($stream): int
    {
        if (! is_resource($stream) || get_resource_type($stream) !== 'stream') {
            throw new \InvalidArgumentException('toStream requires a stream resource');
        }
        if ($this->rootId === null) {
            throw new \LogicException('Catalog root not set; call setRoot() before toStream().');
        }
        foreach ($this->objects as $id => $body) {
            if ($body === null) {
                throw new \LogicException("Object $id was reserved but never filled.");
            }
        }

        // Object Streams (PDF 1.5+): pack uncompressed dict objects
        // into single FlateDecode stream. Requires XRef stream (type-2 entries).
        $useObjStm = $this->useObjectStreams && $this->useXrefStream;

        $written = 0;
        $written += self::writeAll($stream, '%PDF-' . $this->version . self::LINE_ENDING);
        $written += self::writeAll($stream, "%\xE2\xE3\xCF\xD3" . self::LINE_ENDING);

        $offsets = [];
        $compressedEntries = []; // id -> [objStreamId, indexInStream] for type-2 xref

        if ($useObjStm) {
            [$packed, $direct, $objStreamId, $objStreamBody] = $this->buildObjectStream();

            // Emit direct objects normally.
            foreach ($direct as $id => $body) {
                $offsets[$id] = $written;
                $written += self::writeAll($stream, $id . ' 0 obj' . self::LINE_ENDING);
                // Apart, so that a large body is not copied.
                $written += self::writeAll($stream, $body);
                $written += self::writeAll($stream, self::LINE_ENDING);
                $written += self::writeAll($stream, 'endobj' . self::LINE_ENDING);
            }

            // Emit object stream itself as a direct stream object.
            if ($objStreamBody !== null) {
                $offsets[$objStreamId] = $written;
                $written += self::writeAll($stream, $objStreamId . ' 0 obj' . self::LINE_ENDING);
                $written += self::writeAll($stream, $objStreamBody . self::LINE_ENDING);
                $written += self::writeAll($stream, 'endobj' . self::LINE_ENDING);
            }

            // Track compressed entries for xref.
            foreach ($packed as $index => $packedId) {
                $compressedEntries[$packedId] = [$objStreamId, $index];
            }
        } else {
            // Standard path: emit objects incrementally; record offsets for xref.
            foreach ($this->objects as $id => $body) {
                Budget::check();
                $offsets[$id] = $written;
                $written += self::writeAll($stream, $id . ' 0 obj' . self::LINE_ENDING);
                // Apart, so that a large body is not copied.
                $written += self::writeAll($stream, $body);
                $written += self::writeAll($stream, self::LINE_ENDING);
                $written += self::writeAll($stream, 'endobj' . self::LINE_ENDING);
            }
        }

        if ($this->useXrefStream) {
            return $written + $this->writeXrefStream($stream, $written, $offsets, $compressedEntries);
        }

        // xref table.
        $xrefOffset = $written;
        $count = $this->nextId;
        $written += self::writeAll($stream, 'xref' . self::LINE_ENDING);
        $written += self::writeAll($stream, '0 ' . $count . self::LINE_ENDING);
        $written += self::writeAll($stream, '0000000000 65535 f ' . self::LINE_ENDING);
        for ($id = 1; $id < $count; $id++) {
            $written += self::writeAll($stream, sprintf("%010d 00000 n \n", $offsets[$id]));
        }

        // Trailer.
        $written += self::writeAll($stream, 'trailer' . self::LINE_ENDING);
        $infoPart = $this->infoId !== null ? ' /Info ' . $this->infoId . ' 0 R' : '';
        // Always emit /ID, derived from the content.
        $idPart = ' /ID [<'.$this->fileIdHex().'> <'.$this->fileIdHex().'>]';
        $written += self::writeAll($stream, '<< /Size ' . $count . ' /Root ' . $this->rootId . ' 0 R' . $infoPart . $idPart . ' >>' . self::LINE_ENDING);
        $written += self::writeAll($stream, 'startxref' . self::LINE_ENDING);
        $written += self::writeAll($stream, $xrefOffset . self::LINE_ENDING);
        $written += self::writeAll($stream, '%%EOF' . self::LINE_ENDING);

        return $written;
    }

    /**
     * Partition objects into "packable" (can go into an Object Stream)
     * and "direct" (streams).
     *
     * Spec §7.5.7: object stream may contain only uncompressed direct
     * objects without stream payload, generation 0.
     *
     * Heuristic for detecting stream object: look for `\nstream\n` substring
     * in body (reliable signal — all stream objects contain this marker).
     *
     * @return array{0: list<int>, 1: array<int, string>, 2: int, 3: ?string}
     *   [list of packed object IDs (in order), direct objects (id->body),
     *    objStreamId, compressed object stream body or null if nothing to pack]
     */
    private function buildObjectStream(): array
    {
        $packable = [];
        $direct = [];

        foreach ($this->objects as $id => $body) {
            if ($body === null) {
                continue;
            }
            if (str_contains($body, "\nstream\n")
                || str_starts_with($body, "stream\n")
            ) {
                $direct[$id] = $body;
            } else {
                $packable[$id] = $body;
            }
        }

        // If packable too few, overhead > savings; fall back to all-direct.
        if (count($packable) < 3) {
            return [[], $this->objects, $this->nextId, null];
        }

        // Allocate object stream ID (consumes nextId slot).
        $objStreamId = $this->nextId;
        $this->nextId++;

        // Build object stream content: header (id offset pairs) + bodies.
        $header = '';
        $bodies = '';
        $bodyOffset = 0;
        $packedIds = [];
        foreach ($packable as $id => $body) {
            $packedIds[] = $id;
            $header .= $id.' '.$bodyOffset.' ';
            $bodies .= $body.self::LINE_ENDING;
            $bodyOffset += strlen($body) + strlen(self::LINE_ENDING);
        }
        $header = rtrim($header);
        $first = strlen($header) + strlen(self::LINE_ENDING);
        $content = $header.self::LINE_ENDING.$bodies;

        $compressed = gzcompress($content, 9);
        if ($compressed === false) {
            throw new \RuntimeException('Failed to compress object stream');
        }

        $n = count($packable);
        $dict = '<< /Type /ObjStm /N '.$n.' /First '.$first
            .' /Length '.strlen($compressed).' /Filter /FlateDecode >>';
        $objStreamBody = $dict.self::LINE_ENDING.'stream'.self::LINE_ENDING
            .$compressed.self::LINE_ENDING.'endstream';

        return [$packedIds, $direct, $objStreamId, $objStreamBody];
    }

    /**
     * Emit cross-reference table as XRef stream object (PDF 1.5+).
     *
     * Replaces classic `xref...trailer` keywords with binary-packed FlateDecode
     * stream object. Entries packed as type(1) + offset(4) + gen(2) bytes.
     * The xref stream object receives its own id = current nextId, is registered
     * in /Size, and its own entry is included in the table.
     *
     * Supports type-2 entries for objects packed into an Object Stream.
     * Type 2 entry: type(1)=2 + objStmId(4 bytes) + indexInStream(2 bytes).
     *
     * @param  resource  $stream
     * @param  array<int, int>  $offsets
     * @param  array<int, array{0: int, 1: int}>  $compressedEntries  id -> [objStreamId, index]
     */
    private function writeXrefStream($stream, int $startWritten, array $offsets, array $compressedEntries = []): int
    {
        $xrefObjId = $this->nextId;
        $xrefOffset = $startWritten;
        // Include xref stream object's own offset (it will be at $startWritten).
        $offsets[$xrefObjId] = $xrefOffset;
        $sizeCount = $xrefObjId + 1; // entries 0..xrefObjId inclusive

        // W = [1 4 2]: type(1 byte) + offset/objStmId(4 bytes) + gen/index(2 bytes).
        $entries = '';
        // Entry 0: free, offset 0, gen 65535.
        $entries .= chr(0).pack('N', 0).pack('n', 65535);
        for ($id = 1; $id < $sizeCount; $id++) {
            if (isset($compressedEntries[$id])) {
                // Type 2: compressed — refers to ObjStm + index.
                [$objStmId, $index] = $compressedEntries[$id];
                $entries .= chr(2).pack('N', $objStmId).pack('n', $index);
            } else {
                $off = $offsets[$id] ?? 0;
                $entries .= chr(1).pack('N', $off).pack('n', 0);
            }
        }

        // FlateDecode compress.
        $compressed = gzcompress($entries, 9);
        if ($compressed === false) {
            throw new \RuntimeException('Failed to compress xref stream');
        }
        $streamLen = strlen($compressed);

        // Build dictionary.
        $dict = '<< /Type /XRef';
        $dict .= ' /Size '.$sizeCount;
        $dict .= ' /Root '.$this->rootId.' 0 R';
        if ($this->infoId !== null) {
            $dict .= ' /Info '.$this->infoId.' 0 R';
        }
        // Always emit /ID (PDF 1.5 XRef stream).
        $dict .= ' /ID [<'.$this->fileIdHex().'> <'.$this->fileIdHex().'>]';
        $dict .= ' /W [1 4 2]';
        $dict .= ' /Filter /FlateDecode';
        $dict .= ' /Length '.$streamLen;
        $dict .= ' >>';

        $written = 0;
        $written += self::writeAll($stream, $xrefObjId.' 0 obj'.self::LINE_ENDING);
        $written += self::writeAll($stream, $dict.self::LINE_ENDING);
        $written += self::writeAll($stream, 'stream'.self::LINE_ENDING);
        $written += self::writeAll($stream, $compressed.self::LINE_ENDING);
        $written += self::writeAll($stream, 'endstream'.self::LINE_ENDING);
        $written += self::writeAll($stream, 'endobj'.self::LINE_ENDING);
        $written += self::writeAll($stream, 'startxref'.self::LINE_ENDING);
        $written += self::writeAll($stream, $xrefOffset.self::LINE_ENDING);
        $written += self::writeAll($stream, '%%EOF'.self::LINE_ENDING);

        return $written;
    }

    /** @param resource $stream */
    private static function writeAll($stream, string $data): int
    {
        $total = strlen($data);
        $written = 0;
        while ($written < $total) {
            $w = fwrite($stream, substr($data, $written));
            if ($w === false || $w === 0) {
                throw new \RuntimeException('Stream write failed at offset ' . $written);
            }
            $written += $w;
        }

        return $total;
    }
}
