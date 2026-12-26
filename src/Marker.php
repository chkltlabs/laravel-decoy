<?php

declare(strict_types=1);

namespace Chkltlabs\Decoy;

final readonly class Marker
{
    public string $version;

    public function __construct(public string $name, #[\SensitiveParameter] private string $value, public int $expiresAt)
    {
        $this->version = substr(hash('sha256', $value), 0, 12);
    }

    public function value(): string
    {
        return $this->value;
    }

    public function __debugInfo(): array
    {
        return ['name' => $this->name, 'version' => $this->version];
    }

    public function __serialize(): array
    {
        throw new \LogicException('Keep markers in memory only.');
    }
}
