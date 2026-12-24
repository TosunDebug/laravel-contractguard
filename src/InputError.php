<?php
declare(strict_types=1);
namespace TosunDebug\ContractGuard;
final class InputError extends \RuntimeException
{
    public function __construct(public readonly string $diagnosticCode) { parent::__construct($diagnosticCode); }
}
