<?php
declare(strict_types=1);
namespace TosunDebug\ContractGuard;

final class Inventory
{
    public const MAX_BYTES = 8388608;
    public const MAX_ROUTES = 10000;
    private array $named = [];
    public readonly array $duplicateNames;

    private function __construct(
        public readonly array $routes,
        public readonly bool $complete,
        public readonly array $metadata,
        public readonly string $sha256,
    ) {
        foreach ($routes as $route) {
            if ($route['name'] !== null) $this->named[$route['name']][] = $route;
        }
        $duplicates = [];
        foreach ($this->named as $name => $rows) if (count($rows) > 1) $duplicates[] = (string) $name;
        sort($duplicates, SORT_STRING); $this->duplicateNames = $duplicates;
    }

    private static function keys(\stdClass $value, array $required, array $optional = []): void
    {
        $keys = array_keys(get_object_vars($value));
        foreach ($required as $key) if (!property_exists($value, $key)) throw new InputError('invalid_inventory_schema');
        foreach ($keys as $key) if (!in_array($key, [...$required, ...$optional], true)) throw new InputError('invalid_inventory_schema');
    }

    public static function validName(mixed $value): bool
    {
        return is_string($value) && preg_match('/\A[A-Za-z0-9_.:-]{1,128}\z/D', $value) === 1;
    }

    public static function fromJson(string $json): self
    {
        if (strlen($json) > self::MAX_BYTES) throw new InputError('inventory_size_limit');
        $data = StrictJson::decode($json);
        if (!$data instanceof \stdClass) throw new InputError('invalid_inventory_schema');
        self::keys($data, ['schema_version','complete','metadata','routes']);
        if ($data->schema_version !== 1 || !is_bool($data->complete) || !$data->metadata instanceof \stdClass || !is_array($data->routes)) throw new InputError('invalid_inventory_schema');
        self::keys($data->metadata, ['framework_version','generated_by','captured_at']);
        $meta = $data->metadata;
        if (!is_string($meta->framework_version) || !preg_match('/\A(?:12|13)\.\d{1,4}\.\d{1,4}\z/D', $meta->framework_version)) throw new InputError('unsupported_inventory_framework');
        if (!in_array($meta->generated_by, ['laravel_route_collection','supplied_json'], true)) throw new InputError('invalid_inventory_metadata');
        if (!is_string($meta->captured_at) || !preg_match('/\A\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z\z/D', $meta->captured_at)) throw new InputError('invalid_inventory_metadata');
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:s\Z', $meta->captured_at, new \DateTimeZone('UTC'));
        if ($date === false || $date->format('Y-m-d\TH:i:s\Z') !== $meta->captured_at) throw new InputError('invalid_inventory_metadata');
        if (count($data->routes) > self::MAX_ROUTES) throw new InputError('inventory_route_limit');
        $routes = [];
        foreach ($data->routes as $row) {
            if (!$row instanceof \stdClass) throw new InputError('invalid_inventory_route');
            self::keys($row, ['name','methods','uri'], ['domain']);
            if ($row->name !== null && !self::validName($row->name)) throw new InputError('invalid_inventory_route');
            if (!is_array($row->methods) || count($row->methods) === 0 || count($row->methods) > 32) throw new InputError('invalid_inventory_method');
            $methods = [];
            foreach ($row->methods as $method) {
                if (!is_string($method) || !preg_match("/\A[A-Z][A-Z0-9!#$%&'*+.^_|~-]{0,31}\z/D", $method)) throw new InputError('invalid_inventory_method');
                if (in_array($method, $methods, true)) throw new InputError('duplicate_inventory_method');
                $methods[] = $method;
            }
            sort($methods, SORT_STRING);
            foreach (['uri','domain'] as $field) {
                $value = $row->$field ?? null;
                if ($field === 'domain' && $value === null) continue;
                if (!is_string($value) || strlen($value) > 2048 || preg_match('/[\x00-\x1f\x7f]/', $value)) throw new InputError('invalid_inventory_route');
            }
            $routes[] = ['name'=>$row->name,'methods'=>$methods,'uri'=>$row->uri,'domain'=>$row->domain ?? null];
        }
        return new self($routes, $data->complete, get_object_vars($meta), hash('sha256', $json));
    }

    public function matches(string $name): array { return $this->named[$name] ?? []; }

    public function provenance(): array
    {
        return ['sha256'=>$this->sha256,'complete'=>$this->complete,'route_count'=>count($this->routes),
            'framework_version'=>$this->metadata['framework_version'],'generated_by'=>$this->metadata['generated_by'],
            'captured_at'=>$this->metadata['captured_at'],'completeness'=>'caller_assertion_not_independently_verified'];
    }
}
