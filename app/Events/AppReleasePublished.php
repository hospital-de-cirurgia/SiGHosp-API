<?php

namespace App\Events;

use App\Models\User;
use Illuminate\Foundation\Events\Dispatchable;

class AppReleasePublished
{
    use Dispatchable;

    public function __construct(
        public readonly User $actor,
        public readonly string $platform,
        public readonly string $version,
        public readonly int $versionCode,
        public readonly bool $notify,
    ) {}
}
