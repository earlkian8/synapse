<?php

namespace App\Support\Payroll;

use RuntimeException;

/**
 * A payroll step refused, with a message that says why and what to do (ADR
 * 0118). Shown to the person as a warning toast.
 */
class PayrollException extends RuntimeException {}
