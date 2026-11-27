<?php

declare(strict_types=1);

namespace App\Support\Platform;

final readonly class CheckResult
{
    public function __construct(
        public string $group,
        public string $name,
        public CheckStatus $status,
        public string $details,
    ) {}

    public static function ok(string $group, string $name, string $details): self
    {
        return new self($group, $name, CheckStatus::Ok, $details);
    }

    public static function warn(string $group, string $name, string $details): self
    {
        return new self($group, $name, CheckStatus::Warn, $details);
    }

    public static function fail(string $group, string $name, string $details): self
    {
        return new self($group, $name, CheckStatus::Fail, $details);
    }

    public static function manual(string $group, string $name, string $details): self
    {
        return new self($group, $name, CheckStatus::Manual, $details);
    }
}
