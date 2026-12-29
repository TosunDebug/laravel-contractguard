<?php
declare(strict_types=1);
namespace TosunDebug\ContractGuard;
use PhpParser\ParserFactory;
use PhpParser\Node;

final class PhpExpressions
{
    private \PhpParser\Parser $parser;
    public function __construct() { $this->parser = (new ParserFactory())->createForNewestSupportedVersion(); }

    private function expression(string $source): Node\Expr
    {
        if (strlen($source) > 8192) throw new Unknown('expression_size_limit');
        try { $ast = $this->parser->parse('<?php '.$source.';'); }
        catch (\PhpParser\Error) { throw new Unknown('invalid_php_expression'); }
        if (!is_array($ast) || count($ast) !== 1 || !$ast[0] instanceof Node\Stmt\Expression) throw new Unknown('unsupported_php_expression');
        return $ast[0]->expr;
    }

    public function routeName(string $inner): string
    {
        $expr = $this->expression($inner);
        if (!$expr instanceof Node\Expr\FuncCall || !$expr->name instanceof Node\Name || $expr->name instanceof Node\Name\Relative || $expr->name->toString() !== 'route') throw new Unknown('unsupported_route_expression');
        if (count($expr->args) < 1 || count($expr->args) > 3) throw new Unknown('unsupported_route_arguments');
        // Bind only the documented helper signature. Never run parameter expressions.
        $signature = ['name', 'parameters', 'absolute'];
        $bound = [];
        $named = false;
        foreach ($expr->args as $index => $arg) {
            if (!$arg instanceof Node\Arg || $arg->unpack || $arg->byRef) throw new Unknown('unsupported_route_arguments');
            if ($arg->name !== null) {
                $named = true;
                $key = $arg->name->toString();
            } else {
                if ($named) throw new Unknown('unsupported_route_arguments');
                $key = $signature[$index];
            }
            if (!in_array($key, $signature, true) || isset($bound[$key])) throw new Unknown('unsupported_route_arguments');
            $bound[$key] = $arg->value;
        }
        if (!isset($bound['name'])) throw new Unknown('unsupported_route_arguments');
        if (!$bound['name'] instanceof Node\Scalar\String_) throw new Unknown('dynamic_route_name');
        $name = $bound['name']->value;
        if (!Inventory::validName($name)) throw new Unknown('unsupported_route_name');
        return $name;
    }

    public function spoofedMethod(string $directive): string
    {
        if (!preg_match('/\A@method[ \t\n]*(\(.*\))\z/sD', $directive, $m)) throw new Unknown('unsupported_method_directive');
        $expr = $this->expression($m[1]);
        if (!$expr instanceof Node\Scalar\String_) throw new Unknown('dynamic_method_directive');
        $method = strtoupper($expr->value);
        if (!in_array($method, ['PUT','PATCH','DELETE'], true)) throw new Unknown('unsupported_spoofed_method');
        return $method;
    }
}
