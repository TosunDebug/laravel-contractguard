<?php
declare(strict_types=1);
namespace TosunDebug\ContractGuard;
final class Unknown extends \RuntimeException
{
    public function __construct(public readonly string $reasonCode) { parent::__construct($reasonCode); }
}
