<?php

namespace App\Support\Attendance;

use App\Models\WorkLocation;
use App\Models\WorkLocationNetwork;

/**
 * Whether a punch came through one of the person's sites' office networks
 * ({@see OfficeNetworks::check()}), and if so whose and which.
 */
final readonly class NetworkVerdict
{
    public function __construct(
        public bool $onNetwork,
        public ?WorkLocation $location = null,
        public ?WorkLocationNetwork $network = null,
    ) {}
}
