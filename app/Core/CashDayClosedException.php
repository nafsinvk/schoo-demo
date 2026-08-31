<?php

namespace App\Core;

use RuntimeException;

/**
 * Thrown when a cash payment is attempted against a day whose cash has already been
 * counted and closed.
 *
 * It carries its own type so callers can tell this apart from a genuine failure: the
 * write did not go wrong, it was refused, and the admin needs a specific explanation
 * rather than "a critical error occurred".
 */
class CashDayClosedException extends RuntimeException
{
    private string $businessDate;

    public function __construct(string $businessDate, string $message = '')
    {
        $this->businessDate = $businessDate;

        parent::__construct($message !== '' ? $message : sprintf(
            'The cash drawer for %s has been closed. No further cash payments can be '
            . 'recorded for this day. Use another payment method, or ask a super-admin '
            . 'to reopen the day.',
            date('j M Y', strtotime($businessDate))
        ));
    }

    public function businessDate(): string
    {
        return $this->businessDate;
    }
}
