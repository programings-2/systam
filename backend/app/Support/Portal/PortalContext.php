<?php

namespace App\Support\Portal;

use App\Models\Patient;
use App\Models\PatientPortalAccount;
use App\Models\Tenant;
use App\Models\User;

final class PortalContext
{
    public function __construct(
        public readonly PatientPortalAccount $account,
        public readonly Patient $patient,
        public readonly Tenant $tenant,
        public readonly User $user,
    ) {
    }

    public static function current(): ?self
    {
        return app()->bound(self::class) ? app(self::class) : null;
    }

    public function tenantId(): string
    {
        return $this->tenant->id;
    }
}
