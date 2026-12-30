<?php

declare(strict_types=1);

namespace CGrate\Php\Enums;

/**
 * What is known about the money of a payment or cash deposit.
 */
enum PaymentOutcome: string
{
    /** The money was moved. */
    case PAID = 'paid';

    /** The request never left this machine, so no money was moved. */
    case NOT_SENT = 'not_sent';

    /** CGrate refused it, so no money was moved. */
    case REFUSED = 'refused';

    /** CGrate does not know the reference. */
    case NOT_FOUND = 'not_found';

    /** The money may have been moved. Query the reference, never send the payment again. */
    case UNCLEAR = 'unclear';

    /**
     * Check if it is certain that no money was moved.
     *
     * NOT_FOUND is not included: a payment that was sent a moment ago may not be known yet.
     */
    public function isNoMoneyMoved(): bool
    {
        return $this === self::NOT_SENT || $this === self::REFUSED;
    }
}
