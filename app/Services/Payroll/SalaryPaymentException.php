<?php

namespace App\Services\Payroll;

/** A payslip status change was refused (e.g. already paid). The message is shown to HR as-is. */
class SalaryPaymentException extends \RuntimeException
{
}
