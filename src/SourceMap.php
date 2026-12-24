<?php
declare(strict_types=1);
namespace TosunDebug\ContractGuard;

/** Maps inclusive parser codepoint ranges onto half-open original UTF-8 bytes. */
final class SourceMap
{
    public readonly string $normalized;
    public readonly string $projection;
    private array $boundaries = [];

    public function __construct(public readonly string $original)
    {
        if (!mb_check_encoding($original, 'UTF-8')) throw new InputError('source_not_utf8');
        if (preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/', $original)) throw new Unknown('unsupported_source_control');
        $normalized = ''; $projection = ''; $length = strlen($original);
        for ($i = 0; $i < $length;) {
            $this->boundaries[] = $i; $byte = ord($original[$i]);
            $width = $byte < 128 ? 1 : ($byte < 224 ? 2 : ($byte < 240 ? 3 : 4));
            $char = substr($original, $i, $width);
            if ($char === "\r") {
                if (($original[$i + 1] ?? null) === "\n") $width++;
                $char = "\n";
            }
            $normalized .= $char; $projection .= strlen($char) === 1 ? $char : 'X'; $i += $width;
        }
        $this->boundaries[] = $length;
        $this->normalized = $normalized; $this->projection = $projection;
        if ($normalized !== str_replace(["\r\n","\r"], "\n", $original) || strlen($projection) !== count($this->boundaries) - 1) throw new Unknown('source_mapping_unproven');
    }

    public function length(): int { return count($this->boundaries) - 1; }

    public static function project(string $text): string
    {
        return preg_replace('/[^\x00-\x7f]/u', 'X', $text) ?? throw new Unknown('source_mapping_unproven');
    }

    public function location(int $byte): array
    {
        $prefix = str_replace(["\r\n","\r"], "\n", substr($this->original, 0, $byte));
        $last = strrpos($prefix, "\n"); $line = $last === false ? $prefix : substr($prefix, $last + 1);
        return ['line'=>substr_count($prefix, "\n") + 1,'column'=>mb_strlen($line, 'UTF-8') + 1,'byte_offset'=>$byte];
    }

    public function span(?object $position): array
    {
        if ($position === null) throw new Unknown('source_mapping_unproven');
        $a = $position->startOffset; $b = $position->endOffset;
        if (!is_int($a) || !is_int($b) || $a < 0 || $b < $a || !array_key_exists($b + 1, $this->boundaries)) throw new Unknown('source_mapping_unproven');
        $byteStart = $this->boundaries[$a]; $byteEnd = $this->boundaries[$b + 1];
        $raw = substr($this->original, $byteStart, $byteEnd - $byteStart);
        $normalized = mb_substr($this->normalized, $a, $b - $a + 1, 'UTF-8');
        if (str_replace(["\r\n","\r"], "\n", $raw) !== $normalized) throw new Unknown('source_mapping_unproven');
        return ['start'=>$a,'end'=>$b,'byteStart'=>$byteStart,'byteEnd'=>$byteEnd,
            'text'=>$raw,'normalized'=>$normalized,'location'=>$this->location($byteStart)];
    }
}
