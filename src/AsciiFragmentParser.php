<?php
declare(strict_types=1);
namespace TosunDebug\ContractGuard;

use Stillat\BladeParser\Nodes\NodeIndexer;
use Stillat\BladeParser\Parser\HtmlFragments\FragmentsDocumentParser;

/** @internal Identical parser state on the validated single-byte projection. */
final class AsciiFragmentParser extends FragmentsDocumentParser
{
    public static function fromProjection(string $projection, array $validatedRanges): array
    {
        $skip = []; $last = -1; $length = strlen($projection);
        foreach ($validatedRanges as $range) {
            if (!is_array($range) || count($range) !== 2 || !isset($range[0], $range[1]) ||
                !is_int($range[0]) || !is_int($range[1]) || $range[0] <= $last ||
                $range[1] < $range[0] || $range[1] >= $length) throw new Unknown('source_mapping_unproven');
            $skip[$range[0]] = $range[1]; $last = $range[1];
        }
        $parser = new self();
        $parser->setIgnoreRanges($skip);
        $fragments = $parser->parse($projection);
        NodeIndexer::indexNodes($fragments);
        return $fragments;
    }

    public function parse(string $value): array
    {
        if (preg_match('/[^\x00-\x7f]/', $value) !== 0) throw new Unknown('source_mapping_unproven');
        return parent::parse($value);
    }

    protected function checkCurrentOffsets(int $offset): void
    {
        // No UTF-8 prefix summation is needed: each projection character is one byte.
        $length = strlen($this->sourceContent);
        $this->position = $offset;
        $this->current = $offset >= 0 && $offset < $length ? $this->sourceContent[$offset] : null;
        $next = $offset + 1; $previous = $offset - 1;
        $this->next = $next >= 0 && $next < $length ? $this->sourceContent[$next] : null;
        $this->prev = $previous >= 0 && $previous < $length ? $this->sourceContent[$previous] : null;
    }
}
