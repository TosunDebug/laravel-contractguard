<?php
declare(strict_types=1);
namespace TosunDebug\ContractGuard;

/** JSON syntax is decoded by PHP; the second pass rejects duplicate object keys. */
final class StrictJson
{
    private int $offset = 0;
    private function __construct(private readonly string $text) {}

    public static function decode(string $text): mixed
    {
        try { $value = json_decode($text, false, 64, JSON_THROW_ON_ERROR); }
        catch (\JsonException) { throw new InputError('invalid_inventory_json'); }
        (new self($text))->value();
        return $value;
    }

    private function whitespace(): void
    {
        while (isset($this->text[$this->offset]) && str_contains(" \t\r\n", $this->text[$this->offset])) $this->offset++;
    }

    private function quoted(): string
    {
        $start = $this->offset++;
        while (isset($this->text[$this->offset])) {
            $char = $this->text[$this->offset++];
            if ($char === '\\') { $this->offset++; continue; }
            if ($char === '"') break;
        }
        return json_decode(substr($this->text, $start, $this->offset - $start), true, 64, JSON_THROW_ON_ERROR);
    }

    private function value(): void
    {
        $this->whitespace();
        $char = $this->text[$this->offset];
        if ($char === '"') { $this->quoted(); return; }
        if ($char === '{') {
            $this->offset++; $seen = []; $this->whitespace();
            if ($this->text[$this->offset] === '}') { $this->offset++; return; }
            while (true) {
                $this->whitespace(); $key = 'key:'.$this->quoted();
                if (isset($seen[$key])) throw new InputError('duplicate_json_key');
                $seen[$key] = true; $this->whitespace(); $this->offset++;
                $this->value(); $this->whitespace();
                if ($this->text[$this->offset++] === '}') return;
            }
        }
        if ($char === '[') {
            $this->offset++; $this->whitespace();
            if ($this->text[$this->offset] === ']') { $this->offset++; return; }
            while (true) {
                $this->value(); $this->whitespace();
                if ($this->text[$this->offset++] === ']') return;
            }
        }
        while (isset($this->text[$this->offset]) && !str_contains(",]} \t\r\n", $this->text[$this->offset])) $this->offset++;
    }
}
